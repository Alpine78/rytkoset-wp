<?php
/**
 * GDPR export and anonymization helpers for event registrations.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Returns the display name used for anonymized event registrations.
 *
 * @return string
 */
function rytkoset_theme_get_anonymized_event_registration_name() {
	return __( 'Anonymisoitu osallistuja', 'rytkoset-theme' );
}

/**
 * Returns registration IDs for a given participant email.
 *
 * Results are in ascending ID order so repeated reads see the same rows first.
 *
 * @param string $email       Participant email address.
 * @param int    $page        Result page.
 * @param int    $per_page    Results per page.
 * @param int[]  $exclude_ids Optional. Registration IDs to leave out (#768).
 * @return int[]
 */
function rytkoset_theme_get_event_registration_ids_by_email( $email, $page = 1, $per_page = 50, $exclude_ids = array() ) {
	$email    = strtolower( sanitize_email( $email ) );
	$page     = max( 1, absint( $page ) );
	$per_page = max( 1, absint( $per_page ) );

	if ( '' === $email || ! is_email( $email ) ) {
		return array();
	}

	$meta_keys = rytkoset_theme_get_event_registration_meta_keys();

	return get_posts(
		array(
			'post_type'              => 'event_registration',
			'post_status'            => 'any',
			'posts_per_page'         => $per_page,
			'offset'                 => ( $page - 1 ) * $per_page,
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'post__not_in'           => array_values( array_filter( array_map( 'absint', (array) $exclude_ids ) ) ),
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- The paginated privacy lookup must match both primary and additional emails.
			'meta_query'             => array(
				'relation' => 'OR',
				array(
					'key'   => $meta_keys['email'],
					'value' => $email,
				),
				array(
					'key'     => $meta_keys['additional_emails'],
					// Quoted boundaries match one complete address in the serialized array.
					'value'   => '"' . $email . '"',
					'compare' => 'LIKE',
				),
			),
		)
	);
}

/**
 * Returns non-anonymized free registration IDs for an event.
 *
 * @param int $event_id Event post ID.
 * @return int[]
 */
function rytkoset_theme_get_event_registration_ids_for_event_anonymization( $event_id ) {
	$event_id = absint( $event_id );

	if ( $event_id <= 0 ) {
		return array();
	}

	$meta_keys = rytkoset_theme_get_event_registration_meta_keys();

	return get_posts(
		array(
			'post_type'              => 'event_registration',
			'post_status'            => 'any',
			'posts_per_page'         => -1,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Selects only records for this event that still need anonymization.
			'meta_query'             => array(
				'relation' => 'AND',
				array(
					'key'   => $meta_keys['event_id'],
					'value' => $event_id,
				),
				array(
					'key'     => $meta_keys['anonymized_at'],
					'compare' => 'NOT EXISTS',
				),
			),
		)
	);
}

/**
 * Anonymizes a single event registration while keeping event and status metadata.
 *
 * @param int $registration_id Registration post ID.
 * @return bool
 */
function rytkoset_theme_anonymize_event_registration( $registration_id ) {
	$registration_id = absint( $registration_id );

	if ( $registration_id <= 0 || 'event_registration' !== get_post_type( $registration_id ) ) {
		return false;
	}

	$meta_keys       = rytkoset_theme_get_event_registration_meta_keys();
	$event_id        = absint( rytkoset_theme_get_event_registration_meta( $registration_id, 'event_id' ) );
	$anonymized_name = rytkoset_theme_get_anonymized_event_registration_name();
	$title           = rytkoset_theme_build_event_registration_title( $anonymized_name, $event_id );

	// Also replaces a name-derived slug, which would otherwise survive the erasure (#748).
	if ( ! rytkoset_theme_sync_event_registration_title( $registration_id, $title ) ) {
		return false;
	}

	update_post_meta( $registration_id, $meta_keys['name'], $anonymized_name );

	// The free-text personal-data source can name the participant or a third party
	// (e.g. a guardian), so it is cleared with the other personal fields. The
	// coded source/informing keys are non-personal operational metadata and stay.
	$personal_keys = array( 'email', 'additional_emails', 'diet', 'notes', 'personal_data_source' );

	foreach ( $personal_keys as $key ) {
		delete_post_meta( $registration_id, $meta_keys[ $key ] );
	}

	// Write the completion marker only after reading back that the personal data is
	// gone (#768): a delete that returns false may simply mean the value was absent,
	// while a failed write must leave the row for the next run.
	if ( (string) get_post_meta( $registration_id, $meta_keys['name'], true ) !== $anonymized_name ) {
		return false;
	}

	foreach ( $personal_keys as $key ) {
		if ( ! empty( get_post_meta( $registration_id, $meta_keys[ $key ], true ) ) ) {
			return false;
		}
	}

	update_post_meta( $registration_id, $meta_keys['anonymized_at'], current_time( 'mysql' ) );

	return true;
}

/**
 * Returns true when a registration still stores an email address (#768).
 *
 * @param int    $registration_id Registration post ID.
 * @param string $email           Lowercase email address.
 * @return bool
 */
function rytkoset_theme_event_registration_references_email( $registration_id, $email ) {
	$primary = strtolower( (string) rytkoset_theme_get_event_registration_meta( $registration_id, 'email' ) );

	return $primary === $email || in_array( $email, array_map( 'strtolower', rytkoset_theme_get_event_registration_additional_emails( $registration_id ) ), true );
}

/**
 * Removes one email address from a registration (#768).
 *
 * The participant's own registration is anonymized; on someone else's registration
 * only the address is removed from the additional participant emails. Success is
 * judged by reading the row back, not by the write functions' return values.
 *
 * @param int    $registration_id Registration post ID.
 * @param string $email           Lowercase email address.
 * @return bool True when the row no longer stores the address.
 */
function rytkoset_theme_erase_event_registration_email( $registration_id, $email ) {
	if ( strtolower( (string) rytkoset_theme_get_event_registration_meta( $registration_id, 'email' ) ) === $email ) {
		rytkoset_theme_anonymize_event_registration( $registration_id );
	} else {
		$keys   = rytkoset_theme_get_event_registration_meta_keys();
		$emails = array_values(
			array_filter(
				rytkoset_theme_get_event_registration_additional_emails( $registration_id ),
				static function ( $address ) use ( $email ) {
					return strtolower( (string) $address ) !== $email;
				}
			)
		);

		if ( empty( $emails ) ) {
			delete_post_meta( $registration_id, $keys['additional_emails'] );
		} else {
			update_post_meta( $registration_id, $keys['additional_emails'], $emails );
		}
	}

	return ! rytkoset_theme_event_registration_references_email( $registration_id, $email );
}

/**
 * Formats a stored GDPR consent timestamp for exports.
 *
 * @param string $timestamp Raw timestamp.
 * @return string
 */
function rytkoset_theme_format_event_registration_consent_timestamp( $timestamp ) {
	$timestamp = absint( $timestamp );

	if ( $timestamp <= 0 ) {
		return '';
	}

	return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
}

/**
 * Registers the event registration personal data exporter.
 *
 * @param array $exporters Registered exporters.
 * @return array
 */
function rytkoset_theme_register_event_registration_personal_data_exporter( $exporters ) {
	$exporters['rytkoset-event-registrations'] = array(
		'exporter_friendly_name' => __( 'Tapahtumailmoittautumiset', 'rytkoset-theme' ),
		'callback'               => 'rytkoset_theme_export_event_registration_personal_data',
	);

	return $exporters;
}
add_filter( 'wp_privacy_personal_data_exporters', 'rytkoset_theme_register_event_registration_personal_data_exporter' );

/**
 * Exports event registration personal data for a participant email.
 *
 * @param string $email_address Email address.
 * @param int    $page          Result page.
 * @return array
 */
function rytkoset_theme_export_event_registration_personal_data( $email_address, $page = 1 ) {
	$email_address    = strtolower( sanitize_email( $email_address ) );
	$per_page         = 50;
	$registration_ids = rytkoset_theme_get_event_registration_ids_by_email( $email_address, $page, $per_page );
	$statuses         = rytkoset_theme_get_event_registration_statuses();
	$items            = array();

	foreach ( $registration_ids as $registration_id ) {
		$event_id      = absint( rytkoset_theme_get_event_registration_meta( $registration_id, 'event_id' ) );
		$status        = rytkoset_theme_get_event_registration_meta( $registration_id, 'status' );
		$consent       = rytkoset_theme_get_event_registration_meta( $registration_id, 'gdpr_consent' );
		$consent_label = rytkoset_theme_format_event_registration_consent_timestamp( $consent );
		$data          = array(
			array(
				'name'  => __( 'Tapahtuma', 'rytkoset-theme' ),
				'value' => $event_id > 0 ? get_the_title( $event_id ) : '',
			),
			array(
				'name'  => __( 'Nimi', 'rytkoset-theme' ),
				'value' => rytkoset_theme_get_event_registration_meta( $registration_id, 'name' ),
			),
			array(
				'name'  => __( 'Sähköposti', 'rytkoset-theme' ),
				'value' => rytkoset_theme_get_event_registration_meta( $registration_id, 'email' ),
			),
			array(
				'name'  => __( 'Ruokarajoitteet ja allergiat', 'rytkoset-theme' ),
				'value' => rytkoset_theme_get_event_registration_meta( $registration_id, 'diet' ),
			),
			array(
				'name'  => __( 'Lisätieto', 'rytkoset-theme' ),
				'value' => rytkoset_theme_get_event_registration_meta( $registration_id, 'notes' ),
			),
			array(
				'name'  => __( 'Tila', 'rytkoset-theme' ),
				'value' => isset( $statuses[ $status ] ) ? $statuses[ $status ] : $status,
			),
			array(
				'name'  => __( 'Ilmoittautumispäivä', 'rytkoset-theme' ),
				'value' => get_the_date( '', $registration_id ) . ' ' . get_the_time( '', $registration_id ),
			),
			array(
				'name'  => __( 'Tietosuojasuostumus', 'rytkoset-theme' ),
				'value' => $consent_label,
			),
		);

		$choice_value = rytkoset_theme_get_event_registration_meta( $registration_id, 'choice' );
		$quantity     = rytkoset_theme_get_event_registration_meta( $registration_id, 'quantity' );

		if ( '' !== $choice_value ) {
			$data[] = array(
				'name'  => rytkoset_theme_get_event_choice_field_label( $event_id ),
				'value' => $choice_value,
			);
		}

		if ( '' !== $quantity ) {
			$data[] = array(
				'name'  => rytkoset_theme_get_event_quantity_field_label( $event_id ),
				'value' => $quantity,
			);
		}

		$additional_emails = rytkoset_theme_get_event_registration_additional_emails( $registration_id );
		if ( strtolower( rytkoset_theme_get_event_registration_meta( $registration_id, 'email' ) ) !== strtolower( $email_address ) ) {
			// A third-party recipient must never receive the registrant's personal data.
			$data = array(
				array(
					'name'  => __( 'Tapahtuma', 'rytkoset-theme' ),
					'value' => get_the_title( $event_id ),
				),
				array(
					'name'  => __( 'Sähköposti', 'rytkoset-theme' ),
					'value' => strtolower( $email_address ),
				),
				array(
					'name'  => __( 'Tietojen lähde', 'rytkoset-theme' ),
					'value' => __( 'Tapahtumaan ilmoittautunut henkilö', 'rytkoset-theme' ),
				),
			);
		} elseif ( ! empty( $additional_emails ) ) {
			$data[] = array(
				'name'  => __( 'Ilmoittamasi muiden osallistujien sähköpostiosoitteet', 'rytkoset-theme' ),
				'value' => implode( ', ', $additional_emails ),
			);
		}

		$items[] = array(
			'group_id'    => 'rytkoset-event-registrations',
			'group_label' => __( 'Tapahtumailmoittautumiset', 'rytkoset-theme' ),
			'item_id'     => 'event-registration-' . $registration_id,
			'data'        => $data,
		);
	}

	return array(
		'data' => $items,
		'done' => count( $registration_ids ) < $per_page,
	);
}

/**
 * Registers the event registration personal data eraser.
 *
 * @param array $erasers Registered erasers.
 * @return array
 */
function rytkoset_theme_register_event_registration_personal_data_eraser( $erasers ) {
	$erasers['rytkoset-event-registrations'] = array(
		'eraser_friendly_name' => __( 'Tapahtumailmoittautumiset', 'rytkoset-theme' ),
		'callback'             => 'rytkoset_theme_erase_event_registration_personal_data',
	);

	return $erasers;
}
add_filter( 'wp_privacy_personal_data_erasers', 'rytkoset_theme_register_event_registration_personal_data_eraser' );

/**
 * Erases event registration personal data for a participant email by anonymizing rows.
 *
 * @param string $email_address Email address.
 * @param int    $page          Result page. Intentionally ignored to avoid skipped rows after anonymization.
 * @return array
 */
function rytkoset_theme_erase_event_registration_personal_data( $email_address, $page = 1 ) {
	unset( $page );
	$email_address = strtolower( sanitize_email( $email_address ) );

	$per_page = 50;
	$removed  = 0;
	$retained = 0;
	$messages = array();
	$failed   = array();

	// Processed rows drop out of the email match, so every call reads from the start.
	// Rows that keep failing would otherwise fill every page and the eraser would never
	// finish (#768): within one call they are excluded and the traversal continues until
	// a batch makes progress or the matching rows run out. Each unfinished call removes
	// at least one row, so the eraser always ends.
	do {
		$registration_ids = rytkoset_theme_get_event_registration_ids_by_email( $email_address, 1, $per_page, $failed );
		$batch_removed    = 0;

		foreach ( $registration_ids as $registration_id ) {
			if ( rytkoset_theme_erase_event_registration_email( $registration_id, $email_address ) ) {
				++$removed;
				++$batch_removed;
				continue;
			}

			++$retained;
			$failed[] = (int) $registration_id;
		}

		$exhausted = count( $registration_ids ) < $per_page;
	} while ( ! $exhausted && 0 === $batch_removed );

	// Only the final call has seen every row that still matches, so its count is the
	// total that could not be erased; earlier calls would report the same rows again.
	if ( ! $exhausted ) {
		$retained = 0;
	}

	if ( $removed > 0 ) {
		$messages[] = sprintf(
			/* translators: %d: registrations with removed personal data */
			_n( 'Henkilötietoja poistettiin %d tapahtumailmoittautumisesta.', 'Henkilötietoja poistettiin %d tapahtumailmoittautumisesta.', $removed, 'rytkoset-theme' ),
			$removed
		);
	}

	if ( $retained > 0 ) {
		$messages[] = 1 === $retained
			? __( 'Yhtä tapahtumailmoittautumista ei voitu anonymisoida.', 'rytkoset-theme' )
			: sprintf(
				/* translators: %d: retained registration count */
				__( '%d tapahtumailmoittautumista ei voitu anonymisoida.', 'rytkoset-theme' ),
				$retained
			);
	}

	return array(
		'items_removed'  => $removed > 0,
		'items_retained' => $retained > 0,
		'messages'       => $messages,
		'done'           => $exhausted,
	);
}

/**
 * Handles event-specific free registration mass anonymization from the participants admin page.
 *
 * @return void
 */
function rytkoset_theme_handle_event_free_registrations_anonymization() {
	if ( ! current_user_can( 'edit_others_event_registrations' ) ) {
		wp_die( esc_html__( 'Sinulla ei ole oikeutta anonymisoida ilmoittautumisia.', 'rytkoset-theme' ) );
	}

	check_admin_referer( 'rytkoset_anonymize_event_free_registrations', 'rytkoset_event_anonymize_nonce' );

	$event_id = isset( $_POST['event_id'] ) ? absint( wp_unslash( $_POST['event_id'] ) ) : 0;
	$confirm  = isset( $_POST['confirm_anonymization'] ) && '1' === wp_unslash( $_POST['confirm_anonymization'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Exact allowlisted comparison.
	$notice   = 'error';
	$count    = 0;

	if ( $event_id > 0 && 'rytkoset_event' === get_post_type( $event_id ) && $confirm ) {
		$registration_ids = rytkoset_theme_get_event_registration_ids_for_event_anonymization( $event_id );

		foreach ( $registration_ids as $registration_id ) {
			if ( rytkoset_theme_anonymize_event_registration( $registration_id ) ) {
				++$count;
			}
		}

		$notice = 'success';
	} elseif ( ! $confirm ) {
		$notice = 'missing_confirmation';
	}

	$redirect_url = add_query_arg(
		array(
			'post_type'                 => 'rytkoset_event',
			'page'                      => 'rytkoset-event-participants',
			'event_id'                  => $event_id,
			'rytkoset_anonymize_notice' => $notice,
			'rytkoset_anonymize_count'  => $count,
		),
		admin_url( 'edit.php' )
	);

	wp_safe_redirect( $redirect_url );
	exit;
}
add_action( 'admin_post_rytkoset_anonymize_event_free_registrations', 'rytkoset_theme_handle_event_free_registrations_anonymization' );
