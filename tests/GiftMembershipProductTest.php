<?php
/**
 * Gift purchase mode and legacy draft isolation.
 *
 * @package Rytkoset\Tests
 */

declare( strict_types=1 );

final class GiftMembershipProductTest extends Rytkoset_Theme_Test_Case {

	public function test_same_product_supports_own_and_staff_gift_purchase_modes(): void {
		$product = $this->ordinary_membership_product();
		rytkoset_test_register_user( 12, 'staff@example.test', 'Staff' );
		$GLOBALS['rytkoset_test_current_user'] = 12;
		$GLOBALS['rytkoset_test_caps']['manage_woocommerce'] = true;

		$this->assertTrue( rytkoset_theme_can_preview_gift_purchase( $product ) );
		$this->assertSame( array(), apply_filters( 'woocommerce_add_cart_item_data', array(), 80 ) );

		$_POST['add-to-cart'] = '80';
		$_GET[ RYTKOSET_GIFT_MEMBERSHIP_CART_FIELD ] = '80';
		$this->assertTrue( apply_filters( 'woocommerce_add_to_cart_validation', true, 80 ) );
		$gift = apply_filters( 'woocommerce_add_cart_item_data', array(), 80 );
		$this->assertSame( array( RYTKOSET_GIFT_MEMBERSHIP_CART_FIELD => 'yes' ), $gift );
		$this->assertSame( array(), apply_filters( 'woocommerce_add_cart_item_data', array(), 81 ) );

		$line = new Rytkoset_Test_Order_Item( $product );
		do_action( 'woocommerce_checkout_create_order_line_item', $line, 'gift', $gift );
		$this->assertSame( 'yes', $line->get_meta( RYTKOSET_GIFT_MEMBERSHIP_LINE_META ) );
		$this->assertSame( $gift, apply_filters( 'woocommerce_order_again_cart_item_data', array(), $line ) );
		$this->assertFalse( apply_filters( 'woocommerce_add_to_cart_validation', true, 80, 1, 0, array(), $gift ) );
	}

	public function test_gift_choice_never_falls_back_to_an_ordinary_purchase(): void {
		$product = $this->ordinary_membership_product();
		rytkoset_test_register_user( 12, 'buyer@example.test', 'Buyer' );
		$GLOBALS['rytkoset_test_current_user'] = 12;
		$_POST['add-to-cart'] = '80';
		$_GET[ RYTKOSET_GIFT_MEMBERSHIP_CART_FIELD ] = '80';
		$this->assertFalse( rytkoset_theme_can_preview_gift_purchase( $product ) );
		$this->assertFalse( apply_filters( 'woocommerce_add_to_cart_validation', true, 80 ) );

		$GLOBALS['rytkoset_test_caps']['manage_woocommerce'] = true;
		$_GET[ RYTKOSET_GIFT_MEMBERSHIP_CART_FIELD ] = '81';
		$this->assertFalse( apply_filters( 'woocommerce_add_to_cart_validation', true, 80 ) );

		unset( $_POST['add-to-cart'] );
		$_GET['add-to-cart'] = '80';
		$_GET[ RYTKOSET_GIFT_MEMBERSHIP_CART_FIELD ] = '80';
		$this->assertFalse( apply_filters( 'woocommerce_add_to_cart_validation', true, 80 ) );
	}

	public function test_restored_gift_is_removed_if_staff_permission_is_lost(): void {
		$product = $this->ordinary_membership_product();
		rytkoset_test_register_user( 12, 'staff@example.test', 'Staff' );
		$GLOBALS['rytkoset_test_current_user'] = 12;
		$GLOBALS['rytkoset_test_caps']['manage_woocommerce'] = true;
		$cart = new Rytkoset_Test_Cart();
		$cart->items = array(
			'own'  => array( 'data' => $product ),
			'gift' => array( 'data' => $product, RYTKOSET_GIFT_MEMBERSHIP_CART_FIELD => 'yes' ),
		);
		do_action( 'woocommerce_cart_loaded_from_session', $cart );
		$this->assertSame( array( 'own', 'gift' ), array_keys( $cart->items ) );

		unset( $GLOBALS['rytkoset_test_caps']['manage_woocommerce'] );
		do_action( 'woocommerce_cart_loaded_from_session', $cart );
		$this->assertSame( array( 'own' ), array_keys( $cart->items ) );
	}

	public function test_direct_cart_add_checks_gift_preview_permission(): void {
		$this->ordinary_membership_product();
		rytkoset_test_register_user( 12, 'buyer@example.test', 'Buyer' );
		$GLOBALS['rytkoset_test_current_user'] = 12;
		$_POST['add-to-cart'] = '80';
		$_GET[ RYTKOSET_GIFT_MEMBERSHIP_CART_FIELD ] = '80';

		$this->expectException( Exception::class );
		$this->expectExceptionMessage( rytkoset_theme_gift_membership_purchase_notice() );
		apply_filters( 'woocommerce_add_cart_item_data', array(), 80 );
	}

	public function test_member_coupon_rejects_gift_cart_but_allows_regular_cart(): void {
		$product = $this->ordinary_membership_product();
		rytkoset_test_register_user( 12, 'staff@example.test', 'Staff' );
		$GLOBALS['rytkoset_test_current_user'] = 12;
		update_user_meta( 12, rytkoset_theme_get_user_membership_type_meta_key(), 'lifetime' );
		$cart = new Rytkoset_Test_Cart();
		$cart->items = array( array( 'data' => $product ) );
		$coupon = new WC_Coupon( array( rytkoset_theme_get_member_coupon_meta_key() => 'yes' ) );
		$discounts = new WC_Discounts( $cart );

		$this->assertTrue( apply_filters( 'woocommerce_coupon_is_valid', true, $coupon, $discounts ) );
		$cart->items[] = array( 'data' => $product, RYTKOSET_GIFT_MEMBERSHIP_CART_FIELD => 'yes' );
		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'Jäsenalennusta ei voi käyttää lahjajäsenyyden sisältävään ostoskoriin.' );
		apply_filters( 'woocommerce_coupon_is_valid', true, $coupon, $discounts );
	}

	private function ordinary_membership_product(): WC_Product {
		return rytkoset_test_register_product(
			80,
			'publish',
			'Jäsenmaksu',
			array(
				rytkoset_theme_get_membership_product_meta_key()     => 'yes',
				rytkoset_theme_get_membership_type_meta_key()        => 'annual_family',
				rytkoset_theme_get_membership_period_meta_key()      => '2026-2029',
				rytkoset_theme_get_membership_expiry_date_meta_key() => '2029-08-31',
			)
		);
	}

	public function test_existing_membership_product_cannot_be_converted_by_product_save(): void {
		$product = new WC_Product( array( rytkoset_theme_get_membership_product_meta_key() => 'yes' ), 80, 'publish' );
		$product->update_meta_data( RYTKOSET_GIFT_MEMBERSHIP_PRODUCT_META, array( 'type' => 'lifetime' ) );

		do_action( 'woocommerce_before_product_object_save', $product );

		$this->assertFalse( $product->meta_exists( RYTKOSET_GIFT_MEMBERSHIP_PRODUCT_META ) );
		$this->assertTrue( rytkoset_theme_is_membership_product( $product ) );
		$this->assertSame( 'publish', $product->get_status() );
	}

	public function test_new_gift_product_keeps_separate_identity_and_draft_settings(): void {
		$configuration = array(
			'type'    => 'annual_family',
			'period'  => '2026-2029',
			'expires' => '2029-08-31',
		);
		$product       = new WC_Product(
			array(
				RYTKOSET_GIFT_MEMBERSHIP_PRODUCT_META              => $configuration,
				rytkoset_theme_get_membership_product_meta_key()   => 'yes',
				rytkoset_theme_get_member_names_required_meta_key() => 'yes',
			)
		);

		do_action( 'woocommerce_before_product_object_save', $product );

		$this->assertSame( $configuration, $product->get_meta( RYTKOSET_GIFT_MEMBERSHIP_PRODUCT_META ) );
		$this->assertSame( '', $product->get_meta( rytkoset_theme_get_membership_product_meta_key() ) );
		$this->assertFalse( rytkoset_theme_membership_product_requires_member_names( $product ) );
		$this->assertSame( 'draft', $product->get_status() );
		$this->assertSame( 'hidden', $product->get_catalog_visibility() );
		$this->assertTrue( $product->is_virtual() );
		$this->assertTrue( $product->is_sold_individually() );
	}

	public function test_existing_gift_snapshot_survives_edits_and_trash(): void {
		$configuration = array(
			'type'    => 'lifetime',
			'period'  => '',
			'expires' => '',
		);
		update_post_meta( 81, RYTKOSET_GIFT_MEMBERSHIP_PRODUCT_META, $configuration );
		$product = new WC_Product( array(), 81, 'private' );

		do_action( 'woocommerce_before_product_object_save', $product );

		$this->assertSame( $configuration, $product->get_meta( RYTKOSET_GIFT_MEMBERSHIP_PRODUCT_META ) );
		$this->assertSame( 'draft', $product->get_status() );

		$data = array(
			'post_type'   => 'product',
			'post_status' => 'publish',
		);
		$this->assertSame( 'draft', apply_filters( 'wp_insert_post_data', $data, array( 'ID' => 81 ) )['post_status'] );
		$this->assertSame( 'publish', apply_filters( 'wp_insert_post_data', $data, array( 'ID' => 82 ) )['post_status'] );

		$product->set_status( 'trash' );
		do_action( 'woocommerce_before_product_object_save', $product );
		$this->assertSame( 'trash', $product->get_status() );
	}

	public function test_gift_marker_blocks_cart_and_purchasability_even_when_incomplete(): void {
		update_post_meta( 81, RYTKOSET_GIFT_MEMBERSHIP_PRODUCT_META, '' );
		$product   = rytkoset_test_register_product( 81, 'publish', 'Lahjajäsenyys' );
		$variation = new WC_Product( array( '_parent_id' => 81 ), 82, 'publish' );

		$this->assertFalse( apply_filters( 'woocommerce_is_purchasable', true, $product ) );
		$this->assertFalse( apply_filters( 'woocommerce_variation_is_purchasable', true, $variation ) );
		$this->assertFalse( apply_filters( 'woocommerce_add_to_cart_validation', true, 81 ) );

		$GLOBALS['rytkoset_test_wc']->cart        = new Rytkoset_Test_Cart();
		$GLOBALS['rytkoset_test_wc']->cart->items = array( array( 'data' => $variation ) );
		do_action( 'woocommerce_check_cart_items' );
		$this->assertTrue( wc_has_notice( rytkoset_theme_gift_membership_purchase_notice(), 'error' ) );
		$this->assertCount( 1, $GLOBALS['rytkoset_test_wc_notices'] );
	}

	public function test_stamped_gift_line_blocks_mixed_order_after_product_is_gone(): void {
		update_post_meta( 81, RYTKOSET_GIFT_MEMBERSHIP_PRODUCT_META, array( 'type' => 'lifetime' ) );
		$gift_line = new Rytkoset_Test_Order_Item( new WC_Product( array( '_parent_id' => 81 ), 82 ) );
		do_action( 'woocommerce_before_order_item_object_save', $gift_line );
		$this->assertSame( 'yes', $gift_line->get_meta( RYTKOSET_GIFT_MEMBERSHIP_LINE_META ) );
		delete_post_meta( 81, RYTKOSET_GIFT_MEMBERSHIP_PRODUCT_META );

		$ordinary = new WC_Product(
			array(
				rytkoset_theme_get_membership_product_meta_key()     => 'yes',
				rytkoset_theme_get_membership_type_meta_key()        => 'annual_family',
				rytkoset_theme_get_membership_period_meta_key()      => '2026-2029',
				rytkoset_theme_get_membership_expiry_date_meta_key() => '2029-08-31',
			),
			80
		);
		rytkoset_test_register_user( 12, 'buyer@example.test', 'Ostaja' );
		$order          = new WC_Order();
		$order->id      = 83;
		$order->user_id = 12;
		$order->items   = array( new Rytkoset_Test_Order_Item( $ordinary ), $gift_line );

		$this->assertFalse( apply_filters( 'woocommerce_order_needs_payment', true, $order ) );
		$this->assertSame( array( 'annual_family' ), array_column( rytkoset_theme_get_membership_order_items( $order ), 'type' ) );
		rytkoset_theme_apply_membership_from_order( $order );
		$this->assertFalse( rytkoset_theme_process_family_members_from_order( $order ) );
		do_action( 'woocommerce_order_status_processing', $order->id, $order );
		do_action( 'woocommerce_order_status_completed', $order->id, $order );

		$this->assertFalse( rytkoset_theme_user_has_own_active_membership( 12 ) );
		$this->assertFalse( rytkoset_theme_user_has_active_family_membership( 12 ) );
		$this->assertCount( 1, $order->notes );
		$this->assertSame( array(), $GLOBALS['rytkoset_test_mails'] );

		update_user_meta( 12, rytkoset_theme_get_user_membership_type_meta_key(), 'lifetime' );
		$order->status = 'cancelled';
		do_action( 'woocommerce_order_status_cancelled', $order->id, $order );

		$this->assertSame( 'lifetime', rytkoset_theme_get_user_membership( 12 )['type'] );
		$this->assertSame( array(), $GLOBALS['rytkoset_test_mails'] );
	}

	public function test_gift_order_cannot_reach_classic_checkout_completion(): void {
		$line = new Rytkoset_Test_Order_Item( new WC_Product() );
		$line->update_meta_data( RYTKOSET_GIFT_MEMBERSHIP_LINE_META, 'yes' );
		$order        = new WC_Order();
		$order->items = array( $line );

		$this->expectException( Exception::class );
		$this->expectExceptionMessage( rytkoset_theme_gift_membership_purchase_notice() );

		do_action( 'woocommerce_checkout_order_processed', 0, array(), $order );
	}
}
