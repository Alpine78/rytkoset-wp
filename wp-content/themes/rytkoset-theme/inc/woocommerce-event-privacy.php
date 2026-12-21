<?php
/** Privacy Tools support for paid event participant addresses. */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Finds orders with an explicitly supplied participant address, in ascending ID order. */
function rytkoset_theme_get_paid_event_orders_by_participant_email( $email, $page = 1, $per_page = 50, $exclude_ids = array() ) {
	$email = sanitize_email( $email );
	if ( ! is_email( $email ) || ! function_exists( 'wc_get_orders' ) ) {
		return array();
	}
	$keys = array();
	for ( $index = 1; $index <= rytkoset_theme_get_paid_event_max_participants(); $index++ ) {
		$keys[] = sprintf( '_wc_other/rytkoset/participant_%d_email', $index );
	}
	// One clause with a key list becomes a single `meta_key IN (...)` join. An OR of one
	// clause per key made HPOS join the meta table ten times, which grows combinatorially
	// with each order's meta rows and could keep a privacy request running for minutes (#768).
	$meta_query = array(
		array(
			'key'     => $keys,
			'value'   => $email,
			'compare' => '=',
		),
	);
	return wc_get_orders(
		array(
			'limit'      => max( 1, absint( $per_page ) ),
			'page'       => max( 1, absint( $page ) ),
			'orderby'    => 'ID',
			'order'      => 'ASC',
			'exclude'    => array_values( array_filter( array_map( 'absint', (array) $exclude_ids ) ) ),
			'meta_query' => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One meta clause matches the address across participant email keys.
		)
	);
}

/** Returns only the requested person's rows, without exposing the buyer or other participants. */
function rytkoset_theme_get_paid_event_matching_participants( $order, $email ) {
	$matches = array();
	foreach ( rytkoset_theme_get_paid_event_order_participant_contexts( $order ) as $position => $context ) {
		$index  = $position + 1;
		$stored = rytkoset_theme_get_order_additional_checkout_field_value( $order, sprintf( 'rytkoset/participant_%d_email', $index ) );
		if ( '' === $stored || 0 !== strcasecmp( $stored, $email ) ) {
			continue;
		}
		$choice_field      = 'tampere_2026' === $context['mode'] ? 'friday_buffet' : 'choice';
		$choice            = '' !== $context['choice_label']
			? rytkoset_theme_format_paid_event_choice(
				$context['choice_label'],
				rytkoset_theme_get_order_additional_checkout_field_bool( $order, sprintf( 'rytkoset/participant_%d_%s', $index, $choice_field ) )
			)
			: '';
		$matches[ $index ] = array(
			'name'   => rytkoset_theme_get_order_additional_checkout_field_value( $order, sprintf( 'rytkoset/participant_%d_name', $index ) ),
			'email'  => $stored,
			'diet'   => rytkoset_theme_get_order_additional_checkout_field_value( $order, sprintf( 'rytkoset/participant_%d_diet', $index ) ),
			'choice' => $choice,
		);
	}
	return $matches;
}

/** Registers the participant-only exporter beside WooCommerce's buyer exporter. */
function rytkoset_theme_register_paid_event_privacy_exporter( $exporters ) {
	$exporters['rytkoset-paid-event-participants'] = array(
		'exporter_friendly_name' => __( 'Maksullisten tapahtumien osallistujat', 'rytkoset-theme' ),
		'callback'               => 'rytkoset_theme_export_paid_event_participant_data',
	);
	return $exporters;
}
add_filter( 'wp_privacy_personal_data_exporters', 'rytkoset_theme_register_paid_event_privacy_exporter' );

/** Exports only participant fields belonging to the requested address. */
function rytkoset_theme_export_paid_event_participant_data( $email, $page = 1 ) {
	$orders = rytkoset_theme_get_paid_event_orders_by_participant_email( $email, $page );
	$data   = array();
	foreach ( $orders as $order ) {
		foreach ( rytkoset_theme_get_paid_event_matching_participants( $order, $email ) as $index => $participant ) {
			$data[] = array(
				'group_id'    => 'rytkoset-paid-event-participants',
				'group_label' => __( 'Maksullisen tapahtuman osallistuminen', 'rytkoset-theme' ),
				'item_id'     => 'paid-event-participant-' . $order->get_id() . '-' . $index,
				'data'        => array(
					array(
						'name'  => __( 'Nimi', 'rytkoset-theme' ),
						'value' => $participant['name'],
					),
					array(
						'name'  => __( 'Sähköposti', 'rytkoset-theme' ),
						'value' => $participant['email'],
					),
					array(
						'name'  => __( 'Ruokarajoitteet ja allergiat', 'rytkoset-theme' ),
						'value' => $participant['diet'],
					),
					array(
						'name'  => __( 'Lisävalinta', 'rytkoset-theme' ),
						'value' => $participant['choice'],
					),
				),
			);
		}
	}
	return array(
		'data' => $data,
		'done' => count( $orders ) < 50,
	);
}

/** Registers erasure of the requested participant's fields only. */
function rytkoset_theme_register_paid_event_privacy_eraser( $erasers ) {
	$erasers['rytkoset-paid-event-participants'] = array(
		'eraser_friendly_name' => __( 'Maksullisten tapahtumien osallistujat', 'rytkoset-theme' ),
		'callback'             => 'rytkoset_theme_erase_paid_event_participant_data',
	);
	return $erasers;
}
add_filter( 'wp_privacy_personal_data_erasers', 'rytkoset_theme_register_paid_event_privacy_eraser' );

/**
 * Returns the participant positions of an order that store an email address (#768).
 *
 * Reads the stored participant fields directly, so an address is found even when the
 * order's current items no longer describe that participant position.
 */
function rytkoset_theme_get_paid_event_participant_email_indices( $order, $email ) {
	$indices = array();

	for ( $index = 1; $index <= rytkoset_theme_get_paid_event_max_participants(); $index++ ) {
		$stored = (string) $order->get_meta( sprintf( '_wc_other/rytkoset/participant_%d_email', $index ), true );

		if ( '' !== $stored && 0 === strcasecmp( trim( $stored ), $email ) ) {
			$indices[] = $index;
		}
	}

	return $indices;
}

/**
 * Anonymizes only the participant fields that store the address; the order and buyer data remain intact.
 *
 * Every call reads from the start because erased orders drop out of the match. Orders
 * that cannot be changed are excluded within the call so the traversal reaches later
 * orders, and the eraser always finishes (#768).
 */
function rytkoset_theme_erase_paid_event_participant_data( $email, $page = 1 ) {
	unset( $page );
	$email    = trim( sanitize_email( $email ) );
	$per_page = 50;
	$removed  = 0;
	$failed   = array();

	do {
		$orders        = rytkoset_theme_get_paid_event_orders_by_participant_email( $email, 1, $per_page, $failed );
		$batch_removed = 0;

		foreach ( $orders as $order ) {
			$indices = rytkoset_theme_get_paid_event_participant_email_indices( $order, $email );

			foreach ( $indices as $index ) {
				$order->update_meta_data( sprintf( '_wc_other/rytkoset/participant_%d_name', $index ), __( 'Anonymisoitu osallistuja', 'rytkoset-theme' ) );
				$order->delete_meta_data( sprintf( '_wc_other/rytkoset/participant_%d_email', $index ) );
				$order->delete_meta_data( sprintf( '_wc_other/rytkoset/participant_%d_diet', $index ) );
				$order->delete_meta_data( sprintf( '_wc_other/rytkoset/participant_%d_choice', $index ) );
				$order->delete_meta_data( sprintf( '_wc_other/rytkoset/participant_%d_friday_buffet', $index ) );
			}

			$saved = true;

			if ( ! empty( $indices ) ) {
				try {
					$order->save();
				} catch ( Exception $exception ) {
					$saved = false;
				}
			}

			if ( ! empty( $indices ) && $saved && empty( rytkoset_theme_get_paid_event_participant_email_indices( $order, $email ) ) ) {
				++$removed;
				++$batch_removed;
				continue;
			}

			$failed[] = (int) $order->get_id();
		}

		$exhausted = count( $orders ) < $per_page;
	} while ( ! $exhausted && 0 === $batch_removed );

	$retained = $exhausted ? count( $failed ) : 0;

	return array(
		'items_removed'  => $removed > 0,
		'items_retained' => $retained > 0,
		'messages'       => $retained > 0
			? array(
				sprintf(
					/* translators: %d: number of orders. */
					_n( 'Osallistujan tietoja ei voitu poistaa %d tilauksesta.', 'Osallistujan tietoja ei voitu poistaa %d tilauksesta.', $retained, 'rytkoset-theme' ),
					$retained
				),
			)
			: array(),
		'done'           => $exhausted,
	);
}
