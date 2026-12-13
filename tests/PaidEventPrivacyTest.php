<?php
/** Tests that a paid participant's privacy request remains scoped to their row. */

declare( strict_types=1 );

final class PaidEventPrivacyTest extends Rytkoset_Theme_Test_Case {
	public function test_participant_export_and_erasure_leave_buyer_and_other_participant_intact(): void {
		$product = new WC_Product( array( '_rytkoset_registration_mode' => 'event_participants' ), 901 );
		$order = new WC_Order();
		$order->id = 42;
		$order->billing_email = 'ostaja@example.test';
		$order->billing_first_name = 'Ostaja';
		$order->items[] = new Rytkoset_Test_Order_Item( $product, 'Tapahtuma', 2 );
		$order->meta = array(
			'_wc_other/rytkoset/participant_1_name' => 'Ensimmäinen',
			'_wc_other/rytkoset/participant_1_email' => 'oma@example.test',
			'_wc_other/rytkoset/participant_1_diet' => 'Gluteeniton',
			'_wc_other/rytkoset/participant_2_name' => 'Toinen',
			'_wc_other/rytkoset/participant_2_email' => 'muu@example.test',
		);
		$GLOBALS['rytkoset_test_orders'][42] = $order;

		$export = rytkoset_theme_export_paid_event_participant_data( 'oma@example.test' );
		$this->assertCount( 1, $export['data'] );
		$this->assertSame( 'paid-event-participant-42-1', $export['data'][0]['item_id'] );
		$this->assertStringNotContainsString( 'Toinen', serialize( $export ) );
		$this->assertStringNotContainsString( 'ostaja@example.test', serialize( $export ) );

		$erasure = rytkoset_theme_erase_paid_event_participant_data( 'oma@example.test' );
		$this->assertTrue( $erasure['items_removed'] );
		$this->assertSame( 'Anonymisoitu osallistuja', $order->get_meta( '_wc_other/rytkoset/participant_1_name' ) );
		$this->assertSame( '', $order->get_meta( '_wc_other/rytkoset/participant_1_email' ) );
		$this->assertSame( '', $order->get_meta( '_wc_other/rytkoset/participant_1_diet' ) );
		$this->assertSame( 'muu@example.test', $order->get_meta( '_wc_other/rytkoset/participant_2_email' ) );
		$this->assertSame( 'Toinen', $order->get_meta( '_wc_other/rytkoset/participant_2_name' ) );
		$this->assertSame( 'ostaja@example.test', $order->get_billing_email() );
	}

	/** Builds a paid order whose second participant gave the address. */
	private function participant_order( int $id, string $email ): WC_Order {
		$order       = new WC_Order();
		$order->id   = $id;
		$order->meta = array(
			'_wc_other/rytkoset/participant_2_name'  => 'Maija',
			'_wc_other/rytkoset/participant_2_email' => $email,
			'_wc_other/rytkoset/participant_2_diet'  => 'Gluteeniton',
		);
		$GLOBALS['rytkoset_test_orders'][ $id ] = $order;

		return $order;
	}

	public function test_erasure_removes_an_address_even_without_a_matching_order_item(): void {
		// No order items: the stored participant row no longer has an item context.
		$order = $this->participant_order( 70, 'Maija@Example.test' );

		$result = rytkoset_theme_erase_paid_event_participant_data( 'maija@example.test' );

		$this->assertTrue( $result['done'] );
		$this->assertTrue( $result['items_removed'] );
		$this->assertSame( '', $order->get_meta( '_wc_other/rytkoset/participant_2_email' ) );
		$this->assertSame( 'Anonymisoitu osallistuja', $order->get_meta( '_wc_other/rytkoset/participant_2_name' ) );
	}

	public function test_erasure_skips_unsavable_orders_reaches_later_ones_and_finishes(): void {
		for ( $id = 100; $id < 150; $id++ ) {
			$this->participant_order( $id, 'maija@example.test' )->fail_save = true;
		}
		$last = $this->participant_order( 150, 'maija@example.test' );

		$result = rytkoset_theme_erase_paid_event_participant_data( 'maija@example.test' );

		$this->assertTrue( $result['done'] );
		$this->assertTrue( $result['items_removed'] );
		$this->assertTrue( $result['items_retained'] );
		$this->assertStringContainsString( '50 tilauksesta', implode( ' ', $result['messages'] ) );
		$this->assertSame( '', $last->get_meta( '_wc_other/rytkoset/participant_2_email' ) );
	}

	public function test_orders_matching_only_by_another_field_do_not_loop(): void {
		$order       = new WC_Order();
		$order->id   = 80;
		$order->meta = array( '_wc_other/rytkoset/participant_1_email' => 'muu@example.test' );
		$GLOBALS['rytkoset_test_orders'][80] = $order;

		$result = rytkoset_theme_erase_paid_event_participant_data( 'maija@example.test' );

		$this->assertTrue( $result['done'] );
		$this->assertFalse( $result['items_removed'] );
		$this->assertSame( 'muu@example.test', $order->get_meta( '_wc_other/rytkoset/participant_1_email' ) );
	}
}
