<?php
/**
 * Retention and Privacy Tools support for the membership activation tool (#771).
 *
 * The tool in inc/user-membership-activation.php stores email addresses in two
 * options: the processing log and the memberships waiting for a verified
 * account. A daily WP-Cron run removes old rows, and a personal data exporter
 * and eraser cover both options. Memberships already applied to an account are
 * user meta and stay outside this module.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'rytkoset_theme_get_membership_activation_log_retention_months' ) ) {
	/**
	 * Returns how many months a processing log row is kept.
	 *
	 * @return int
	 */
	function rytkoset_theme_get_membership_activation_log_retention_months() {
		return max( 0, (int) apply_filters( 'rytkoset_theme_membership_activation_log_retention_months', 12 ) );
	}
}

if ( ! function_exists( 'rytkoset_theme_get_pending_manual_membership_retention_months' ) ) {
	/**
	 * Returns how many months a pending membership is kept after it was last processed.
	 *
	 * @return int
	 */
	function rytkoset_theme_get_pending_manual_membership_retention_months() {
		return max( 0, (int) apply_filters( 'rytkoset_theme_pending_manual_membership_retention_months', 24 ) );
	}
}

if ( ! function_exists( 'rytkoset_theme_parse_membership_activation_time' ) ) {
	/**
	 * Parses a stored site-local MySQL timestamp.
	 *
	 * @param mixed $value Stored value.
	 * @return DateTimeImmutable|null Null when the value is missing or not a real date.
	 */
	function rytkoset_theme_parse_membership_activation_time( $value ) {
		if ( ! is_string( $value ) ) {
			return null;
		}

		$time = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, wp_timezone() );

		return $time instanceof DateTimeImmutable && $time->format( 'Y-m-d H:i:s' ) === $value ? $time : null;
	}
}

if ( ! function_exists( 'rytkoset_theme_get_membership_activation_cutoff' ) ) {
	/**
	 * Returns the time `$months` calendar months before the reference.
	 *
	 * The day is limited to the target month's last day. PHP's own month
	 * arithmetic would overflow into the next month and remove data too early.
	 *
	 * @param DateTimeImmutable $reference Reference "now" in the site timezone.
	 * @param int               $months    Number of months.
	 * @return DateTimeImmutable
	 */
	function rytkoset_theme_get_membership_activation_cutoff( $reference, $months ) {
		$month = $reference->modify( 'first day of this month' )->modify( '-' . absint( $months ) . ' months' );
		$day   = min( (int) $reference->format( 'j' ), (int) $month->format( 't' ) );

		return $month->setDate( (int) $month->format( 'Y' ), (int) $month->format( 'n' ), $day );
	}
}

if ( ! function_exists( 'rytkoset_theme_prune_membership_activation_log' ) ) {
	/**
	 * Returns the log rows that are still within the retention period.
	 *
	 * A row without a valid time is dropped: its age cannot be shown, and no
	 * benefit depends on it.
	 *
	 * @param array             $log       Stored log rows.
	 * @param DateTimeImmutable $reference Reference "now" in the site timezone.
	 * @param int               $months    Retention period in months.
	 * @return array
	 */
	function rytkoset_theme_prune_membership_activation_log( $log, $reference, $months ) {
		$cutoff = rytkoset_theme_get_membership_activation_cutoff( $reference, $months );

		return array_values(
			array_filter(
				$log,
				static function ( $row ) use ( $cutoff ) {
					$time = is_array( $row ) ? rytkoset_theme_parse_membership_activation_time( $row['time'] ?? '' ) : null;

					return null !== $time && $time > $cutoff;
				}
			)
		);
	}
}

if ( ! function_exists( 'rytkoset_theme_prune_pending_manual_memberships' ) ) {
	/**
	 * Returns the pending memberships that are still within the retention period.
	 *
	 * The period runs from the latest time the entry was created, updated or
	 * invited. An entry without any valid time gets the reference time as its
	 * update time, so it is neither lost at once nor kept forever. Entries whose
	 * membership details are unusable can never be applied and are dropped.
	 *
	 * @param array             $pending   Stored entries keyed by email.
	 * @param DateTimeImmutable $reference Reference "now" in the site timezone.
	 * @param int               $months    Retention period in months.
	 * @return array
	 */
	function rytkoset_theme_prune_pending_manual_memberships( $pending, $reference, $months ) {
		$cutoff = rytkoset_theme_get_membership_activation_cutoff( $reference, $months );
		$kept   = array();

		foreach ( $pending as $email => $entry ) {
			if ( '' === rytkoset_theme_normalize_family_member_email( (string) $email )
				|| empty( rytkoset_theme_normalize_pending_manual_membership_entry( $entry ) )
			) {
				continue;
			}

			$times = array_filter(
				array(
					rytkoset_theme_parse_membership_activation_time( $entry['created_at'] ?? '' ),
					rytkoset_theme_parse_membership_activation_time( $entry['updated_at'] ?? '' ),
					rytkoset_theme_parse_membership_activation_time( $entry['invite_sent_at'] ?? '' ),
				)
			);

			if ( empty( $times ) ) {
				$entry['updated_at'] = $reference->format( 'Y-m-d H:i:s' );
			} elseif ( max( $times ) <= $cutoff ) {
				continue;
			}

			$kept[ $email ] = $entry;
		}

		return $kept;
	}
}

if ( ! function_exists( 'rytkoset_theme_run_membership_activation_retention' ) ) {
	/**
	 * Removes expired log rows and pending memberships.
	 *
	 * Removals are not logged, because a log row would store the address again.
	 *
	 * @return void
	 */
	function rytkoset_theme_run_membership_activation_retention() {
		$reference = current_datetime();

		rytkoset_theme_mutate_membership_activation_option(
			rytkoset_theme_get_membership_activation_log_option_name(),
			static function ( $log ) use ( $reference ) {
				return rytkoset_theme_prune_membership_activation_log(
					$log,
					$reference,
					rytkoset_theme_get_membership_activation_log_retention_months()
				);
			}
		);

		rytkoset_theme_mutate_membership_activation_option(
			rytkoset_theme_get_pending_manual_memberships_option_name(),
			static function ( $pending ) use ( $reference ) {
				return rytkoset_theme_prune_pending_manual_memberships(
					$pending,
					$reference,
					rytkoset_theme_get_pending_manual_membership_retention_months()
				);
			}
		);
	}
	add_action( 'rytkoset_theme_membership_activation_retention', 'rytkoset_theme_run_membership_activation_retention' );
}

if ( ! function_exists( 'rytkoset_theme_ensure_membership_activation_retention_scheduled' ) ) {
	/**
	 * Ensures the daily retention cron event exists.
	 *
	 * @return void
	 */
	function rytkoset_theme_ensure_membership_activation_retention_scheduled() {
		if ( ! wp_next_scheduled( 'rytkoset_theme_membership_activation_retention' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'rytkoset_theme_membership_activation_retention' );
		}
	}
	add_action( 'init', 'rytkoset_theme_ensure_membership_activation_retention_scheduled' );
}

if ( ! function_exists( 'rytkoset_theme_clear_membership_activation_retention' ) ) {
	/**
	 * Clears the retention cron event when switching themes.
	 *
	 * @return void
	 */
	function rytkoset_theme_clear_membership_activation_retention() {
		wp_clear_scheduled_hook( 'rytkoset_theme_membership_activation_retention' );
	}
	add_action( 'switch_theme', 'rytkoset_theme_clear_membership_activation_retention' );
}

if ( ! function_exists( 'rytkoset_theme_get_membership_activation_personal_data' ) ) {
	/**
	 * Returns the stored log rows and pending entries of one address.
	 *
	 * Reads the raw options, so entries the admin screen hides as malformed are
	 * still found.
	 *
	 * @param string $email Email address (any casing).
	 * @return array{log: array, pending: array}
	 */
	function rytkoset_theme_get_membership_activation_personal_data( $email ) {
		$found = array(
			'log'     => array(),
			'pending' => array(),
		);
		$email = rytkoset_theme_normalize_family_member_email( (string) $email );

		if ( '' === $email ) {
			return $found;
		}

		$log     = get_option( rytkoset_theme_get_membership_activation_log_option_name(), array() );
		$pending = get_option( rytkoset_theme_get_pending_manual_memberships_option_name(), array() );

		foreach ( is_array( $log ) ? $log : array() as $row ) {
			if ( rytkoset_theme_membership_activation_log_row_matches( $row, $email ) ) {
				$found['log'][] = $row;
			}
		}

		foreach ( is_array( $pending ) ? $pending : array() as $key => $entry ) {
			if ( rytkoset_theme_normalize_family_member_email( (string) $key ) === $email ) {
				$found['pending'][] = is_array( $entry ) ? $entry : array();
			}
		}

		return $found;
	}
}

if ( ! function_exists( 'rytkoset_theme_membership_activation_log_row_matches' ) ) {
	/**
	 * Tells whether a stored log row belongs to a normalized address.
	 *
	 * @param mixed  $row   Stored log row.
	 * @param string $email Normalized email address.
	 * @return bool
	 */
	function rytkoset_theme_membership_activation_log_row_matches( $row, $email ) {
		return is_array( $row )
			&& is_string( $row['email'] ?? null )
			&& rytkoset_theme_normalize_family_member_email( $row['email'] ) === $email;
	}
}

if ( ! function_exists( 'rytkoset_theme_register_membership_activation_exporter' ) ) {
	/**
	 * Registers the activation tool's personal data exporter.
	 *
	 * @param array $exporters Registered exporters.
	 * @return array
	 */
	function rytkoset_theme_register_membership_activation_exporter( $exporters ) {
		$exporters['rytkoset-membership-activation'] = array(
			'exporter_friendly_name' => __( 'Jäsenten aktivointi', 'rytkoset-theme' ),
			'callback'               => 'rytkoset_theme_export_membership_activation_data',
		);

		return $exporters;
	}
	add_filter( 'wp_privacy_personal_data_exporters', 'rytkoset_theme_register_membership_activation_exporter' );
}

if ( ! function_exists( 'rytkoset_theme_build_membership_activation_export_fields' ) ) {
	/**
	 * Builds export rows from labelled values, leaving out empty ones.
	 *
	 * @param array<string, mixed> $values Values keyed by label.
	 * @return array<int, array{name:string,value:string}>
	 */
	function rytkoset_theme_build_membership_activation_export_fields( $values ) {
		$fields = array();

		foreach ( $values as $name => $value ) {
			if ( is_scalar( $value ) && '' !== (string) $value ) {
				$fields[] = array(
					'name'  => $name,
					'value' => (string) $value,
				);
			}
		}

		return $fields;
	}
}

if ( ! function_exists( 'rytkoset_theme_export_membership_activation_data' ) ) {
	/**
	 * Exports the log rows and pending membership of one address.
	 *
	 * The acting administrator is left out, because it is another person's data.
	 * Both options are small enough to be exported in one page.
	 *
	 * @param string $email Requested email address.
	 * @param int    $page  Page number, unused.
	 * @return array{data: array, done: bool}
	 */
	function rytkoset_theme_export_membership_activation_data( $email, $page = 1 ) {
		unset( $page );

		$found = rytkoset_theme_get_membership_activation_personal_data( $email );
		$email = rytkoset_theme_normalize_family_member_email( (string) $email );
		$data  = array();

		foreach ( $found['pending'] as $index => $entry ) {
			$type   = is_string( $entry['type'] ?? null ) ? $entry['type'] : '';
			$data[] = array(
				'group_id'    => 'rytkoset-pending-membership',
				'group_label' => __( 'Tiliä odottava jäsenyys', 'rytkoset-theme' ),
				'item_id'     => 'pending-membership-' . $index,
				'data'        => rytkoset_theme_build_membership_activation_export_fields(
					array(
						__( 'Sähköposti', 'rytkoset-theme' ) => $email,
						__( 'Jäsenyyden tyyppi', 'rytkoset-theme' ) => '' !== $type ? rytkoset_theme_get_user_membership_type_label( $type ) : '',
						__( 'Jäsenkausi', 'rytkoset-theme' ) => $entry['period'] ?? '',
						__( 'Voimassa asti', 'rytkoset-theme' ) => $entry['expires'] ?? '',
						__( 'Lisätty', 'rytkoset-theme' ) => $entry['created_at'] ?? '',
						__( 'Päivitetty', 'rytkoset-theme' ) => $entry['updated_at'] ?? '',
						__( 'Kutsu lähetetty', 'rytkoset-theme' ) => $entry['invite_sent_at'] ?? '',
					)
				),
			);
		}

		foreach ( $found['log'] as $index => $row ) {
			$result = is_string( $row['result'] ?? null ) ? $row['result'] : '';
			$data[] = array(
				'group_id'    => 'rytkoset-membership-activation-log',
				'group_label' => __( 'Jäsenyyden aktivoinnin käsittelyloki', 'rytkoset-theme' ),
				'item_id'     => 'membership-activation-log-' . $index,
				'data'        => rytkoset_theme_build_membership_activation_export_fields(
					array(
						__( 'Sähköposti', 'rytkoset-theme' ) => $email,
						__( 'Aika', 'rytkoset-theme' )  => $row['time'] ?? '',
						__( 'Tulos', 'rytkoset-theme' ) => rytkoset_theme_get_membership_activation_result_label( $result ),
					)
				),
			);
		}

		return array(
			'data' => $data,
			'done' => true,
		);
	}
}

if ( ! function_exists( 'rytkoset_theme_register_membership_activation_eraser' ) ) {
	/**
	 * Registers the activation tool's personal data eraser.
	 *
	 * @param array $erasers Registered erasers.
	 * @return array
	 */
	function rytkoset_theme_register_membership_activation_eraser( $erasers ) {
		$erasers['rytkoset-membership-activation'] = array(
			'eraser_friendly_name' => __( 'Jäsenten aktivointi', 'rytkoset-theme' ),
			'callback'             => 'rytkoset_theme_erase_membership_activation_data',
		);

		return $erasers;
	}
	add_filter( 'wp_privacy_personal_data_erasers', 'rytkoset_theme_register_membership_activation_eraser' );
}

if ( ! function_exists( 'rytkoset_theme_erase_membership_activation_data' ) ) {
	/**
	 * Deletes the log rows and pending membership of one address.
	 *
	 * The options are read again afterwards, so a busy lock or a failed write is
	 * reported as retained data instead of a completed erasure.
	 *
	 * @param string $email Requested email address.
	 * @param int    $page  Page number, unused.
	 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
	 */
	function rytkoset_theme_erase_membership_activation_data( $email, $page = 1 ) {
		unset( $page );

		$email  = rytkoset_theme_normalize_family_member_email( (string) $email );
		$before = rytkoset_theme_get_membership_activation_personal_data( $email );
		$count  = count( $before['log'] ) + count( $before['pending'] );

		if ( $count > 0 ) {
			rytkoset_theme_remove_pending_manual_membership( $email );
			rytkoset_theme_mutate_membership_activation_option(
				rytkoset_theme_get_membership_activation_log_option_name(),
				static function ( $log ) use ( $email ) {
					return array_values(
						array_filter(
							$log,
							static function ( $row ) use ( $email ) {
								return ! rytkoset_theme_membership_activation_log_row_matches( $row, $email );
							}
						)
					);
				}
			);
		}

		$after    = rytkoset_theme_get_membership_activation_personal_data( $email );
		$retained = count( $after['log'] ) + count( $after['pending'] );

		return array(
			'items_removed'  => $retained < $count,
			'items_retained' => $retained > 0,
			'messages'       => $retained > 0
				? array( __( 'Jäsenten aktivointityökalun tietoja ei voitu poistaa. Yritä poistoa uudelleen.', 'rytkoset-theme' ) )
				: array(),
			'done'           => true,
		);
	}
}
