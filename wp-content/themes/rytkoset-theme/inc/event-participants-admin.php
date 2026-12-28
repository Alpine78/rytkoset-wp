<?php
/**
 * Yhdistetty osallistujalistan hallinta adminille.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Returns normalized rows for free event registrations.
 *
 * @param int    $event_id      Event post ID.
 * @param string $status_filter Optional registration status filter.
 * @return array
 */
function rytkoset_theme_get_event_free_participants( $event_id, $status_filter = '' ) {
	$event_id = absint( $event_id );

	if ( $event_id <= 0 ) {
		return array();
	}

	$meta_keys = rytkoset_theme_get_event_registration_meta_keys();
	$statuses  = rytkoset_theme_get_event_registration_statuses();

	$query_args = array(
		'post_type'      => 'event_registration',
		'post_status'    => 'any',
		'posts_per_page' => -1,
		'orderby'        => 'date',
		'order'          => 'DESC',
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Registration posts store their event association in post meta.
		'meta_query'     => array(
			array(
				'key'   => $meta_keys['event_id'],
				'value' => $event_id,
			),
		),
	);

	$registrations = get_posts( $query_args );
	$rows          = array();

	foreach ( $registrations as $registration ) {
		$status = rytkoset_theme_get_event_registration_meta( $registration->ID, 'status' );

		if ( '' === $status ) {
			$status = 'pending';
		}

		if ( '' !== $status_filter && $status_filter !== $status ) {
			continue;
		}

		$name   = rytkoset_theme_get_event_registration_meta( $registration->ID, 'name' );
		$origin = rytkoset_theme_normalize_event_registration_source(
			rytkoset_theme_get_event_registration_meta( $registration->ID, 'source' )
		);

		$rows[] = array(
			'name'              => '' !== $name ? $name : __( 'Nimetön osallistuja', 'rytkoset-theme' ),
			'email'             => rytkoset_theme_get_event_registration_meta( $registration->ID, 'email' ),
			'additional_emails' => rytkoset_theme_get_event_registration_additional_emails( $registration->ID ),
			'phone'             => '',
			'diet'              => rytkoset_theme_get_event_registration_meta( $registration->ID, 'diet' ),
			'notes'             => rytkoset_theme_get_event_registration_meta( $registration->ID, 'notes' ),
			'choice'            => rytkoset_theme_get_event_registration_meta( $registration->ID, 'choice' ),
			'quantity'          => absint( rytkoset_theme_get_event_registration_meta( $registration->ID, 'quantity' ) ),
			'participant_type'  => '',
			'friday_buffet'     => false,
			'status'            => $status,
			'status_label'      => isset( $statuses[ $status ] ) ? $statuses[ $status ] : $statuses['pending'],
			'source'            => 'free',
			'origin'            => $origin,
			'origin_label'      => rytkoset_theme_get_event_registration_source_label( $registration->ID ),
			'created'           => get_the_date( '', $registration ),
			'contact_name'      => '' !== $name ? $name : '',
			'contact_email'     => rytkoset_theme_get_event_registration_meta( $registration->ID, 'email' ),
			'edit_url'          => (string) get_edit_post_link( $registration->ID, '' ),
			'registration_id'   => (int) $registration->ID,
			'order_id'          => null,
			'order_number'      => null,
			'order_status'      => '',
			'event_id'          => $event_id,
			'event_title'       => get_the_title( $event_id ),
		);
	}

	return $rows;
}

/**
 * Returns supported-status WooCommerce orders for one event product.
 *
 * The line-item tables are shared by HPOS and legacy order storage. Find
 * matching IDs there, then let WooCommerce handle statuses and ordering.
 * @param int  $product_id Linked WooCommerce product or variation ID.
 * @param bool $refresh    Whether to bypass the request's order cache.
 * @return WC_Order[]
 */
function rytkoset_theme_get_event_product_orders( $product_id, $refresh = false ) {
	static $orders_by_product = array();

	if ( ! $refresh && isset( $orders_by_product[ $product_id ] ) ) {
		return $orders_by_product[ $product_id ];
	}

	global $wpdb;

	$order_items    = $wpdb->prefix . 'woocommerce_order_items';
	$order_itemmeta = $wpdb->prefix . 'woocommerce_order_itemmeta';

	// Match stored IDs for deleted products too. Also include variations
	// currently under this product, as the row builder checks their parent.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- WooCommerce has no line-item product argument. The table names use trusted prefixes and the results are cached for this request.
	$order_ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT DISTINCT items.order_id
			FROM {$order_items} AS items
			INNER JOIN {$order_itemmeta} AS reference ON reference.order_item_id = items.order_item_id
			WHERE items.order_item_type = 'line_item'
				AND reference.meta_key IN ( '_product_id', '_variation_id' )
				AND ( reference.meta_value = %d OR reference.meta_value IN (
					SELECT ID FROM {$wpdb->posts}
					WHERE post_type = 'product_variation' AND post_parent = %d
				) )",
			$product_id,
			$product_id
		)
	);
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	if ( empty( $order_ids ) ) {
		// WooCommerce treats an empty post__in as no restriction.
		$orders_by_product[ $product_id ] = array();

		return array();
	}

	$orders = wc_get_orders(
		array(
			'post__in' => array_map( 'intval', $order_ids ),
			'limit'    => -1,
			'orderby'  => 'date',
			'order'    => 'DESC',
			'return'   => 'objects',
			'status'   => rytkoset_theme_get_supported_order_statuses(),
		)
	);

	$orders_by_product[ $product_id ] = is_array( $orders ) ? $orders : array();

	return $orders_by_product[ $product_id ];
}

/**
 * Returns normalized rows for paid event participants.
 *
 * Looks up orders that contain the WooCommerce product linked to the event.
 * For Tampere 2026 events the per-order multi-participant schema is honored;
 * for other paid events the order's billing contact is used as a single
 * participant per ordered quantity.
 *
 * @param int  $event_id       Event post ID.
 * @param bool $refresh_orders Whether to bypass the request's order cache.
 * @return array
 */
function rytkoset_theme_get_event_paid_participants( $event_id, $refresh_orders = false ) {
	$event_id = absint( $event_id );

	if ( $event_id <= 0 || ! function_exists( 'wc_get_orders' ) ) {
		return array();
	}

	$product_id = (int) get_post_meta( $event_id, rytkoset_theme_get_event_product_meta_key(), true );

	if ( $product_id <= 0 ) {
		return array();
	}

	$orders = rytkoset_theme_get_event_product_orders( $product_id, $refresh_orders );

	$rows = array();

	foreach ( $orders as $order ) {
		if ( ! $order instanceof WC_Order ) {
			continue;
		}

		$order_has_product = false;
		$quantity          = 0;

		foreach ( $order->get_items() as $item ) {
			if ( in_array( $product_id, rytkoset_theme_get_order_item_product_reference_ids( $item ), true ) ) {
				$order_has_product = true;
				$quantity         += (int) $item->get_quantity();
			}
		}

		if ( ! $order_has_product ) {
			continue;
		}

		$contact_name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );

		if ( '' === $contact_name ) {
			$contact_name = __( 'Nimi puuttuu', 'rytkoset-theme' );
		}

		$contact_email = (string) $order->get_billing_email();
		$contact_phone = (string) $order->get_billing_phone();
		$order_status  = $order->get_status();
		$status_label  = wc_get_order_status_name( $order_status );
		$created       = wp_date( get_option( 'date_format' ), $order->get_date_created() ? $order->get_date_created()->getTimestamp() : null );
		$edit_url      = (string) admin_url( 'admin.php?page=wc-orders&action=edit&id=' . $order->get_id() );

		if ( rytkoset_theme_order_has_paid_event_participant_product( $order, $product_id ) ) {
			$participants = rytkoset_theme_get_paid_event_order_participants( $order, $product_id );

			if ( empty( $participants ) ) {
				continue;
			}

			foreach ( $participants as $participant ) {
				$participant_name = isset( $participant['name'] ) && '' !== $participant['name']
					? $participant['name']
					: __( 'Nimi puuttuu', 'rytkoset-theme' );

				$rows[] = array(
					'name'              => $participant_name,
					'email'             => (string) ( $participant['email'] ?? '' ),
					'phone'             => '',
					'diet'              => isset( $participant['diet'] ) ? (string) $participant['diet'] : '',
					'notes'             => '',
					'participant_type'  => isset( $participant['participant_type'] ) ? (string) $participant['participant_type'] : '',
					'friday_buffet'     => $participant['friday_buffet'],
					'paid_choice_label' => $participant['choice_label'],
					'paid_choice'       => $participant['choice'],
					'status'            => 'paid',
					'status_label'      => $status_label,
					'source'            => 'paid',
					'origin'            => 'paid',
					'origin_label'      => __( 'Maksullinen', 'rytkoset-theme' ),
					'created'           => $created,
					'contact_name'      => $contact_name,
					'contact_email'     => $contact_email,
					'edit_url'          => $edit_url,
					'registration_id'   => 0,
					'order_id'          => $order->get_id(),
					'order_number'      => $order->get_order_number(),
					'order_status'      => $order_status,
					'event_id'          => $event_id,
					'event_title'       => get_the_title( $event_id ),
				);
			}

			continue;
		}

		$units = max( 1, $quantity );

		for ( $i = 0; $i < $units; $i++ ) {
			$rows[] = array(
				'name'             => $contact_name,
				'email'            => $contact_email,
				'phone'            => $contact_phone,
				'diet'             => '',
				'notes'            => (string) $order->get_customer_note(),
				'participant_type' => '',
				'friday_buffet'    => false,
				'status'           => 'paid',
				'status_label'     => $status_label,
				'source'           => 'paid',
				'origin'           => 'paid',
				'origin_label'     => __( 'Maksullinen', 'rytkoset-theme' ),
				'created'          => $created,
				'contact_name'     => $contact_name,
				'contact_email'    => $contact_email,
				'edit_url'         => $edit_url,
				'registration_id'  => 0,
				'order_id'         => $order->get_id(),
				'order_number'     => $order->get_order_number(),
				'order_status'     => $order_status,
				'event_id'         => $event_id,
				'event_title'      => get_the_title( $event_id ),
			);
		}
	}

	return $rows;
}

/**
 * Returns unified participant rows for an event.
 *
 * @param int    $event_id      Event post ID.
 * @param string $status_filter Optional status filter.
 *                              Accepts a free registration status, 'paid' or '' for all.
 * @param bool   $refresh_orders Whether to bypass the request's order cache.
 * @return array
 */
function rytkoset_theme_get_event_participants( $event_id, $status_filter = '', $refresh_orders = false ) {
	$event_id = absint( $event_id );

	if ( $event_id <= 0 ) {
		return array();
	}

	$rows = array();

	if ( 'paid' !== $status_filter ) {
		$free_filter = '' === $status_filter ? '' : $status_filter;
		$rows        = array_merge( $rows, rytkoset_theme_get_event_free_participants( $event_id, $free_filter ) );
	}

	$statuses = rytkoset_theme_get_event_registration_statuses();

	if ( '' === $status_filter || 'paid' === $status_filter ) {
		$rows = array_merge( $rows, rytkoset_theme_get_event_paid_participants( $event_id, $refresh_orders ) );
	}

	if ( '' !== $status_filter && isset( $statuses[ $status_filter ] ) ) {
		$rows = array_values(
			array_filter(
				$rows,
				static function ( $row ) use ( $status_filter ) {
								return isset( $row['status'] ) && $status_filter === $row['status'];
				}
			)
		);
	}

	return $rows;
}

/**
 * Returns aggregated participant rows across all events.
 *
 * @param string $status_filter  Optional status filter.
 * @param bool   $refresh_orders Whether to bypass the request's order cache.
 * @return array
 */
function rytkoset_theme_get_all_events_participants( $status_filter = '', $refresh_orders = false ) {
	$events = get_posts(
		array(
			'post_type'      => 'rytkoset_event',
			'post_status'    => array( 'publish', 'future', 'draft', 'private' ),
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	);

	$rows = array();

	if ( ! is_array( $events ) ) {
		return $rows;
	}

	foreach ( $events as $event_id ) {
		$rows = array_merge( $rows, rytkoset_theme_get_event_participants( (int) $event_id, $status_filter, $refresh_orders ) );
	}

	return $rows;
}

/**
 * Returns the WooCommerce order statuses that must never receive event messaging
 * or a feedback request.
 *
 * A cancelled, refunded or failed order is not an active participation, so its
 * billing contact must be excluded from any automatically built recipient set
 * even when the admin picked the "Kaikki" status filter.
 *
 * @return string[]
 */
function rytkoset_theme_get_event_feedback_inactive_order_statuses() {
	return (array) apply_filters(
		'rytkoset_theme_event_feedback_inactive_order_statuses',
		array( 'cancelled', 'refunded', 'failed' )
	);
}

/**
 * Filters participant rows down to an active participation audience.
 *
 * Removes rows whose WooCommerce order is cancelled, refunded or failed, and
 * removes cancelled free registrations unless the caller explicitly asked for
 * the `cancelled` status (so the messaging tool can still be pointed at
 * cancelled participants on purpose). Used to build the event-messaging and
 * feedback-request recipient sets so a cancelled participant is never contacted
 * by an automatically built "Kaikki" audience.
 *
 * @param array  $rows          Participant rows.
 * @param string $status_filter Status filter the rows were fetched with.
 * @return array
 */
function rytkoset_theme_filter_active_event_participants( $rows, $status_filter = '' ) {
	if ( ! is_array( $rows ) ) {
		return array();
	}

	$inactive_order_statuses = rytkoset_theme_get_event_feedback_inactive_order_statuses();
	$keep_cancelled_free     = 'cancelled' === $status_filter;

	return array_values(
		array_filter(
			$rows,
			static function ( $row ) use ( $inactive_order_statuses, $keep_cancelled_free ) {
				if ( ! is_array( $row ) ) {
					return false;
				}

				if ( isset( $row['source'] ) && 'paid' === $row['source'] ) {
					$order_status = isset( $row['order_status'] ) ? (string) $row['order_status'] : '';

					return ! in_array( $order_status, $inactive_order_statuses, true );
				}

				if ( $keep_cancelled_free ) {
					return true;
				}

				return ! ( isset( $row['status'] ) && 'cancelled' === $row['status'] );
			}
		)
	);
}

/**
 * Registers the unified event participants submenu under the Events CPT.
 */
function rytkoset_theme_register_event_participants_admin_page() {
	add_submenu_page(
		'edit.php?post_type=rytkoset_event',
		__( 'Osallistujat', 'rytkoset-theme' ),
		__( 'Osallistujat', 'rytkoset-theme' ),
		'edit_others_event_registrations',
		'rytkoset-event-participants',
		'rytkoset_theme_render_event_participants_admin_page'
	);
}
add_action( 'admin_menu', 'rytkoset_theme_register_event_participants_admin_page' );

/**
 * Returns published events for the admin event picker, sorted by event date DESC.
 *
 * @return WP_Post[]
 */
function rytkoset_theme_get_event_participants_admin_events() {
	$events = get_posts(
		array(
			'post_type'                => 'rytkoset_event',
			'post_status'              => array( 'publish', 'future', 'draft', 'private' ),
			'posts_per_page'           => -1,
			'orderby'                  => 'meta_value',
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- The admin event selector sorts by the date stored in post meta.
							'meta_key' => '_rytkoset_event_date',
			'order'                    => 'DESC',
		)
	);

	return is_array( $events ) ? $events : array();
}

/**
 * Returns status filter options for the participants admin page.
 *
 * @return array<string,string>
 */
function rytkoset_theme_get_event_participants_admin_status_options() {
	$options = array(
		'' => __( 'Kaikki', 'rytkoset-theme' ),
	);

	foreach ( rytkoset_theme_get_event_registration_statuses() as $key => $label ) {
		$options[ $key ] = sprintf(
			/* translators: %s: free registration status label */
			__( 'Maksuton: %s', 'rytkoset-theme' ),
			$label
		);
	}

	$options['paid'] = __( 'Maksulliset', 'rytkoset-theme' );

	return $options;
}

/**
 * Builds the event-choice participant summary for the admin page.
 *
 * Cancelled rows are intentionally skipped because the summary is used for
 * operational headcounts. When quantity collection is enabled, each row counts
 * as its saved quantity; otherwise each row counts as one registration.
 *
 * @param array $rows                Participant rows.
 * @param bool  $has_quantity_column Whether quantity counts units instead of registrations.
 * @return array{total:int,breakdown:array<string,int>}
 */
function rytkoset_theme_get_event_participant_choice_summary( $rows, $has_quantity_column ) {
	$summary = array(
		'total'     => 0,
		'breakdown' => array(),
	);

	foreach ( $rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}

		if ( isset( $row['status'] ) && 'cancelled' === $row['status'] ) {
			continue;
		}

		$units             = $has_quantity_column ? max( 1, isset( $row['quantity'] ) ? (int) $row['quantity'] : 1 ) : 1;
		$summary['total'] += $units;
		$choice            = isset( $row['choice'] ) ? trim( (string) $row['choice'] ) : '';

		if ( '' === $choice ) {
			$choice = __( 'Ei valintaa', 'rytkoset-theme' );
		}

		if ( ! isset( $summary['breakdown'][ $choice ] ) ) {
			$summary['breakdown'][ $choice ] = 0;
		}

		$summary['breakdown'][ $choice ] += $units;
	}

	return $summary;
}

/**
 * Maps a participant row's status to a status badge variant (#695).
 *
 * The status label itself is kept as is; merging WooCommerce's "Processing"
 * and "Completed" into one "Paid" word is a separate board decision.
 *
 * @param array $row Participant row.
 * @return string success|warning|error|neutral
 */
function rytkoset_theme_get_event_participant_status_variant( $row ) {
	if ( isset( $row['source'] ) && 'paid' === $row['source'] ) {
		$status = isset( $row['order_status'] ) ? preg_replace( '/^wc-/', '', (string) $row['order_status'] ) : '';
		$map    = array(
			'completed'  => 'success',
			'processing' => 'success',
			'pending'    => 'warning',
			'on-hold'    => 'warning',
			'failed'     => 'error',
		);
	} else {
		$status = isset( $row['status'] ) ? (string) $row['status'] : '';
		$map    = array(
			'confirmed' => 'success',
			'pending'   => 'warning',
		);
	}

	return isset( $map[ $status ] ) ? $map[ $status ] : 'neutral';
}

/**
 * Builds the summary cards for the participants admin page (#695).
 *
 * @param array $rows Participant rows.
 * @return array{total:int,free:int,paid:int,statuses:array<string,array{count:int,variant:string}>,diet:int}
 */
function rytkoset_theme_get_event_participants_overview( $rows ) {
	$overview = array(
		'total'    => 0,
		'free'     => 0,
		'paid'     => 0,
		'statuses' => array(),
		'diet'     => 0,
	);

	foreach ( $rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}

		++$overview['total'];

		if ( isset( $row['source'] ) && 'paid' === $row['source'] ) {
			++$overview['paid'];
		} else {
			++$overview['free'];
		}

		$label = isset( $row['status_label'] ) ? trim( (string) $row['status_label'] ) : '';

		if ( '' !== $label ) {
			if ( ! isset( $overview['statuses'][ $label ] ) ) {
				$overview['statuses'][ $label ] = array(
					'count'   => 0,
					'variant' => rytkoset_theme_get_event_participant_status_variant( $row ),
				);
			}

			++$overview['statuses'][ $label ]['count'];
		}

		if ( '' !== trim( (string) ( $row['diet'] ?? '' ) ) ) {
			++$overview['diet'];
		}
	}

	return $overview;
}

/**
 * Renders the CSV export form for the unified event participants admin page.
 *
 * @param int    $selected_event  Selected event ID (0 for all events).
 * @param string $selected_status Selected status filter.
 * @return void
 */
function rytkoset_theme_render_event_participants_export_form( $selected_event, $selected_status ) {
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="alignleft actions">
		<input type="hidden" name="action" value="rytkoset_export_event_participants_csv" />
		<input type="hidden" name="event_id" value="<?php echo esc_attr( (string) absint( $selected_event ) ); ?>" />
		<input type="hidden" name="status" value="<?php echo esc_attr( $selected_status ); ?>" />
		<?php wp_nonce_field( 'rytkoset_export_event_participants_csv', 'rytkoset_event_participants_csv_nonce' ); ?>
		<?php submit_button( __( 'Vie CSV', 'rytkoset-theme' ), 'secondary', '', false ); ?>
	</form>
	<?php
}

/**
 * Renders feedback for event registration mass anonymization.
 *
 * @return void
 */
function rytkoset_theme_render_event_participants_anonymization_notice() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only redirect feedback set by the nonce-protected anonymization action.
	$notice = isset( $_GET['rytkoset_anonymize_notice'] ) ? sanitize_key( wp_unslash( $_GET['rytkoset_anonymize_notice'] ) ) : '';

	if ( '' === $notice ) {
		return;
	}

	$count = isset( $_GET['rytkoset_anonymize_count'] ) ? absint( wp_unslash( $_GET['rytkoset_anonymize_count'] ) ) : 0;
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	if ( 'success' === $notice ) {
		printf(
			'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
			esc_html(
				sprintf(
							/* translators: %d: anonymized registration count */
					_n( '%d maksuton ilmoittautuminen anonymisoitiin.', '%d maksutonta ilmoittautumista anonymisoitiin.', $count, 'rytkoset-theme' ),
					$count
				)
			)
		);
		return;
	}

	if ( 'missing_confirmation' === $notice ) {
		echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Anonymisointia ei tehty, koska vahvistus puuttui.', 'rytkoset-theme' ) . '</p></div>';
		return;
	}

	echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Ilmoittautumisten anonymisointi epäonnistui.', 'rytkoset-theme' ) . '</p></div>';
}

/**
 * Renders the event-specific free registration anonymization form.
 *
 * @param int $selected_event Selected event ID.
 * @return void
 */
function rytkoset_theme_render_event_participants_anonymization_form( $selected_event ) {
	$selected_event = absint( $selected_event );

	if ( $selected_event <= 0 || 'rytkoset_event' !== get_post_type( $selected_event ) ) {
		return;
	}

	$count = function_exists( 'rytkoset_theme_get_event_registration_ids_for_event_anonymization' )
		? count( rytkoset_theme_get_event_registration_ids_for_event_anonymization( $selected_event ) )
		: 0;
	?>
	<div class="postbox" style="margin-top:16px; max-width:760px;">
		<div class="inside">
			<h2><?php esc_html_e( 'GDPR: maksuttomien ilmoittautumisten anonymisointi', 'rytkoset-theme' ); ?></h2>
			<p>
				<?php esc_html_e( 'Toiminto anonymisoi valitun tapahtuman maksuttomat ilmoittautumiset. Se poistaa nimet, sähköpostiosoitteet, ruokarajoitteet ja lisätiedot, mutta säilyttää ilmoittautumisrivit, tapahtuman ja statuksen raportointia varten.', 'rytkoset-theme' ); ?>
			</p>
			<p>
				<strong><?php esc_html_e( 'Huom:', 'rytkoset-theme' ); ?></strong>
				<?php esc_html_e( 'Toiminto ei koske WooCommerce-tilauksia tai Tampere 2026 -osallistujakenttiä.', 'rytkoset-theme' ); ?>
			</p>
			<?php if ( $count > 0 ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="rytkoset_anonymize_event_free_registrations" />
					<input type="hidden" name="event_id" value="<?php echo esc_attr( (string) $selected_event ); ?>" />
					<?php wp_nonce_field( 'rytkoset_anonymize_event_free_registrations', 'rytkoset_event_anonymize_nonce' ); ?>
					<p>
						<label>
							<input type="checkbox" name="confirm_anonymization" value="1" required />
							<?php
							echo esc_html(
								sprintf(
									/* translators: %d: anonymizable registration count */
									_n( 'Vahvistan, että haluan anonymisoida %d maksuttoman ilmoittautumisen.', 'Vahvistan, että haluan anonymisoida %d maksutonta ilmoittautumista.', $count, 'rytkoset-theme' ),
									$count
								)
							);
							?>
						</label>
					</p>
					<?php submit_button( __( 'Anonymisoi maksuttomat ilmoittautumiset', 'rytkoset-theme' ), 'delete', '', false ); ?>
				</form>
			<?php else : ?>
				<p><?php esc_html_e( 'Tällä tapahtumalla ei ole anonymisoimattomia maksuttomia ilmoittautumisia. Mahdolliset alla näkyvät maksuttomat rivit on jo anonymisoitu.', 'rytkoset-theme' ); ?></p>
			<?php endif; ?>
		</div>
	</div>
	<?php
}

/**
 * Returns the admin URL for adding a participant manually.
 *
 * When a single event is selected it is passed on so the new-registration
 * screen pre-selects it and can render its choice/quantity fields immediately.
 *
 * @param int $selected_event Selected event ID (0 for all events).
 * @return string
 */
function rytkoset_theme_get_event_participants_add_url( $selected_event ) {
	$selected_event = absint( $selected_event );
	$args           = array( 'post_type' => 'event_registration' );

	if ( $selected_event > 0 && 'rytkoset_event' === get_post_type( $selected_event ) ) {
		$args['rytkoset_event_id'] = $selected_event;
	}

	return add_query_arg( $args, admin_url( 'post-new.php' ) );
}

/**
 * Renders the "Lisää osallistuja" button for the participants admin page.
 *
 * @param int $selected_event Selected event ID (0 for all events).
 * @return void
 */
function rytkoset_theme_render_event_participants_add_button( $selected_event ) {
	$url = rytkoset_theme_get_event_participants_add_url( $selected_event );
	?>
	<a class="page-title-action" href="<?php echo esc_url( $url ); ?>">
		<?php esc_html_e( 'Lisää osallistuja', 'rytkoset-theme' ); ?>
	</a>
	<?php
}

/**
 * Renders the cancel / restore action for one free-registration participant row.
 *
 * @param int    $registration_id Registration post ID.
 * @param string $current_status  Current registration status.
 * @param int    $return_event    Event ID to return to.
 * @param string $return_status   Status filter to return to.
 * @return void
 */
function rytkoset_theme_render_event_registration_cancel_action( $registration_id, $current_status, $return_event, $return_status ) {
	$registration_id = absint( $registration_id );

	if ( $registration_id <= 0 ) {
		return;
	}

	$is_cancelled = 'cancelled' === $current_status;
	$target       = $is_cancelled ? 'confirmed' : 'cancelled';
	$label        = $is_cancelled
		? __( 'Palauta ilmoittautuminen', 'rytkoset-theme' )
		: __( 'Peru osallistuminen', 'rytkoset-theme' );
	$confirm      = $is_cancelled
		? __( 'Palautetaanko ilmoittautuminen vahvistetuksi?', 'rytkoset-theme' )
		: __( 'Perutaanko tämän osallistujan ilmoittautuminen? Tietuetta ei poisteta.', 'rytkoset-theme' );
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;" onsubmit="return window.confirm('<?php echo esc_js( $confirm ); ?>');">
		<input type="hidden" name="action" value="rytkoset_toggle_event_registration_status" />
		<input type="hidden" name="registration_id" value="<?php echo esc_attr( (string) $registration_id ); ?>" />
		<input type="hidden" name="target_status" value="<?php echo esc_attr( $target ); ?>" />
		<input type="hidden" name="return_event_id" value="<?php echo esc_attr( (string) absint( $return_event ) ); ?>" />
		<input type="hidden" name="return_status" value="<?php echo esc_attr( (string) $return_status ); ?>" />
		<?php wp_nonce_field( 'rytkoset_toggle_event_registration_status_' . $registration_id ); ?>
		<button type="submit" class="button-link<?php echo $is_cancelled ? '' : ' rytkoset-cancel-link'; ?>">
			<?php echo esc_html( $label ); ?>
		</button>
	</form>
	<?php
}

/**
 * Handles the cancel / restore action from the participants admin list.
 *
 * @return void
 */
function rytkoset_theme_handle_event_registration_cancel_toggle() {
	if ( ! current_user_can( 'edit_others_event_registrations' ) ) {
		wp_die( esc_html__( 'Sinulla ei ole oikeutta muuttaa ilmoittautumisen tilaa.', 'rytkoset-theme' ) );
	}

	$registration_id = isset( $_POST['registration_id'] ) ? absint( wp_unslash( $_POST['registration_id'] ) ) : 0;

	check_admin_referer( 'rytkoset_toggle_event_registration_status_' . $registration_id );

	$target_status = isset( $_POST['target_status'] ) ? sanitize_key( wp_unslash( $_POST['target_status'] ) ) : '';
	$return_event  = isset( $_POST['return_event_id'] ) ? absint( wp_unslash( $_POST['return_event_id'] ) ) : 0;
	$return_status = isset( $_POST['return_status'] ) ? sanitize_key( wp_unslash( $_POST['return_status'] ) ) : '';

	$redirect = add_query_arg(
		array(
			'post_type' => 'rytkoset_event',
			'page'      => 'rytkoset-event-participants',
			'event_id'  => $return_event,
			'status'    => $return_status,
		),
		admin_url( 'edit.php' )
	);

	if ( ! in_array( $target_status, array( 'cancelled', 'confirmed' ), true ) ) {
		wp_safe_redirect( add_query_arg( 'rytkoset_reg_toggle', 'error', $redirect ) );
		exit;
	}

	$done   = rytkoset_theme_set_event_registration_status( $registration_id, $target_status );
	$result = 'error';

	if ( $done ) {
		$result = 'cancelled' === $target_status ? 'cancelled' : 'restored';
	}

	wp_safe_redirect( add_query_arg( 'rytkoset_reg_toggle', $result, $redirect ) );
	exit;
}
add_action( 'admin_post_rytkoset_toggle_event_registration_status', 'rytkoset_theme_handle_event_registration_cancel_toggle' );

/**
 * Renders feedback after a cancel / restore action.
 *
 * @return void
 */
function rytkoset_theme_render_event_registration_toggle_notice() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect feedback set by the nonce-protected toggle action.
	$notice = isset( $_GET['rytkoset_reg_toggle'] ) ? sanitize_key( wp_unslash( $_GET['rytkoset_reg_toggle'] ) ) : '';

	if ( '' === $notice ) {
		return;
	}

	if ( 'cancelled' === $notice ) {
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Osallistuminen peruttiin. Osallistuja löytyy edelleen Peruttu-suodattimella ja tilan voi palauttaa.', 'rytkoset-theme' ) . '</p></div>';
		return;
	}

	if ( 'restored' === $notice ) {
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Ilmoittautuminen palautettiin vahvistetuksi.', 'rytkoset-theme' ) . '</p></div>';
		return;
	}

	echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Ilmoittautumisen tilan muuttaminen epäonnistui.', 'rytkoset-theme' ) . '</p></div>';
}

/**
 * Builds a filename for the participants CSV export.
 *
 * @param int    $event_id        Event ID or 0 for all events.
 * @param string $selected_status Status filter value.
 * @return string
 */
function rytkoset_theme_get_event_participants_csv_filename( $event_id, $selected_status ) {
	$event_id = absint( $event_id );
	$slug     = 'kaikki-tapahtumat';

	if ( $event_id > 0 ) {
		$post = get_post( $event_id );

		if ( $post instanceof WP_Post && '' !== $post->post_name ) {
			$slug = $post->post_name;
		} elseif ( $post instanceof WP_Post ) {
			$slug = sanitize_title( $post->post_title );
		}
	}

	$parts = array( 'osallistujat', $slug );

	if ( '' !== $selected_status ) {
		$parts[] = $selected_status;
	}

	return sanitize_file_name( implode( '-', $parts ) . '.csv' );
}

/**
 * Neutralizes a value before writing it to a CSV cell so spreadsheet software
 * (Excel, LibreOffice, Google Sheets) does not interpret participant-provided
 * input as a formula (CSV injection, CWE-1236).
 *
 * If the value starts with a formula trigger character (= + - @) or a leading
 * tab/carriage return, a single quote is prepended. Spreadsheet software treats
 * the leading apostrophe as a text marker and hides it, so e.g. a phone number
 * "+358401234567" still displays correctly while "=HYPERLINK(...)" is inert.
 *
 * @param string $value Cell value.
 * @return string Neutralized value.
 */
function rytkoset_theme_csv_neutralize_formula( $value ) {
	$value = (string) $value;

	if ( '' === $value ) {
		return $value;
	}

	if ( in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
		return "'" . $value;
	}

	return $value;
}

/**
 * Writes one participant CSV line (#718).
 *
 * The empty escape character keeps RFC 4180 quoting: with PHP's default
 * backslash escape a crafted name could split into extra cells and smuggle an
 * un-neutralized formula past rytkoset_theme_csv_neutralize_formula().
 *
 * @param resource           $handle Open file handle.
 * @param array<int, string> $line   Cells.
 * @return void
 */
function rytkoset_theme_write_event_participants_csv_line( $handle, $line ) {
	fputcsv( $handle, $line, ';', '"', '' );
}

/**
 * Sends the unified event participant list as a CSV download.
 *
 * @return void
 */
function rytkoset_theme_export_event_participants_csv() {
	if ( ! current_user_can( 'edit_others_event_registrations' ) ) {
		wp_die( esc_html__( 'Sinulla ei ole oikeutta viedä osallistujalistaa.', 'rytkoset-theme' ) );
	}

	check_admin_referer( 'rytkoset_export_event_participants_csv', 'rytkoset_event_participants_csv_nonce' );

	$event_id        = isset( $_POST['event_id'] ) ? absint( wp_unslash( $_POST['event_id'] ) ) : 0;
	$selected_status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';

	$status_options = rytkoset_theme_get_event_participants_admin_status_options();

	if ( ! isset( $status_options[ $selected_status ] ) ) {
		$selected_status = '';
	}

	if ( $event_id > 0 && 'rytkoset_event' !== get_post_type( $event_id ) ) {
		$event_id = 0;
	}

	$has_choice_column   = $event_id > 0 && rytkoset_theme_event_has_choice_field( $event_id );
	$has_quantity_column = $event_id > 0 && rytkoset_theme_event_collects_quantity( $event_id );
	$choice_label        = $has_choice_column ? rytkoset_theme_get_event_choice_field_label( $event_id ) : '';
	$quantity_label      = $has_quantity_column ? rytkoset_theme_get_event_quantity_field_label( $event_id ) : '';

	$rows = $event_id > 0
		? rytkoset_theme_get_event_participants( $event_id, $selected_status )
		: rytkoset_theme_get_all_events_participants( $selected_status );

	$filename = rytkoset_theme_get_event_participants_csv_filename( $event_id, $selected_status );

	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
	header( 'X-Content-Type-Options: nosniff' );

	$output = fopen( 'php://output', 'w' );

	if ( false === $output ) {
		wp_die( esc_html__( 'CSV-viennin alustaminen epäonnistui.', 'rytkoset-theme' ) );
	}

	// UTF-8 BOM jotta Excel tunnistaa koodauksen oikein.
	echo "\xEF\xBB\xBF";

	$header_columns = array(
		__( 'Tapahtuma', 'rytkoset-theme' ),
		__( 'Nimi', 'rytkoset-theme' ),
		__( 'Osallistujatyyppi', 'rytkoset-theme' ),
		__( 'Maksullisen tapahtuman lisävalinta', 'rytkoset-theme' ),
		__( 'Sähköposti', 'rytkoset-theme' ),
		__( 'Puhelin', 'rytkoset-theme' ),
		__( 'Ruokavalio / huomiot', 'rytkoset-theme' ),
		__( 'Lähde', 'rytkoset-theme' ),
		__( 'Status', 'rytkoset-theme' ),
		__( 'Ilmoittautunut', 'rytkoset-theme' ),
		__( 'Yhteyshenkilö', 'rytkoset-theme' ),
		__( 'Yhteyshenkilön sähköposti', 'rytkoset-theme' ),
		__( 'Tilausnumero', 'rytkoset-theme' ),
		__( 'Muiden osallistujien sähköpostiosoitteet', 'rytkoset-theme' ),
	);

	if ( $has_choice_column ) {
		$header_columns[] = $choice_label;
	}

	if ( $has_quantity_column ) {
		$header_columns[] = $quantity_label;
	}

	rytkoset_theme_write_event_participants_csv_line( $output, $header_columns );

	foreach ( $rows as $row ) {
		$details = trim( (string) ( $row['diet'] ?? '' ) );
		$notes   = trim( (string) ( $row['notes'] ?? '' ) );

		if ( '' !== $notes ) {
			$details = '' !== $details ? $details . "\n" . $notes : $notes;
		}

		$source_label = isset( $row['origin_label'] ) && '' !== (string) $row['origin_label']
			? (string) $row['origin_label']
			: ( isset( $row['source'] ) && 'paid' === $row['source']
				? __( 'Maksullinen', 'rytkoset-theme' )
				: __( 'Maksuton', 'rytkoset-theme' ) );

		// Neutralisoi kaikki solut kaavainjektiota vastaan (CWE-1236); osallistujan
		// syöttämät kentät (nimi, sähköposti, puhelin, huomiot, yhteyshenkilö) voivat
		// alkaa taulukkolaskennan kaavamerkillä.
		$cells = array_map(
			'rytkoset_theme_csv_neutralize_formula',
			array(
				(string) ( $row['event_title'] ?? '' ),
				(string) ( $row['name'] ?? '' ),
				(string) ( $row['participant_type'] ?? '' ),
				rytkoset_theme_format_paid_event_choice( $row['paid_choice_label'] ?? '', $row['paid_choice'] ?? null ),
				(string) ( $row['email'] ?? '' ),
				(string) ( $row['phone'] ?? '' ),
				$details,
				$source_label,
				(string) ( $row['status_label'] ?? '' ),
				(string) ( $row['created'] ?? '' ),
				(string) ( $row['contact_name'] ?? '' ),
				(string) ( $row['contact_email'] ?? '' ),
				isset( $row['order_number'] ) && null !== $row['order_number'] ? (string) $row['order_number'] : '',
				implode( "\n", $row['additional_emails'] ?? array() ),
			)
		);

		if ( $has_choice_column ) {
			$cells[] = rytkoset_theme_csv_neutralize_formula( (string) ( $row['choice'] ?? '' ) );
		}

		if ( $has_quantity_column ) {
			$cells[] = rytkoset_theme_csv_neutralize_formula( (string) max( 1, (int) ( $row['quantity'] ?? 1 ) ) );
		}

		rytkoset_theme_write_event_participants_csv_line( $output, $cells );
	}

	fclose( $output );
	exit;
}
add_action( 'admin_post_rytkoset_export_event_participants_csv', 'rytkoset_theme_export_event_participants_csv' );

/**
 * Renders the unified event participants admin page.
 */
function rytkoset_theme_render_event_participants_admin_page() {
	if ( ! current_user_can( 'edit_others_event_registrations' ) ) {
		wp_die( esc_html__( 'Sinulla ei ole oikeutta tarkastella tätä sivua.', 'rytkoset-theme' ) );
	}

	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only admin list filters.
	$selected_event  = isset( $_GET['event_id'] ) ? absint( wp_unslash( $_GET['event_id'] ) ) : 0;
	$selected_status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	$status_options = rytkoset_theme_get_event_participants_admin_status_options();

	if ( ! isset( $status_options[ $selected_status ] ) ) {
		$selected_status = '';
	}

	$events = rytkoset_theme_get_event_participants_admin_events();

	if ( $selected_event > 0 && 'rytkoset_event' !== get_post_type( $selected_event ) ) {
		$selected_event = 0;
	}

	$rows = $selected_event > 0
		? rytkoset_theme_get_event_participants( $selected_event, $selected_status )
		: rytkoset_theme_get_all_events_participants( $selected_status );

	$overview = rytkoset_theme_get_event_participants_overview( $rows );

	$has_choice_column   = $selected_event > 0 && rytkoset_theme_event_has_choice_field( $selected_event );
	$has_quantity_column = $selected_event > 0 && rytkoset_theme_event_collects_quantity( $selected_event );
	$choice_label        = $has_choice_column ? rytkoset_theme_get_event_choice_field_label( $selected_event ) : '';
	$quantity_label      = $has_quantity_column ? rytkoset_theme_get_event_quantity_field_label( $selected_event ) : '';
	$choice_summary      = $has_choice_column
		? rytkoset_theme_get_event_participant_choice_summary( $rows, $has_quantity_column )
		: array(
			'total'     => 0,
			'breakdown' => array(),
		);
	$show_event_column   = 0 === $selected_event;
	$messaging_url       = add_query_arg(
		array(
			'post_type' => 'rytkoset_event',
			'page'      => 'rytkoset-event-messaging',
			'event_id'  => $selected_event,
			'status'    => $selected_status,
		),
		admin_url( 'edit.php' )
	);

	?>
	<div class="wrap">
		<h1 class="wp-heading-inline"><?php esc_html_e( 'Tapahtumien osallistujat', 'rytkoset-theme' ); ?></h1>
		<?php rytkoset_theme_render_event_participants_add_button( $selected_event ); ?>
		<hr class="wp-header-end" />
		<p class="description"><?php esc_html_e( 'Maksuttomat ja maksulliset ilmoittautumiset samassa listassa. Sivuston ulkopuolella (esimerkiksi puhelimitse) ilmoittautuneen voi lisätä "Lisää osallistuja" -painikkeella. Peruminen ei poista tietuetta.', 'rytkoset-theme' ); ?></p>
		<?php rytkoset_theme_render_event_participants_anonymization_notice(); ?>
		<?php rytkoset_theme_render_event_registration_toggle_notice(); ?>

		<div class="tablenav top">
			<?php // Not .actions: core hides .tablenav.top .actions below 782 px, which would remove the filters. ?>
			<div class="alignleft ra-toolbar">
				<form method="get" class="ra-actions">
					<input type="hidden" name="post_type" value="rytkoset_event" />
					<input type="hidden" name="page" value="rytkoset-event-participants" />

					<label for="rytkoset-event-participants-event">
						<?php esc_html_e( 'Tapahtuma:', 'rytkoset-theme' ); ?>
					</label>
					<select name="event_id" id="rytkoset-event-participants-event">
						<option value="0"><?php esc_html_e( 'Kaikki tapahtumat', 'rytkoset-theme' ); ?></option>
						<?php foreach ( $events as $event ) : ?>
							<?php
							$event_date   = rytkoset_theme_get_event_date_display( $event->ID );
							$option_label = $event->post_title;

							if ( '' !== $event_date ) {
								$option_label .= ' (' . $event_date . ')';
							}
							?>
							<option value="<?php echo esc_attr( $event->ID ); ?>" <?php selected( $selected_event, $event->ID ); ?>>
								<?php echo esc_html( $option_label ); ?>
							</option>
						<?php endforeach; ?>
					</select>

					<label for="rytkoset-event-participants-status">
						<?php esc_html_e( 'Status:', 'rytkoset-theme' ); ?>
					</label>
					<select name="status" id="rytkoset-event-participants-status">
						<?php foreach ( $status_options as $value => $label ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $selected_status, $value ); ?>>
								<?php echo esc_html( $label ); ?>
							</option>
						<?php endforeach; ?>
					</select>

					<?php submit_button( __( 'Suodata', 'rytkoset-theme' ), 'secondary', '', false ); ?>
				</form>
			</div>
			<br class="clear" />
		</div>

		<div class="postbox" id="rytkoset-event-participants-summary">
			<div class="postbox-header"><h2 class="hndle"><?php esc_html_e( 'Yhteenveto', 'rytkoset-theme' ); ?></h2></div>
			<div class="inside">
				<ul class="ra-summary">
					<li class="ra-summary__item">
						<span class="ra-summary__value"><?php echo esc_html( (string) $overview['total'] ); ?></span>
						<span class="ra-summary__label">
							<?php
							echo esc_html(
								sprintf(
									/* translators: 1: paid count, 2: free count */
									_n( 'osallistuja (maksulliset %1$d, maksuttomat %2$d)', 'osallistujaa (maksulliset %1$d, maksuttomat %2$d)', $overview['total'], 'rytkoset-theme' ),
									$overview['paid'],
									$overview['free']
								)
							);
							?>
						</span>
					</li>
					<?php foreach ( $overview['statuses'] as $status_label => $status_data ) : ?>
						<li class="ra-summary__item">
							<span class="ra-summary__value"><?php echo esc_html( (string) $status_data['count'] ); ?></span>
							<span class="ra-summary__label"><?php echo esc_html( $status_label ); ?></span>
						</li>
					<?php endforeach; ?>
					<?php if ( $overview['diet'] > 0 ) : ?>
						<li class="ra-summary__item">
							<span class="ra-summary__value"><?php echo esc_html( (string) $overview['diet'] ); ?></span>
							<span class="ra-summary__label"><?php echo esc_html( _n( 'ruokavaliotieto', 'ruokavaliotietoa', $overview['diet'], 'rytkoset-theme' ) ); ?></span>
						</li>
					<?php endif; ?>
				</ul>

				<?php if ( $has_choice_column ) : ?>
					<h3>
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: choice field label */
								__( '%s – yhteenveto', 'rytkoset-theme' ),
								$choice_label
							)
						);
						?>
					</h3>
					<ul class="ra-summary">
						<li class="ra-summary__item">
							<span class="ra-summary__value"><?php echo esc_html( (string) $choice_summary['total'] ); ?></span>
							<span class="ra-summary__label">
								<?php
								echo $has_quantity_column
									/* translators: %s: quantity field label */
									? esc_html( sprintf( __( '%s yhteensä', 'rytkoset-theme' ), $quantity_label ) )
									: esc_html( _n( 'ilmoittautuminen yhteensä', 'ilmoittautumista yhteensä', $choice_summary['total'], 'rytkoset-theme' ) );
								?>
							</span>
						</li>
						<?php foreach ( $choice_summary['breakdown'] as $choice_name => $choice_units ) : ?>
							<li class="ra-summary__item">
								<span class="ra-summary__value"><?php echo esc_html( (string) $choice_units ); ?></span>
								<span class="ra-summary__label"><?php echo esc_html( (string) $choice_name ); ?></span>
							</li>
						<?php endforeach; ?>
					</ul>
					<p class="description"><?php esc_html_e( 'Peruutetut eivät ole mukana valintojen yhteenvedossa.', 'rytkoset-theme' ); ?></p>
				<?php endif; ?>

				<div class="ra-actions ra-actions--spaced">
					<?php if ( $overview['total'] > 0 ) : ?>
						<a class="button button-primary" href="<?php echo esc_url( $messaging_url ); ?>"><?php esc_html_e( 'Lähetä viesti näille osallistujille', 'rytkoset-theme' ); ?></a>
					<?php endif; ?>
					<?php rytkoset_theme_render_event_participants_export_form( $selected_event, $selected_status ); ?>
				</div>
			</div>
		</div>

		<?php rytkoset_theme_render_event_participants_anonymization_form( $selected_event ); ?>

		<?php // Explicit roles keep table semantics when the cells are restyled as cards on narrow screens. ?>
		<table class="widefat striped ra-responsive-table" role="table">
			<thead role="rowgroup">
				<tr role="row">
					<th role="columnheader" scope="col" class="column-primary"><?php esc_html_e( 'Nimi', 'rytkoset-theme' ); ?></th>
					<?php if ( $show_event_column ) : ?>
						<th role="columnheader" scope="col"><?php esc_html_e( 'Tapahtuma', 'rytkoset-theme' ); ?></th>
					<?php endif; ?>
					<?php if ( $has_choice_column ) : ?>
						<th role="columnheader" scope="col"><?php echo esc_html( $choice_label ); ?></th>
					<?php endif; ?>
					<?php if ( $has_quantity_column ) : ?>
						<th role="columnheader" scope="col"><?php echo esc_html( $quantity_label ); ?></th>
					<?php endif; ?>
					<th role="columnheader" scope="col"><?php esc_html_e( 'Tyyppi', 'rytkoset-theme' ); ?></th>
					<th role="columnheader" scope="col"><?php esc_html_e( 'Lisävalinta', 'rytkoset-theme' ); ?></th>
					<th role="columnheader" scope="col"><?php esc_html_e( 'Ruokavalio / huomiot', 'rytkoset-theme' ); ?></th>
					<th role="columnheader" scope="col"><?php esc_html_e( 'Tila', 'rytkoset-theme' ); ?></th>
					<th role="columnheader" scope="col"><?php esc_html_e( 'Ilmoittautunut', 'rytkoset-theme' ); ?></th>
				</tr>
			</thead>
			<tbody role="rowgroup">
				<?php if ( empty( $rows ) ) : ?>
					<?php $empty_colspan = 6 + ( $show_event_column ? 1 : 0 ) + ( $has_choice_column ? 1 : 0 ) + ( $has_quantity_column ? 1 : 0 ); ?>
					<tr role="row">
						<td role="cell" colspan="<?php echo esc_attr( (string) $empty_colspan ); ?>"><?php esc_html_e( 'Ei osallistujia valitulla suodatuksella.', 'rytkoset-theme' ); ?></td>
					</tr>
				<?php else : ?>
					<?php foreach ( $rows as $row ) : ?>
						<?php
						$row_email   = (string) ( $row['email'] ?? '' );
						$row_contact = (string) ( $row['contact_email'] ?? '' );
						$details     = trim( (string) ( $row['diet'] ?? '' ) );

						if ( '' !== (string) ( $row['notes'] ?? '' ) ) {
							$details = trim( $details . "\n" . (string) $row['notes'] );
						}

						$paid_choice       = rytkoset_theme_format_paid_event_choice( $row['paid_choice_label'] ?? '', $row['paid_choice'] ?? null );
						$origin_label      = isset( $row['origin_label'] ) && '' !== (string) $row['origin_label']
							? (string) $row['origin_label']
							: ( 'paid' === $row['source'] ? __( 'Maksullinen', 'rytkoset-theme' ) : __( 'Maksuton', 'rytkoset-theme' ) );
						$registration_id   = isset( $row['registration_id'] ) ? (int) $row['registration_id'] : 0;
						$has_cancel_action = 'paid' !== $row['source'] && $registration_id > 0;
						$event_link        = '';

						if ( $show_event_column && ! empty( $row['event_id'] ) ) {
							$event_link = add_query_arg(
								array(
									'post_type' => 'rytkoset_event',
									'page'      => 'rytkoset-event-participants',
									'event_id'  => (int) $row['event_id'],
									'status'    => $selected_status,
								),
								admin_url( 'edit.php' )
							);
						}
						?>
						<tr role="row">
							<td role="cell" class="column-primary" data-colname="<?php esc_attr_e( 'Nimi', 'rytkoset-theme' ); ?>">
								<strong><?php echo esc_html( (string) $row['name'] ); ?></strong>
								<?php if ( '' !== $row_email ) : ?>
									<span class="ra-sub"><a href="mailto:<?php echo esc_attr( $row_email ); ?>"><?php echo esc_html( $row_email ); ?></a></span>
								<?php elseif ( '' !== $row_contact ) : ?>
									<span class="ra-sub"><a href="mailto:<?php echo esc_attr( $row_contact ); ?>"><?php echo esc_html( $row_contact ); ?></a> (<?php esc_html_e( 'tilaaja', 'rytkoset-theme' ); ?>)</span>
								<?php endif; ?>
								<?php if ( '' !== (string) $row['edit_url'] || $has_cancel_action ) : ?>
									<div class="row-actions">
										<?php if ( '' !== (string) $row['edit_url'] ) : ?>
											<span class="edit"><a href="<?php echo esc_url( (string) $row['edit_url'] ); ?>">
												<?php
												echo 'paid' === $row['source']
													/* translators: %s: order number */
													? esc_html( sprintf( __( 'Avaa tilaus #%s', 'rytkoset-theme' ), (string) $row['order_number'] ) )
													: esc_html__( 'Muokkaa', 'rytkoset-theme' );
												?>
											</a><?php echo $has_cancel_action ? ' | ' : ''; ?></span>
										<?php endif; ?>
										<?php if ( $has_cancel_action ) : ?>
											<span class="trash">
												<?php
												rytkoset_theme_render_event_registration_cancel_action(
													$registration_id,
													(string) $row['status'],
													$selected_event,
													$selected_status
												);
												?>
											</span>
										<?php endif; ?>
									</div>
								<?php endif; ?>
							</td>
							<?php if ( $show_event_column ) : ?>
								<td role="cell" data-colname="<?php esc_attr_e( 'Tapahtuma', 'rytkoset-theme' ); ?>">
									<?php if ( '' !== $event_link ) : ?>
										<a href="<?php echo esc_url( $event_link ); ?>"><?php echo esc_html( (string) $row['event_title'] ); ?></a>
									<?php endif; ?>
								</td>
							<?php endif; ?>
							<?php if ( $has_choice_column ) : ?>
								<td role="cell" data-colname="<?php echo esc_attr( $choice_label ); ?>"><?php echo esc_html( (string) ( $row['choice'] ?? '' ) ); ?></td>
							<?php endif; ?>
							<?php if ( $has_quantity_column ) : ?>
								<td role="cell" data-colname="<?php echo esc_attr( $quantity_label ); ?>"><?php echo esc_html( (string) max( 1, (int) ( $row['quantity'] ?? 1 ) ) ); ?></td>
							<?php endif; ?>
							<td role="cell" data-colname="<?php esc_attr_e( 'Tyyppi', 'rytkoset-theme' ); ?>"><?php echo esc_html( (string) $row['participant_type'] ); ?></td>
							<td role="cell" data-colname="<?php esc_attr_e( 'Lisävalinta', 'rytkoset-theme' ); ?>"><?php echo esc_html( $paid_choice ); ?></td>
							<td role="cell" data-colname="<?php esc_attr_e( 'Ruokavalio / huomiot', 'rytkoset-theme' ); ?>"><?php echo esc_html( $details ); ?></td>
							<td role="cell" data-colname="<?php esc_attr_e( 'Tila', 'rytkoset-theme' ); ?>"><span class="ra-cell"><span class="ra-badge ra-badge--<?php echo esc_attr( rytkoset_theme_get_event_participant_status_variant( $row ) ); ?>"><?php echo esc_html( (string) $row['status_label'] ); ?></span><span class="ra-sub"><?php echo esc_html( $origin_label ); ?></span></span></td>
							<td role="cell" data-colname="<?php esc_attr_e( 'Ilmoittautunut', 'rytkoset-theme' ); ?>"><?php echo esc_html( (string) $row['created'] ); ?></td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
	</div>
	<?php
}
