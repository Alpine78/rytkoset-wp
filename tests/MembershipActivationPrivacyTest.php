<?php
/**
 * Tests for the activation tool's retention and Privacy Tools support (#771).
 */

declare(strict_types=1);

final class MembershipActivationPrivacyTest extends Rytkoset_Theme_Test_Case {

	private const LOG     = 'rytkoset_membership_activation_log';
	private const PENDING = 'rytkoset_pending_manual_memberships';
	private const HOOK    = 'rytkoset_theme_membership_activation_retention';

	/** @var array<string, mixed> Hooks before the test; the shared reset keeps added filters. */
	private array $hooks = array();

	protected function setUp(): void {
		parent::setUp();
		$this->hooks = $GLOBALS['rytkoset_test_hooks'];
		$GLOBALS['rytkoset_test_now'] = '2027-06-15 12:00:00';
	}

	protected function tearDown(): void {
		$GLOBALS['rytkoset_test_hooks'] = $this->hooks;
		parent::tearDown();
	}

	private function row( string $time, string $email = 'matti@example.com' ): array {
		return array(
			'time'     => $time,
			'email'    => $email,
			'result'   => 'invited',
			'admin_id' => 3,
		);
	}

	private function entry( string $created, string $updated = '', string $invited = '' ): array {
		return array(
			'type'           => 'annual',
			'period'         => '2026-2029',
			'expires'        => '2029-12-31',
			'created_at'     => $created,
			'updated_at'     => $updated,
			'invite_sent_at' => $invited,
			'added_by'       => 3,
		);
	}

	public function test_log_rows_expire_at_twelve_months(): void {
		$keep = $this->row( '2026-06-15 12:00:01' );
		update_option( self::LOG, array( $keep, $this->row( '2026-06-15 12:00:00' ), $this->row( '' ), 'rikki' ) );

		rytkoset_theme_run_membership_activation_retention();

		$this->assertSame( array( $keep ), get_option( self::LOG ) );
	}

	public function test_pending_expires_24_months_after_latest_activity(): void {
		update_option(
			self::PENDING,
			array(
				'vanha@example.com'      => $this->entry( '2025-06-15 12:00:00' ),
				'rajalla@example.com'    => $this->entry( '2025-06-15 12:00:01' ),
				'paivitetty@example.com' => $this->entry( '2024-01-01 10:00:00', '2027-01-01 10:00:00' ),
				'kutsuttu@example.com'   => $this->entry( '2024-01-01 10:00:00', '', '2026-01-01 10:00:00' ),
			)
		);

		rytkoset_theme_run_membership_activation_retention();

		$this->assertSame(
			array( 'rajalla@example.com', 'paivitetty@example.com', 'kutsuttu@example.com' ),
			array_keys( get_option( self::PENDING ) )
		);
	}

	public function test_undated_pending_entry_starts_its_retention_period(): void {
		update_option( self::PENDING, array( 'a@example.com' => $this->entry( '0000-00-00 00:00:00' ) ) );

		rytkoset_theme_run_membership_activation_retention();
		$this->assertSame( '2027-06-15 12:00:00', get_option( self::PENDING )['a@example.com']['updated_at'] );

		$GLOBALS['rytkoset_test_now'] = '2029-06-15 12:00:00';
		rytkoset_theme_run_membership_activation_retention();
		$this->assertFalse( get_option( self::PENDING, false ) );
	}

	public function test_retention_does_not_write_when_nothing_expires(): void {
		update_option( self::LOG, array( $this->row( '2027-06-01 10:00:00' ) ) );
		update_option( self::PENDING, array( 'a@example.com' => $this->entry( '2027-06-01 10:00:00' ) ) );
		$GLOBALS['rytkoset_test_option_writes'] = array();

		rytkoset_theme_run_membership_activation_retention();

		$this->assertSame( array(), $GLOBALS['rytkoset_test_option_writes'] );
	}

	public function test_cutoff_never_overflows_into_the_next_month(): void {
		$cases = array(
			array( '2028-02-29 12:00:00', 24, '2026-02-28 12:00:00' ),
			array( '2027-03-31 12:00:00', 1, '2027-02-28 12:00:00' ),
			array( '2027-01-31 12:00:00', 2, '2026-11-30 12:00:00' ),
			array( '2027-06-15 12:00:00', 12, '2026-06-15 12:00:00' ),
		);

		foreach ( $cases as list( $now, $months, $expected ) ) {
			$cutoff = rytkoset_theme_get_membership_activation_cutoff( new DateTimeImmutable( $now, wp_timezone() ), $months );
			$this->assertSame( $expected, $cutoff->format( 'Y-m-d H:i:s' ) );
		}
	}

	public function test_retention_periods_are_filterable(): void {
		add_filter( 'rytkoset_theme_membership_activation_log_retention_months', static fn() => 1 );
		add_filter( 'rytkoset_theme_pending_manual_membership_retention_months', static fn() => -5 );

		$this->assertSame( 1, rytkoset_theme_get_membership_activation_log_retention_months() );
		$this->assertSame( 0, rytkoset_theme_get_pending_manual_membership_retention_months() );
	}

	public function test_reprocessing_refreshes_the_retention_period(): void {
		update_option(
			self::PENDING,
			array(
				'a@example.com'   => $this->entry( '2025-06-16 12:00:00', '', '2025-06-16 12:00:00' ),
				'muu@example.com' => $this->entry( '2027-06-01 12:00:00' ),
			)
		);

		$result = rytkoset_theme_membership_activation_process_email(
			'a@example.com',
			array(
				'type'    => 'annual',
				'period'  => '2026-2029',
				'expires' => '2029-12-31',
			),
			false,
			3
		);
		// An unrelated change must not lose the refreshed time.
		$this->assertTrue( rytkoset_theme_remove_pending_manual_membership( 'muu@example.com' ) );
		$GLOBALS['rytkoset_test_now'] = '2027-07-15 12:00:00';
		rytkoset_theme_run_membership_activation_retention();

		$this->assertSame( 'pending_updated', $result );
		$pending = rytkoset_theme_get_pending_manual_memberships();
		$this->assertSame( '2027-06-15 12:00:00', $pending['a@example.com']['updated_at'] );
		$this->assertSame( '2025-06-16 12:00:00', $pending['a@example.com']['created_at'] );
	}

	public function test_cron_is_scheduled_once_and_cleared(): void {
		rytkoset_theme_ensure_membership_activation_retention_scheduled();
		$first = wp_next_scheduled( self::HOOK );
		$this->assertNotFalse( $first );

		$GLOBALS['rytkoset_test_cron_events'][ self::HOOK ] = 123;
		rytkoset_theme_ensure_membership_activation_retention_scheduled();
		$this->assertSame( 123, wp_next_scheduled( self::HOOK ) );

		rytkoset_theme_clear_membership_activation_retention();
		$this->assertFalse( wp_next_scheduled( self::HOOK ) );
	}

	public function test_export_contains_only_the_requested_person_and_no_admin(): void {
		update_option( self::LOG, array( $this->row( '2027-06-01 10:00:00' ), $this->row( '2027-06-02 10:00:00', 'liisa@example.com' ) ) );
		update_option(
			self::PENDING,
			array(
				'matti@example.com' => $this->entry( '2027-06-01 10:00:00', '2027-06-03 10:00:00' ),
				'liisa@example.com' => $this->entry( '2027-06-02 10:00:00' ),
			)
		);

		$export = rytkoset_theme_export_membership_activation_data( 'Matti@Example.com' );
		$json   = (string) json_encode( $export, JSON_UNESCAPED_UNICODE );

		$this->assertTrue( $export['done'] );
		$this->assertCount( 2, $export['data'] );
		$this->assertStringContainsString( '2027-06-03 10:00:00', $json );
		$this->assertStringNotContainsString( 'liisa', $json );
		$this->assertStringNotContainsString( 'admin', $json );
	}

	public function test_erase_removes_the_person_and_keeps_others(): void {
		$other = $this->row( '2027-06-02 10:00:00', 'liisa@example.com' );
		update_option( self::LOG, array( $this->row( '2027-06-01 10:00:00' ), $other ) );
		update_option(
			self::PENDING,
			array(
				// Malformed details: hidden by the getter but still personal data.
				'matti@example.com' => array( 'type' => 'tuntematon' ),
				'liisa@example.com' => $this->entry( '2027-06-02 10:00:00' ),
			)
		);

		$result = rytkoset_theme_erase_membership_activation_data( 'Matti@Example.com' );

		$this->assertTrue( $result['items_removed'] );
		$this->assertFalse( $result['items_retained'] );
		$this->assertTrue( $result['done'] );
		$this->assertSame( array( $other ), get_option( self::LOG ) );
		$this->assertSame( array( 'liisa@example.com' ), array_keys( get_option( self::PENDING ) ) );
	}

	public function test_erase_reports_retained_data_when_lock_is_busy(): void {
		add_filter( 'rytkoset_theme_rate_limit_lock_retries', static fn() => 0 );
		update_option( self::LOG, array( $this->row( '2027-06-01 10:00:00' ) ) );
		$this->assertTrue( rytkoset_theme_acquire_event_messaging_lock( 'membership_activation', 10 ) );

		$result = rytkoset_theme_erase_membership_activation_data( 'matti@example.com' );

		$this->assertFalse( $result['items_removed'] );
		$this->assertTrue( $result['items_retained'] );
		$this->assertCount( 1, $result['messages'] );
	}

	public function test_erase_without_data_reports_nothing(): void {
		$result = rytkoset_theme_erase_membership_activation_data( 'matti@example.com' );

		$this->assertFalse( $result['items_removed'] );
		$this->assertFalse( $result['items_retained'] );
	}

	public function test_no_invite_is_sent_when_the_pending_entry_cannot_be_saved(): void {
		$GLOBALS['rytkoset_test_option_write_failures'][] = self::PENDING;

		$result = rytkoset_theme_membership_activation_process_email(
			'uusi@example.com',
			array(
				'type'    => 'lifetime',
				'period'  => '',
				'expires' => '',
			),
			false,
			3
		);

		$this->assertSame( 'save_failed', $result );
		$this->assertSame( array(), $GLOBALS['rytkoset_test_mails'] );
	}

	private function details(): array {
		return array(
			'type'    => 'annual',
			'period'  => '2026-2029',
			'expires' => '2029-12-31',
		);
	}

	public function test_erasure_during_invite_delivery_is_not_undone(): void {
		add_filter(
			'pre_wp_mail',
			static function () {
				rytkoset_theme_erase_membership_activation_data( 'matti@example.com' );
				return true;
			}
		);

		rytkoset_theme_membership_activation_process_email( 'matti@example.com', $this->details(), false, 3 );

		$this->assertSame( array(), get_option( self::LOG, array() ) );
		$this->assertSame( array(), get_option( self::PENDING, array() ) );
	}

	public function test_unrecorded_invite_is_reported(): void {
		add_filter(
			'pre_wp_mail',
			static function () {
				$GLOBALS['rytkoset_test_option_write_failures'][] = self::PENDING;
				return true;
			}
		);

		$this->assertSame(
			'invite_unrecorded',
			rytkoset_theme_membership_activation_process_email( 'matti@example.com', $this->details(), false, 3 )
		);
	}

	public function test_write_is_refused_after_the_lock_moved_to_another_request(): void {
		$stored = array( $this->row( '2027-06-01 10:00:00' ) );
		update_option( self::LOG, $stored );

		$saved = rytkoset_theme_mutate_membership_activation_option(
			self::LOG,
			static function () {
				update_option( rytkoset_theme_get_event_messaging_lock_option_name( 'membership_activation' ), time() . '|toinen' );
				return array( 'vanha kopio' );
			}
		);

		$this->assertFalse( $saved );
		$this->assertSame( $stored, get_option( self::LOG ) );
	}

	public function test_busy_lock_schedules_a_retry_for_a_verified_account(): void {
		rytkoset_test_register_verified_user( 9, 'matti@example.com' );
		update_option( self::PENDING, array( 'matti@example.com' => $this->entry( '2027-06-01 10:00:00' ) ) );
		add_filter( 'rytkoset_theme_rate_limit_lock_retries', static fn() => 0 );
		$this->assertTrue( rytkoset_theme_acquire_event_messaging_lock( 'membership_activation', 10 ) );

		rytkoset_theme_apply_pending_manual_membership_for_verified_user( 9 );

		$this->assertArrayHasKey( 'matti@example.com', get_option( self::PENDING ) );
		$this->assertNotFalse( wp_next_scheduled( 'rytkoset_theme_retry_pending_manual_membership' ) );
		$this->assertFalse( rytkoset_theme_user_has_own_active_membership( 9 ) );

		rytkoset_theme_release_event_messaging_lock( 'membership_activation' );
		do_action( 'rytkoset_theme_retry_pending_manual_membership', 9 );

		$this->assertTrue( rytkoset_theme_user_has_own_active_membership( 9 ) );
		$this->assertSame( array(), get_option( self::PENDING, array() ) );
	}

	public function test_failed_pending_removal_is_retried_and_reconciled(): void {
		rytkoset_test_register_verified_user( 9, 'matti@example.com' );
		update_option(
			self::PENDING,
			array(
				'matti@example.com' => $this->entry( '2027-06-01 10:00:00' ),
				'liisa@example.com' => $this->entry( '2027-06-01 10:00:00' ),
			)
		);
		$GLOBALS['rytkoset_test_option_write_failures'] = array( self::PENDING );

		rytkoset_theme_apply_pending_manual_membership_for_verified_user( 9 );
		$this->assertNotFalse( wp_next_scheduled( 'rytkoset_theme_retry_pending_manual_membership' ) );

		$GLOBALS['rytkoset_test_option_write_failures'] = array();
		do_action( 'rytkoset_theme_retry_pending_manual_membership', 9 );

		$this->assertSame( array( 'liisa@example.com' ), array_keys( get_option( self::PENDING ) ) );
		$this->assertCount( 1, get_option( self::LOG ) );
		$this->assertTrue( rytkoset_theme_user_has_own_active_membership( 9 ) );
	}

	public function test_admin_removal_is_logged_with_the_removal(): void {
		update_option( self::PENDING, array( 'matti@example.com' => $this->entry( '2027-06-01 10:00:00' ) ) );

		$this->assertTrue( rytkoset_theme_remove_pending_manual_membership( 'matti@example.com', 3 ) );
		$this->assertSame( 'pending_removed', get_option( self::LOG )[0]['result'] );
		$this->assertFalse( rytkoset_theme_remove_pending_manual_membership( 'matti@example.com', 3 ) );
		$this->assertCount( 1, get_option( self::LOG ) );
	}

	public function test_privacy_callbacks_are_registered(): void {
		$this->assertArrayHasKey( 'rytkoset-membership-activation', apply_filters( 'wp_privacy_personal_data_exporters', array() ) );
		$this->assertArrayHasKey( 'rytkoset-membership-activation', apply_filters( 'wp_privacy_personal_data_erasers', array() ) );
	}
}
