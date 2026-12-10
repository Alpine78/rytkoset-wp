<?php
/**
 * Tests for the event participants admin page and its registration sources.
 *
 * @package Rytkoset\Tests
 */

declare( strict_types=1 );

final class EventParticipantsAdminTest extends Rytkoset_Theme_Test_Case {

	public function test_paid_participant_queries_are_scoped_to_each_linked_product(): void {
		$product_key = rytkoset_theme_get_event_product_meta_key();
		$product_a   = new WC_Product( array(), 7401 );
		$product_b   = new WC_Product( array(), 7402 );
		$other       = new WC_Product( array(), 7403 );

		rytkoset_test_register_post( 741, 'rytkoset_event', 'Ensimmäinen tapahtuma' );
		rytkoset_test_register_post( 742, 'rytkoset_event', 'Toinen tapahtuma' );
		rytkoset_test_register_post( 743, 'rytkoset_event', 'Tilaukseton tapahtuma' );
		update_post_meta( 741, $product_key, 7401 );
		update_post_meta( 742, $product_key, 7402 );
		update_post_meta( 743, $product_key, 7404 );

		foreach ( array( 7451 => $product_a, 7452 => $product_b, 7453 => $other, 7454 => $product_a ) as $id => $product ) {
			$order         = new WC_Order();
			$order->id     = $id;
			$order->status = 7454 === $id ? 'checkout-draft' : 'completed';
			$order->items  = array( new Rytkoset_Test_Order_Item( $product, 'Osallistumismaksu', 7451 === $id ? 2 : 1 ) );
			$GLOBALS['rytkoset_test_orders'][ $id ] = $order;
		}

		$wpdb = new class() extends Rytkoset_Test_WPDB {
			public array $lookups = array();

			public function get_col( string $query = '' ): array {
				parent::get_col( $query );
				$product_id = $this->last_prepare_args[0];
				$this->lookups[] = $product_id;

				return match ( $product_id ) {
					7401 => array( '7451', '7454' ),
					7402 => array( '7452' ),
					default => array(),
				};
			}
		};

		$order_queries = array();
		$record_query  = static function ( $args ) use ( &$order_queries ) {
			$order_queries[] = $args['post__in'] ?? null;

			return $args;
		};

		$original_wpdb   = $GLOBALS['wpdb'];
		$GLOBALS['wpdb'] = $wpdb;
		add_filter( 'woocommerce_order_query_args', $record_query );

		try {
			$single_event = rytkoset_theme_get_event_participants( 741, 'paid' );
			$all_events   = rytkoset_theme_get_all_events_participants( 'paid' );
		} finally {
			remove_filter( 'woocommerce_order_query_args', $record_query );
			$GLOBALS['wpdb'] = $original_wpdb;
		}

		$this->assertSame( array( 7451, 7451 ), array_column( $single_event, 'order_id' ) );
		$this->assertSame( array( 7451, 7451, 7452 ), array_column( $all_events, 'order_id' ) );
		$this->assertSame( array( array( 7451, 7454 ), array( 7452 ) ), $order_queries );
		$this->assertStringContainsString( "reference.meta_key IN ( '_product_id', '_variation_id' )", $wpdb->last_query );
		$this->assertStringContainsString( "post_type = 'product_variation' AND post_parent = ", $wpdb->last_query );
		$this->assertEqualsCanonicalizing( array( 7401, 7402, 7404 ), $wpdb->lookups );
	}

	public function test_free_participants_include_choice_and_quantity(): void {
		rytkoset_test_register_post( 10, 'rytkoset_event', 'Bussikyyti' );
		rytkoset_test_register_post( 101, 'event_registration', 'Maija Meikäläinen - Bussikyyti' );

		$meta_keys = rytkoset_theme_get_event_registration_meta_keys();

		update_post_meta( 101, $meta_keys['event_id'], 10 );
		update_post_meta( 101, $meta_keys['name'], 'Maija Meikäläinen' );
		update_post_meta( 101, $meta_keys['email'], 'maija@example.test' );
		update_post_meta( 101, $meta_keys['choice'], 'Kuopio' );
		update_post_meta( 101, $meta_keys['quantity'], 3 );
		update_post_meta( 101, $meta_keys['status'], 'confirmed' );

		$rows = rytkoset_theme_get_event_free_participants( 10 );

		$this->assertCount( 1, $rows );
		$this->assertSame( 'Maija Meikäläinen', $rows[0]['name'] );
		$this->assertSame( 'Kuopio', $rows[0]['choice'] );
		$this->assertSame( 3, $rows[0]['quantity'] );
		$this->assertSame( 'confirmed', $rows[0]['status'] );
		$this->assertSame( 'Bussikyyti', $rows[0]['event_title'] );
		$this->assertSame( 'free', $rows[0]['source'] );
	}

	public function test_choice_summary_counts_quantities_and_skips_cancelled_rows(): void {
		$summary = rytkoset_theme_get_event_participant_choice_summary(
			array(
				array(
					'choice'   => 'Kuopio',
					'quantity' => 2,
					'status'   => 'pending',
				),
				array(
					'choice'   => 'Kuopio',
					'quantity' => 3,
					'status'   => 'confirmed',
				),
				array(
					'choice'   => 'Varkaus',
					'quantity' => 1,
					'status'   => 'cancelled',
				),
				array(
					'choice'   => '',
					'quantity' => 4,
					'status'   => 'pending',
				),
			),
			true
		);

		$this->assertSame( 9, $summary['total'] );
		$this->assertSame(
			array(
				'Kuopio'      => 5,
				'Ei valintaa' => 4,
			),
			$summary['breakdown']
		);
	}

	public function test_choice_summary_counts_registrations_without_quantity_column(): void {
		$summary = rytkoset_theme_get_event_participant_choice_summary(
			array(
				array(
					'choice'   => 'Kuopio',
					'quantity' => 4,
					'status'   => 'pending',
				),
				array(
					'choice'   => 'Varkaus',
					'quantity' => 2,
					'status'   => 'confirmed',
				),
			),
			false
		);

		$this->assertSame( 2, $summary['total'] );
		$this->assertSame(
			array(
				'Kuopio'  => 1,
				'Varkaus' => 1,
			),
			$summary['breakdown']
		);
	}

	public function test_free_participant_row_exposes_origin(): void {
		rytkoset_test_register_post( 10, 'rytkoset_event', 'Sukujuhla' );
		rytkoset_test_register_post( 110, 'event_registration', 'Verkko Ilmoittautuja - Sukujuhla' );
		rytkoset_test_register_post( 111, 'event_registration', 'Kasin Lisatty - Sukujuhla' );

		$meta_keys = rytkoset_theme_get_event_registration_meta_keys();

		update_post_meta( 110, $meta_keys['event_id'], 10 );
		update_post_meta( 110, $meta_keys['name'], 'Verkko Ilmoittautuja' );
		update_post_meta( 110, $meta_keys['status'], 'confirmed' );
		update_post_meta( 110, $meta_keys['source'], 'web_form' );

		update_post_meta( 111, $meta_keys['event_id'], 10 );
		update_post_meta( 111, $meta_keys['name'], 'Kasin Lisatty' );
		update_post_meta( 111, $meta_keys['status'], 'confirmed' );
		update_post_meta( 111, $meta_keys['source'], 'manual' );

		$rows = rytkoset_theme_get_event_free_participants( 10 );
		$by_name = array();

		foreach ( $rows as $row ) {
			$by_name[ $row['name'] ] = $row;
		}

		$this->assertSame( 'free', $by_name['Verkko Ilmoittautuja']['source'] );
		$this->assertSame( 'web_form', $by_name['Verkko Ilmoittautuja']['origin'] );
		$this->assertSame( 'Verkkolomake', $by_name['Verkko Ilmoittautuja']['origin_label'] );
		$this->assertSame( 110, $by_name['Verkko Ilmoittautuja']['registration_id'] );

		$this->assertSame( 'free', $by_name['Kasin Lisatty']['source'] );
		$this->assertSame( 'manual', $by_name['Kasin Lisatty']['origin'] );
		$this->assertSame( 'Käsin lisätty', $by_name['Kasin Lisatty']['origin_label'] );
	}

	public function test_legacy_free_row_without_source_meta_reads_as_web_form(): void {
		rytkoset_test_register_post( 10, 'rytkoset_event', 'Sukujuhla' );
		rytkoset_test_register_post( 112, 'event_registration', 'Vanha Rivi - Sukujuhla' );

		$meta_keys = rytkoset_theme_get_event_registration_meta_keys();
		update_post_meta( 112, $meta_keys['event_id'], 10 );
		update_post_meta( 112, $meta_keys['name'], 'Vanha Rivi' );
		update_post_meta( 112, $meta_keys['status'], 'confirmed' );

		$rows = rytkoset_theme_get_event_free_participants( 10 );

		$this->assertSame( 'web_form', $rows[0]['origin'] );
		$this->assertSame( 'Verkkolomake', $rows[0]['origin_label'] );
	}

	public function test_inactive_order_statuses_default_set(): void {
		$this->assertSame(
			array( 'cancelled', 'refunded', 'failed' ),
			rytkoset_theme_get_event_feedback_inactive_order_statuses()
		);
	}

	public function test_active_participant_filter_drops_cancelled_and_dead_orders(): void {
		$rows = array(
			array( 'name' => 'Aktiivinen maksuton', 'source' => 'free', 'status' => 'confirmed' ),
			array( 'name' => 'Peruttu maksuton', 'source' => 'free', 'status' => 'cancelled' ),
			array( 'name' => 'Odottava maksuton', 'source' => 'free', 'status' => 'pending' ),
			array( 'name' => 'Maksettu tilaus', 'source' => 'paid', 'status' => 'paid', 'order_status' => 'completed' ),
			array( 'name' => 'Peruttu tilaus', 'source' => 'paid', 'status' => 'paid', 'order_status' => 'cancelled' ),
			array( 'name' => 'Hyvitetty tilaus', 'source' => 'paid', 'status' => 'paid', 'order_status' => 'refunded' ),
			array( 'name' => 'Epäonnistunut tilaus', 'source' => 'paid', 'status' => 'paid', 'order_status' => 'failed' ),
		);

		$kept = array_map(
			static fn( $row ) => $row['name'],
			rytkoset_theme_filter_active_event_participants( $rows )
		);

		$this->assertSame(
			array( 'Aktiivinen maksuton', 'Odottava maksuton', 'Maksettu tilaus' ),
			$kept
		);
	}

	public function test_active_participant_filter_keeps_cancelled_free_when_filter_targets_cancelled(): void {
		$rows = array(
			array( 'name' => 'Peruttu maksuton', 'source' => 'free', 'status' => 'cancelled' ),
			array( 'name' => 'Peruttu tilaus', 'source' => 'paid', 'status' => 'paid', 'order_status' => 'cancelled' ),
		);

		$kept = array_map(
			static fn( $row ) => $row['name'],
			rytkoset_theme_filter_active_event_participants( $rows, 'cancelled' )
		);

		// The cancelled free row is kept on purpose; a dead order still drops.
		$this->assertSame( array( 'Peruttu maksuton' ), $kept );
	}

	public function test_additional_emails_expand_messages_and_feedback_without_extra_participant_rows(): void {
		rytkoset_test_register_post( 10, 'rytkoset_event', 'Sukujuhla' );
		$keys = rytkoset_theme_get_event_registration_meta_keys();
		foreach ( array( 101 => 'maija@example.test', 102 => 'friend@example.test', 103 => 'cancelled@example.test' ) as $id => $email ) {
			rytkoset_test_register_post( $id, 'event_registration', 'Ilmoittautuminen' );
			update_post_meta( $id, $keys['event_id'], 10 );
			update_post_meta( $id, $keys['name'], 102 === $id ? 'Ystävä' : 'Maija' );
			update_post_meta( $id, $keys['email'], $email );
			update_post_meta( $id, $keys['status'], 103 === $id ? 'cancelled' : 'confirmed' );
		}
		update_post_meta( 101, $keys['quantity'], 3 );
		update_post_meta( 101, $keys['additional_emails'], array( 'friend@example.test', 'extra@example.test' ) );
		update_post_meta( 102, $keys['additional_emails'], array( 'extra@example.test' ) );
		update_post_meta( 103, $keys['additional_emails'], array( 'excluded@example.test' ) );
		$rows = rytkoset_theme_get_event_free_participants( 10 );
		$this->assertCount( 3, $rows );
		$summary = rytkoset_theme_get_event_participant_choice_summary( $rows, true );
		$this->assertSame( 4, $summary['total'] );
		$result = rytkoset_theme_get_event_messaging_recipients( 10 );
		$this->assertCount( 3, $result['recipients'] );
		$this->assertSame( 'Ystävä', $result['recipients']['friend@example.test']['name'] );
		$this->assertSame( '', $result['recipients']['extra@example.test']['name'] );
		$this->assertSame( $result['recipients'], rytkoset_theme_get_event_feedback_recipients( 10 )['recipients'] );
		$this->assertArrayNotHasKey( 'excluded@example.test', $result['recipients'] );
		$this->assertSame( 'Hei osallistuja!', rytkoset_theme_personalize_event_message( 'Hei {nimi}!', '', 'Sukujuhla' ) );

		rytkoset_theme_enqueue_event_messaging_job( array( 'event_id' => 10, 'recipients' => $result['recipients'], 'subject' => 'Info', 'body' => 'Hei {nimi}!', 'reply_to' => 'organizer@example.test' ) );
		rytkoset_theme_process_event_messaging_queue();
		$this->assertCount( 3, $GLOBALS['rytkoset_test_mails'] );
		foreach ( $GLOBALS['rytkoset_test_mails'] as $mail ) {
			if ( 'extra@example.test' === $mail['to'] ) {
				$this->assertStringContainsString( 'Hei osallistuja!', $mail['message'] );
				$this->assertStringContainsString( 'ilmoittautunut henkilö antoi sähköpostiosoitteesi', $mail['message'] );
			} else {
				$this->assertStringNotContainsString( 'ilmoittautunut henkilö antoi sähköpostiosoitteesi', $mail['message'] );
			}
		}
		update_post_meta( 101, $keys['status'], 'cancelled' );
		update_post_meta( 102, $keys['status'], 'cancelled' );
		$this->assertEmpty( rytkoset_theme_get_event_feedback_recipients( 10 )['recipients'] );
	}

	public function test_status_variant_maps_free_and_paid_states(): void {
		$this->assertSame( 'success', rytkoset_theme_get_event_participant_status_variant( array( 'source' => 'free', 'status' => 'confirmed' ) ) );
		$this->assertSame( 'warning', rytkoset_theme_get_event_participant_status_variant( array( 'source' => 'free', 'status' => 'pending' ) ) );
		$this->assertSame( 'neutral', rytkoset_theme_get_event_participant_status_variant( array( 'source' => 'free', 'status' => 'cancelled' ) ) );
		$this->assertSame( 'success', rytkoset_theme_get_event_participant_status_variant( array( 'source' => 'paid', 'order_status' => 'wc-processing' ) ) );
		$this->assertSame( 'success', rytkoset_theme_get_event_participant_status_variant( array( 'source' => 'paid', 'order_status' => 'completed' ) ) );
		$this->assertSame( 'warning', rytkoset_theme_get_event_participant_status_variant( array( 'source' => 'paid', 'order_status' => 'on-hold' ) ) );
		$this->assertSame( 'error', rytkoset_theme_get_event_participant_status_variant( array( 'source' => 'paid', 'order_status' => 'failed' ) ) );
		$this->assertSame( 'neutral', rytkoset_theme_get_event_participant_status_variant( array( 'source' => 'paid', 'order_status' => 'refunded' ) ) );
	}

	public function test_overview_counts_sources_statuses_and_diets(): void {
		$rows = array(
			array( 'source' => 'paid', 'order_status' => 'processing', 'status_label' => 'Käsittelyssä', 'diet' => 'Laktoositon' ),
			array( 'source' => 'paid', 'order_status' => 'processing', 'status_label' => 'Käsittelyssä', 'diet' => '' ),
			array( 'source' => 'free', 'status' => 'pending', 'status_label' => 'Odottaa', 'diet' => ' ' ),
			'not-a-row',
		);

		$overview = rytkoset_theme_get_event_participants_overview( $rows );

		$this->assertSame( 3, $overview['total'] );
		$this->assertSame( 2, $overview['paid'] );
		$this->assertSame( 1, $overview['free'] );
		$this->assertSame( 1, $overview['diet'] );
		$this->assertSame(
			array(
				'Käsittelyssä' => array(
					'count'   => 2,
					'variant' => 'success',
				),
				'Odottaa'      => array(
					'count'   => 1,
					'variant' => 'warning',
				),
			),
			$overview['statuses']
		);
	}

	public function test_csv_line_keeps_crafted_cell_in_one_column(): void {
		$crafted = 'Matti \\";=1+1;\\"';
		$line    = array( 'Kesäjuhla', rytkoset_theme_csv_neutralize_formula( $crafted ), rytkoset_theme_csv_neutralize_formula( '=HYPERLINK("x")' ) );

		$handle = fopen( 'php://memory', 'w+' );
		rytkoset_theme_write_event_participants_csv_line( $handle, $line );
		rewind( $handle );
		$written = (string) stream_get_contents( $handle );
		fclose( $handle );

		$cells = str_getcsv( rtrim( $written, "\n" ), ';', '"', '' );
		$this->assertCount( 3, $cells );
		$this->assertSame( $crafted, $cells[1] );
		$this->assertSame( "'=HYPERLINK(\"x\")", $cells[2] );

		// PHP's default backslash escape splits the same cell, which is the bug.
		$legacy = fopen( 'php://memory', 'w+' );
		fputcsv( $legacy, $line, ';', '"', '\\' );
		rewind( $legacy );
		$legacy_cells = str_getcsv( rtrim( (string) stream_get_contents( $legacy ), "\n" ), ';', '"', '' );
		fclose( $legacy );
		$this->assertNotCount( 3, $legacy_cells );
	}
}
