<?php
/**
 * Shared rate limiting helpers (#737).
 *
 * One client IP resolver, one IP bucket normalizer and one rolling quota that
 * every public throttle uses: the chat proxy, the free event registration form
 * and the anonymous event feedback form per IP, plus the per-event caps (#751).
 * The quota's read, check and write run under a short database lock, so parallel
 * requests cannot overwrite each other's increments.
 *
 * @package Rytkoset_Theme
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'rytkoset_theme_get_client_ip' ) ) {
	/**
	 * Returns the client IP of the current request.
	 *
	 * Uses only `REMOTE_ADDR`; forwarded headers (`X-Forwarded-For` etc.) are
	 * client-spoofable and therefore not trusted. Behind a reverse proxy this is
	 * the proxy address, which weakens per-IP throttles: an ops concern, not a
	 * correctness one.
	 *
	 * @return string Validated IP, or an empty string when unavailable.
	 */
	function rytkoset_theme_get_client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? trim( (string) wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated with FILTER_VALIDATE_IP below.

		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}
}

if ( ! function_exists( 'rytkoset_theme_normalize_rate_limit_ip' ) ) {
	/**
	 * Normalizes a client address into its rate-limit bucket (#749).
	 *
	 * An IPv6 subscriber normally controls a whole /64, so rotating inside it must
	 * not yield a fresh quota: IPv6 addresses collapse to their /64 prefix. IPv4
	 * addresses are returned unchanged, and an IPv4-mapped IPv6 address shares the
	 * bucket of the IPv4 address it carries. Anything unparsable lands in one
	 * shared "unknown" bucket.
	 *
	 * @param string $ip Client address.
	 * @return string Bucket identifier (never stored unhashed).
	 */
	function rytkoset_theme_normalize_rate_limit_ip( $ip ) {
		$ip = is_string( $ip ) ? trim( $ip ) : '';

		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			return $ip;
		}

		if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			return 'unknown';
		}

		$packed = inet_pton( $ip );
		if ( false === $packed || 16 !== strlen( $packed ) ) {
			return 'unknown';
		}

		// ::ffff:a.b.c.d is an IPv4 client seen through a dual-stack socket.
		if ( 0 === strncmp( $packed, "\0\0\0\0\0\0\0\0\0\0\xff\xff", 12 ) ) {
			$ipv4 = inet_ntop( substr( $packed, 12 ) );

			return false !== $ipv4 ? $ipv4 : 'unknown';
		}

		$prefix = inet_ntop( substr( $packed, 0, 8 ) . str_repeat( "\0", 8 ) );

		return false !== $prefix ? $prefix . '/64' : 'unknown';
	}
}

if ( ! function_exists( 'rytkoset_theme_acquire_rate_limit_lock' ) ) {
	/**
	 * Takes a short quota lock, waiting up to about two seconds by default.
	 *
	 * Reuses the `INSERT IGNORE` option lock of the messaging queue (#747), which
	 * functions.php always loads. Without it, or when the lock stays busy, this
	 * returns false and the caller fails closed: during a burst it is safer to
	 * refuse than to exceed a cap.
	 * `rytkoset_theme_rate_limit_lock_retries` counts retries after the first
	 * attempt. `rytkoset_theme_rate_limit_lock_retry_delay_us` sets the pause
	 * between attempts in microseconds.
	 *
	 * @param string $lock Lock name, already sanitized.
	 * @return bool True when this request holds the lock.
	 */
	function rytkoset_theme_acquire_rate_limit_lock( $lock ) {
		if ( ! function_exists( 'rytkoset_theme_acquire_event_messaging_lock' ) ) {
			return false;
		}

		$retries        = max( 0, (int) apply_filters( 'rytkoset_theme_rate_limit_lock_retries', 20 ) );
		$retry_delay_us = max( 0, (int) apply_filters( 'rytkoset_theme_rate_limit_lock_retry_delay_us', 100000 ) );

		for ( $attempt = 0; ! rytkoset_theme_acquire_event_messaging_lock( $lock, 10 ); $attempt++ ) {
			if ( $attempt >= $retries ) {
				return false;
			}

			usleep( $retry_delay_us );
		}

		return true;
	}
}

if ( ! function_exists( 'rytkoset_theme_reserve_rolling_quota' ) ) {
	/**
	 * Reserves one slot of a rolling quota under a short database lock (#751, #737).
	 *
	 * The quota is a list of admission timestamps in a transient; at most `$limit`
	 * admissions fit in any trailing `$window` seconds. Refused attempts are not
	 * recorded. The read, check and write run while holding the quota's lock, so
	 * parallel requests cannot read the same count and overwrite each other's
	 * increments. A lock timeout or a failed write fails closed.
	 *
	 * The in-request option cache is dropped before the read. With an external
	 * object cache the transient lives in the shared cache backend instead; its
	 * first read in a request comes from that backend, and every quota key is
	 * reserved at most once per request, so the lock still serializes correctly.
	 *
	 * @param string $name   Quota name; used for the lock and the transient key.
	 * @param int    $limit  Slots allowed per window.
	 * @param int    $window Window length in seconds.
	 * @return bool True when a slot was reserved.
	 */
	function rytkoset_theme_reserve_rolling_quota( $name, $limit, $window ) {
		$name   = sanitize_key( (string) $name );
		$limit  = absint( $limit );
		$window = absint( $window );

		if ( '' === $name || $limit <= 0 || $window <= 0 ) {
			return false;
		}

		$lock = 'quota_' . $name;

		if ( ! rytkoset_theme_acquire_rate_limit_lock( $lock ) ) {
			return false;
		}

		try {
			$key = 'rytkoset_quota_' . $name;
			$now = time();

			// Read the stored value, not this request's cached copy.
			wp_cache_delete( '_transient_' . $key, 'options' );
			wp_cache_delete( '_transient_timeout_' . $key, 'options' );

			$hits = get_transient( $key );
			$hits = is_array( $hits )
				? array_values(
					array_filter(
						array_map( 'absint', $hits ),
						static function ( $timestamp ) use ( $now, $window ) {
							return ( $now - $timestamp ) < $window;
						}
					)
				)
				: array();

			if ( count( $hits ) >= $limit ) {
				return false;
			}

			$hits[] = $now;

			return set_transient( $key, $hits, $window );
		} finally {
			rytkoset_theme_release_event_messaging_lock( $lock );
		}
	}
}

if ( ! function_exists( 'rytkoset_theme_is_ip_rate_limited' ) ) {
	/**
	 * Shared per-IP throttle of the public endpoints (#737).
	 *
	 * Records one attempt for the client's IP bucket within `$scope` and reports
	 * whether it has to be refused. Each scope keeps its own allowance. The IP is
	 * normalized first (IPv6 /64, IPv4-mapped addresses), and only its hash is
	 * stored. A limit or window of zero or less disables the throttle. Callers
	 * decide what an empty IP means before calling: here it lands in the shared
	 * "unknown" bucket.
	 *
	 * @param string $scope  Short throttle name, e.g. `chat_rl`.
	 * @param string $ip     Client address.
	 * @param int    $limit  Attempts allowed per window.
	 * @param int    $window Window length in seconds.
	 * @return bool True when the attempt should be refused.
	 */
	function rytkoset_theme_is_ip_rate_limited( $scope, $ip, $limit, $window ) {
		$limit  = (int) $limit;
		$window = (int) $window;

		if ( $limit <= 0 || $window <= 0 ) {
			return false;
		}

		$name = sanitize_key( (string) $scope ) . '_' . md5( rytkoset_theme_normalize_rate_limit_ip( $ip ) );

		return ! rytkoset_theme_reserve_rolling_quota( $name, $limit, $window );
	}
}
