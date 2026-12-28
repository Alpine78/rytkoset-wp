<?php
/**
 * Tests for inc/rate-limit.php: the shared client IP resolver, IP bucketing and
 * the rolling per-IP throttle used by the chat, the free registration form and
 * the feedback form (#737).
 *
 * The lock and transient stubs are in-memory, so these tests cover the decision
 * logic and the lock protocol, not real cross-process serialization.
 *
 * @package Rytkoset\Tests
 */

declare( strict_types=1 );

final class RateLimitTest extends Rytkoset_Theme_Test_Case {

	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['rytkoset_theme_event_messaging_locks'] = array();
		unset( $_SERVER['REMOTE_ADDR'] );
	}

	protected function tearDown(): void {
		unset( $_SERVER['REMOTE_ADDR'] );
		parent::tearDown();
	}

	// --- rytkoset_theme_get_client_ip() --------------------------------------

	public function test_client_ip_returns_a_valid_remote_addr(): void {
		$_SERVER['REMOTE_ADDR'] = ' 203.0.113.9 ';
		$this->assertSame( '203.0.113.9', rytkoset_theme_get_client_ip() );

		$_SERVER['REMOTE_ADDR'] = '2001:db8::1';
		$this->assertSame( '2001:db8::1', rytkoset_theme_get_client_ip() );
	}

	public function test_client_ip_is_empty_when_missing_or_invalid(): void {
		$this->assertSame( '', rytkoset_theme_get_client_ip() );

		$_SERVER['REMOTE_ADDR'] = 'not-an-ip';
		$this->assertSame( '', rytkoset_theme_get_client_ip() );
	}

	public function test_client_ip_ignores_forwarded_headers(): void {
		$_SERVER['REMOTE_ADDR']          = '203.0.113.9';
		$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.1';

		try {
			$this->assertSame( '203.0.113.9', rytkoset_theme_get_client_ip() );
		} finally {
			unset( $_SERVER['HTTP_X_FORWARDED_FOR'] );
		}
	}

	// --- rytkoset_theme_normalize_rate_limit_ip() ----------------------------

	public function test_ipv4_bucket_is_the_address_itself(): void {
		$this->assertSame( '203.0.113.7', rytkoset_theme_normalize_rate_limit_ip( '203.0.113.7' ) );
	}

	public function test_ipv6_addresses_in_one_64_share_a_bucket(): void {
		$first  = rytkoset_theme_normalize_rate_limit_ip( '2001:db8:abcd:12:1::1' );
		$second = rytkoset_theme_normalize_rate_limit_ip( '2001:0db8:abcd:0012:ffff:ffff:ffff:ffff' );

		$this->assertSame( '2001:db8:abcd:12::/64', $first );
		$this->assertSame( $first, $second );
		$this->assertNotSame( $first, rytkoset_theme_normalize_rate_limit_ip( '2001:db8:abcd:13::1' ) );
	}

	public function test_ipv4_mapped_ipv6_shares_the_ipv4_bucket(): void {
		$this->assertSame( '203.0.113.7', rytkoset_theme_normalize_rate_limit_ip( '::ffff:203.0.113.7' ) );
		$this->assertSame( '203.0.113.7', rytkoset_theme_normalize_rate_limit_ip( '::ffff:cb00:7107' ) );
	}

	public function test_invalid_addresses_share_the_unknown_bucket(): void {
		$this->assertSame( 'unknown', rytkoset_theme_normalize_rate_limit_ip( '' ) );
		$this->assertSame( 'unknown', rytkoset_theme_normalize_rate_limit_ip( 'unknown' ) );
		$this->assertSame( 'unknown', rytkoset_theme_normalize_rate_limit_ip( 'fe80::1%eth0' ) );
		$this->assertSame( 'unknown', rytkoset_theme_normalize_rate_limit_ip( array( '::1' ) ) );
	}

	// --- rytkoset_theme_is_ip_rate_limited() ---------------------------------

	public function test_allows_up_to_the_limit_then_refuses_without_recording(): void {
		for ( $i = 0; $i < 3; $i++ ) {
			$this->assertFalse( rytkoset_theme_is_ip_rate_limited( 'test_rl', '203.0.113.1', 3, 600 ) );
		}

		$this->assertTrue( rytkoset_theme_is_ip_rate_limited( 'test_rl', '203.0.113.1', 3, 600 ) );
		$this->assertTrue( rytkoset_theme_is_ip_rate_limited( 'test_rl', '203.0.113.1', 3, 600 ) );

		// Refused attempts are not stored: the list still holds three admissions.
		$this->assertCount( 3, get_transient( $this->key( 'test_rl', '203.0.113.1' ) ) );
	}

	public function test_only_the_hash_of_the_ip_bucket_is_stored(): void {
		rytkoset_theme_is_ip_rate_limited( 'test_rl', '203.0.113.1', 3, 600 );

		$names = implode( '|', array_keys( $GLOBALS['rytkoset_test_transients'] ) );

		$this->assertStringNotContainsString( '203.0.113.1', $names );
		$this->assertArrayHasKey( $this->key( 'test_rl', '203.0.113.1' ), $GLOBALS['rytkoset_test_transients'] );
	}

	public function test_scopes_and_addresses_have_independent_allowances(): void {
		$this->assertFalse( rytkoset_theme_is_ip_rate_limited( 'test_a', '203.0.113.1', 1, 600 ) );
		$this->assertTrue( rytkoset_theme_is_ip_rate_limited( 'test_a', '203.0.113.1', 1, 600 ) );

		$this->assertFalse( rytkoset_theme_is_ip_rate_limited( 'test_b', '203.0.113.1', 1, 600 ) );
		$this->assertFalse( rytkoset_theme_is_ip_rate_limited( 'test_a', '203.0.113.2', 1, 600 ) );
	}

	public function test_ipv6_64_and_ipv4_mapped_addresses_share_an_allowance(): void {
		$this->assertFalse( rytkoset_theme_is_ip_rate_limited( 'test_rl', '2001:db8:1:2::1', 1, 600 ) );
		$this->assertTrue( rytkoset_theme_is_ip_rate_limited( 'test_rl', '2001:db8:1:2:ffff::9', 1, 600 ) );

		$this->assertFalse( rytkoset_theme_is_ip_rate_limited( 'test_rl', '203.0.113.7', 1, 600 ) );
		$this->assertTrue( rytkoset_theme_is_ip_rate_limited( 'test_rl', '::ffff:203.0.113.7', 1, 600 ) );
	}

	public function test_slots_free_up_as_admissions_leave_the_window(): void {
		set_transient( $this->key( 'test_rl', '203.0.113.1' ), array( time() - 600, time() - 10 ), 600 );

		// The 600 s old admission is outside the window; the 10 s old one is not.
		$this->assertFalse( rytkoset_theme_is_ip_rate_limited( 'test_rl', '203.0.113.1', 2, 600 ) );
		$this->assertTrue( rytkoset_theme_is_ip_rate_limited( 'test_rl', '203.0.113.1', 2, 600 ) );
	}

	public function test_zero_or_negative_limit_or_window_disables_the_throttle(): void {
		foreach ( array( array( 0, 600 ), array( -1, 600 ), array( 5, 0 ), array( 5, -60 ) ) as $config ) {
			$this->assertFalse( rytkoset_theme_is_ip_rate_limited( 'test_rl', '203.0.113.1', $config[0], $config[1] ) );
		}

		$this->assertSame( array(), $GLOBALS['rytkoset_test_transients'] );
	}

	public function test_failed_write_refuses_the_attempt(): void {
		$GLOBALS['rytkoset_test_option_write_failures'][] = $this->key( 'test_rl', '203.0.113.1' );

		$this->assertTrue( rytkoset_theme_is_ip_rate_limited( 'test_rl', '203.0.113.1', 3, 600 ) );
	}

	public function test_busy_lock_refuses_and_the_lock_is_released_after_use(): void {
		$lock = 'quota_' . substr( $this->key( 'test_rl', '203.0.113.1' ), strlen( 'rytkoset_quota_' ) );

		$seen_retries   = null;
		$seen_delay     = null;
		$check_retries  = static function ( $retries ) use ( &$seen_retries ) {
			$seen_retries = $retries;
			return $retries;
		};
		$negative_delay = static function ( $delay ) use ( &$seen_delay ) {
			$seen_delay = $delay;
			return -1;
		};
		$this->assertTrue( rytkoset_theme_acquire_event_messaging_lock( $lock, 10 ) );
		add_filter( 'rytkoset_theme_rate_limit_lock_retries', $check_retries );
		add_filter( 'rytkoset_theme_rate_limit_lock_retry_delay_us', $negative_delay );

		try {
			$this->assertTrue( rytkoset_theme_is_ip_rate_limited( 'test_rl', '203.0.113.1', 3, 600 ) );
		} finally {
			remove_filter( 'rytkoset_theme_rate_limit_lock_retries', $check_retries );
			remove_filter( 'rytkoset_theme_rate_limit_lock_retry_delay_us', $negative_delay );
			rytkoset_theme_release_event_messaging_lock( $lock );
		}

		$this->assertSame( 20, $seen_retries );
		$this->assertSame( 100000, $seen_delay );
		$this->assertFalse( rytkoset_theme_is_ip_rate_limited( 'test_rl', '203.0.113.1', 3, 600 ) );
		$this->assertFalse( get_option( rytkoset_theme_get_event_messaging_lock_option_name( $lock ) ) );
	}

	// --- Callers --------------------------------------------------------------

	public function test_registration_and_feedback_use_separate_allowances_and_filters(): void {
		$_SERVER['REMOTE_ADDR'] = '203.0.113.20';
		$one                    = static function () {
			return 1;
		};
		add_filter( 'rytkoset_theme_event_registration_rate_limit', $one );
		add_filter( 'rytkoset_theme_event_feedback_rate_limit', $one );

		try {
			$this->assertFalse( rytkoset_theme_event_registration_is_rate_limited() );
			$this->assertTrue( rytkoset_theme_event_registration_is_rate_limited() );

			$this->assertFalse( rytkoset_theme_event_feedback_is_rate_limited() );
			$this->assertTrue( rytkoset_theme_event_feedback_is_rate_limited() );
		} finally {
			remove_filter( 'rytkoset_theme_event_registration_rate_limit', $one );
			remove_filter( 'rytkoset_theme_event_feedback_rate_limit', $one );
		}

		$this->assertArrayHasKey( $this->key( 'evt_reg_rl', '203.0.113.20' ), $GLOBALS['rytkoset_test_transients'] );
		$this->assertArrayHasKey( $this->key( 'evt_fb_rl', '203.0.113.20' ), $GLOBALS['rytkoset_test_transients'] );
	}

	public function test_registration_and_feedback_window_filters_apply(): void {
		$_SERVER['REMOTE_ADDR'] = '203.0.113.21';
		set_transient( $this->key( 'evt_reg_rl', '203.0.113.21' ), array_fill( 0, 5, time() - 120 ), 600 );
		set_transient( $this->key( 'evt_fb_rl', '203.0.113.21' ), array_fill( 0, 5, time() - 120 ), 600 );

		// Default 10 min window: the five 2 min old attempts still count.
		$this->assertTrue( rytkoset_theme_event_registration_is_rate_limited() );
		$this->assertTrue( rytkoset_theme_event_feedback_is_rate_limited() );

		$minute = static function () {
			return MINUTE_IN_SECONDS;
		};
		add_filter( 'rytkoset_theme_event_registration_rate_limit_window', $minute );
		add_filter( 'rytkoset_theme_event_feedback_rate_limit_window', $minute );

		try {
			$this->assertFalse( rytkoset_theme_event_registration_is_rate_limited() );
			$this->assertFalse( rytkoset_theme_event_feedback_is_rate_limited() );
		} finally {
			remove_filter( 'rytkoset_theme_event_registration_rate_limit_window', $minute );
			remove_filter( 'rytkoset_theme_event_feedback_rate_limit_window', $minute );
		}
	}

	public function test_registration_and_feedback_are_not_limited_without_an_ip(): void {
		$one = static function () {
			return 1;
		};
		add_filter( 'rytkoset_theme_event_registration_rate_limit', $one );

		try {
			for ( $i = 0; $i < 3; $i++ ) {
				$this->assertFalse( rytkoset_theme_event_registration_is_rate_limited() );
				$this->assertFalse( rytkoset_theme_event_feedback_is_rate_limited() );
			}
		} finally {
			remove_filter( 'rytkoset_theme_event_registration_rate_limit', $one );
		}

		$this->assertSame( array(), $GLOBALS['rytkoset_test_transients'] );
	}

	public function test_registration_limit_can_be_disabled_by_filter(): void {
		$_SERVER['REMOTE_ADDR'] = '203.0.113.22';
		$zero                   = static function () {
			return 0;
		};
		add_filter( 'rytkoset_theme_event_registration_rate_limit', $zero );

		try {
			for ( $i = 0; $i < 8; $i++ ) {
				$this->assertFalse( rytkoset_theme_event_registration_is_rate_limited() );
			}
		} finally {
			remove_filter( 'rytkoset_theme_event_registration_rate_limit', $zero );
		}
	}

	public function test_chat_without_an_ip_shares_the_unknown_bucket(): void {
		$this->assertFalse( rytkoset_theme_chat_register_rate_limit_hit( '', 1 ) );
		$this->assertTrue( rytkoset_theme_chat_register_rate_limit_hit( 'garbage', 1 ) );
		$this->assertArrayHasKey( $this->key( 'chat_rl', 'unknown' ), $GLOBALS['rytkoset_test_transients'] );
	}

	public function test_chat_window_filter_is_never_below_a_minute(): void {
		$short = static function () {
			return 10;
		};
		add_filter( 'rytkoset_theme_chat_rate_window', $short );
		set_transient( $this->key( 'chat_rl', '203.0.113.30' ), array( time() - 30 ), HOUR_IN_SECONDS );

		try {
			// A 10 s window would have released the 30 s old request; 60 s does not.
			$this->assertTrue( rytkoset_theme_chat_register_rate_limit_hit( '203.0.113.30', 1 ) );
		} finally {
			remove_filter( 'rytkoset_theme_chat_rate_window', $short );
		}
	}

	public function test_chat_limit_is_at_least_one(): void {
		$this->assertFalse( rytkoset_theme_chat_register_rate_limit_hit( '203.0.113.31', 0 ) );
		$this->assertTrue( rytkoset_theme_chat_register_rate_limit_hit( '203.0.113.31', 0 ) );
	}

	/**
	 * Transient key of one throttle bucket.
	 *
	 * @param string $scope Throttle scope.
	 * @param string $ip    Client address.
	 * @return string
	 */
	private function key( string $scope, string $ip ): string {
		return 'rytkoset_quota_' . $scope . '_' . md5( rytkoset_theme_normalize_rate_limit_ip( $ip ) );
	}
}
