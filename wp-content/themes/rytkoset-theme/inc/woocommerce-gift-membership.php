<?php
/**
 * Gift purchase mode and order safeguards.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const RYTKOSET_GIFT_MEMBERSHIP_PRODUCT_META = '_rytkoset_gift_membership';
const RYTKOSET_GIFT_MEMBERSHIP_LINE_META    = '_rytkoset_gift_membership_line';
const RYTKOSET_GIFT_MEMBERSHIP_CART_FIELD   = 'rytkoset_membership_gift';

/**
 * Allows shop staff to preview gift selection on the existing membership product.
 *
 * @param WC_Product|null $product Membership product.
 * @return bool
 */
function rytkoset_theme_can_preview_gift_purchase( $product ) {
	return is_user_logged_in()
		&& current_user_can( 'manage_woocommerce' )
		&& rytkoset_theme_is_membership_product( $product )
		&& $product->is_type( 'simple' )
		&& empty( rytkoset_theme_get_membership_product_validation_errors( $product ) );
}

/**
 * Gives the ordinary single-product button a distinct label in the gift preview.
 *
 * @param string     $label   Current label.
 * @param WC_Product $product Product.
 * @return string
 */
function rytkoset_theme_label_own_membership_purchase( $label, $product ) {
	return rytkoset_theme_can_preview_gift_purchase( $product ) ? __( 'Osta itselle', 'rytkoset-theme' ) : $label;
}
add_filter( 'woocommerce_product_single_add_to_cart_text', 'rytkoset_theme_label_own_membership_purchase', 10, 2 );

/**
 * Renders a second submit button in the native membership product form.
 *
 * @return void
 */
function rytkoset_theme_render_gift_purchase_button() {
	global $product;

	if ( ! rytkoset_theme_can_preview_gift_purchase( $product ) || ! $product->is_purchasable() ) {
		return;
	}

	$url = add_query_arg( array( RYTKOSET_GIFT_MEMBERSHIP_CART_FIELD => $product->get_id() ), $product->get_permalink() );
	printf(
		'<button type="submit" name="add-to-cart" value="%1$s" formaction="%2$s" class="button">%3$s</button>',
		esc_attr( (string) $product->get_id() ),
		esc_url( $url ),
		esc_html__( 'Osta lahjaksi', 'rytkoset-theme' )
	);
}
add_action( 'woocommerce_after_add_to_cart_button', 'rytkoset_theme_render_gift_purchase_button' );

/**
 * Rejects attempts to select preview mode outside the product form.
 *
 * @param array           $data    Parsed cart request data.
 * @param WP_REST_Request $request Incoming request.
 * @return array
 * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException For invalid gift requests.
 */
function rytkoset_theme_reject_gift_membership_store_api_add( $data, $request ) {
	if ( $request->has_param( RYTKOSET_GIFT_MEMBERSHIP_CART_FIELD ) ) {
		throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException(
			'rytkoset_gift_membership_unavailable',
			esc_html( rytkoset_theme_gift_membership_purchase_notice() ),
			400
		);
	}

	return $data;
}
add_filter( 'woocommerce_store_api_add_to_cart_data', 'rytkoset_theme_reject_gift_membership_store_api_add', 10, 2 );

/**
 * Reads a gift request targeted to this product's standard form submission.
 *
 * @param int $product_id Product ID.
 * @return string|null Gift product ID, or null when no gift choice was submitted.
 */
function rytkoset_theme_get_gift_product_form_choice( $product_id ) {
	$key = RYTKOSET_GIFT_MEMBERSHIP_CART_FIELD;

	// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- Match WooCommerce's add-to-cart request; only the product form can select gift mode.
	$submitted_id = absint( $_POST['add-to-cart'] ?? $_GET['add-to-cart'] ?? 0 );
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The choice is verified below against the submitted product.
	if ( ! isset( $_GET[ $key ] ) || $submitted_id !== (int) $product_id ) {
		return null;
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Reject marked REST requests and plain add-to-cart links.
	if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ! isset( $_POST['add-to-cart'] ) ) {
		return '';
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The choice is checked by cart validation.
	return sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
}

/**
 * Validates requests to add or reorder a gift before cart creation.
 *
 * @param bool  $passed       Existing validation.
 * @param int   $product_id   Product ID.
 * @param int   $quantity     Selected quantity.
 * @param int   $variation_id Variation ID.
 * @param array $variation    Variation attributes.
 * @param array $data         Cart data, including the marker on an order-again item.
 * @return bool
 */
function rytkoset_theme_validate_gift_membership_add_to_cart( $passed, $product_id, $quantity = 1, $variation_id = 0, $variation = array(), $data = array() ) {
	$choice     = rytkoset_theme_get_gift_product_form_choice( $product_id );
	$is_reorder = rytkoset_theme_is_gift_membership_cart_item( $data );

	if ( ! $is_reorder && null === $choice ) {
		return $passed;
	}

	if ( ! $is_reorder && (string) $product_id === $choice && rytkoset_theme_can_preview_gift_purchase( wc_get_product( $product_id ) ) ) {
		return $passed;
	}

	wc_add_notice( rytkoset_theme_gift_membership_purchase_notice(), 'error' );

	return false;
}
add_filter( 'woocommerce_add_to_cart_validation', 'rytkoset_theme_validate_gift_membership_add_to_cart', 20, 6 );

/**
 * Records the validated gift choice before WooCommerce builds the cart line ID.
 *
 * @param array $data       Cart line data.
 * @param int   $product_id Product ID.
 * @return array
 * @throws Exception When a direct cart call bypasses gift validation.
 */
function rytkoset_theme_add_gift_membership_cart_data( $data, $product_id ) {
	$choice = rytkoset_theme_get_gift_product_form_choice( $product_id );
	if ( null === $choice ) {
		return $data;
	}

	if ( (string) $product_id !== $choice || ! rytkoset_theme_can_preview_gift_purchase( wc_get_product( $product_id ) ) ) {
		throw new Exception( esc_html( rytkoset_theme_gift_membership_purchase_notice() ) );
	}

	$data[ RYTKOSET_GIFT_MEMBERSHIP_CART_FIELD ] = 'yes';

	return $data;
}
add_filter( 'woocommerce_add_cart_item_data', 'rytkoset_theme_add_gift_membership_cart_data', 10, 2 );

/**
 * Checks the gift mode on a cart line.
 *
 * @param array $item Cart line.
 * @return bool
 */
function rytkoset_theme_is_gift_membership_cart_item( $item ) {
	return array_key_exists( RYTKOSET_GIFT_MEMBERSHIP_CART_FIELD, $item );
}

/**
 * Drops gift previews when a restored cart can no longer be used by shop staff.
 *
 * @param WC_Cart $cart Restored WooCommerce cart.
 * @return void
 */
function rytkoset_theme_validate_restored_gift_membership_cart( $cart ) {
	$removed = false;
	foreach ( $cart->get_cart() as $key => $item ) {
		if ( ! rytkoset_theme_is_gift_membership_cart_item( $item ) ) {
			continue;
		}

		if ( 'yes' !== $item[ RYTKOSET_GIFT_MEMBERSHIP_CART_FIELD ] || ! rytkoset_theme_can_preview_gift_purchase( $item['data'] ?? null ) ) {
			$cart->remove_cart_item( $key );
			$removed = true;
		}
	}

	if ( $removed ) {
		wc_add_notice( __( 'Lahjaoston esikatselurivi poistettiin ostoskorista.', 'rytkoset-theme' ), 'notice' );
	}
}
add_action( 'woocommerce_cart_loaded_from_session', 'rytkoset_theme_validate_restored_gift_membership_cart' );

/**
 * Shows the purchase mode in both WooCommerce cart interfaces.
 *
 * @param array $display Display rows.
 * @param array $item    Cart line.
 * @return array
 */
function rytkoset_theme_display_gift_membership_cart_item( $display, $item ) {
	if ( rytkoset_theme_is_gift_membership_cart_item( $item ) ) {
		$display[] = array(
			'key'   => __( 'Ostotapa', 'rytkoset-theme' ),
			'value' => __( 'Lahjaksi', 'rytkoset-theme' ),
		);
	}

	return $display;
}
add_filter( 'woocommerce_get_item_data', 'rytkoset_theme_display_gift_membership_cart_item', 10, 2 );

/**
 * Recognizes a gift while validating cart or order-based discounts.
 *
 * @param array $items WooCommerce cart lines or order line objects.
 * @return bool
 */
function rytkoset_theme_contains_gift_membership_items( $items ) {
	foreach ( $items as $item ) {
		if ( is_array( $item ) && ( rytkoset_theme_is_gift_membership_cart_item( $item ) || rytkoset_theme_is_gift_membership_product( $item['data'] ?? null ) ) ) {
			return true;
		}

		if ( $item instanceof WC_Order_Item_Product && rytkoset_theme_is_gift_membership_order_item( $item ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Keeps a preview cart out of checkout while gift checkout is incomplete.
 *
 * @return void
 */
function rytkoset_theme_check_gift_membership_cart() {
	if ( WC()->cart && array_filter( WC()->cart->get_cart(), 'rytkoset_theme_is_gift_membership_cart_item' ) ) {
		$message = __( 'Lahjaosto on esikatselussa. Poista lahjarivi, jos haluat maksaa ostoskorin.', 'rytkoset-theme' );
		if ( ! wc_has_notice( $message, 'error' ) ) {
			wc_add_notice( $message, 'error' );
		}
	}
}
add_action( 'woocommerce_check_cart_items', 'rytkoset_theme_check_gift_membership_cart' );

/**
 * Saves the chosen mode on classic and Checkout Block order lines.
 *
 * @param WC_Order_Item_Product $item     Order line.
 * @param string                $cart_key Cart key.
 * @param array                 $values   Cart line.
 * @return void
 */
function rytkoset_theme_copy_gift_membership_cart_mode( $item, $cart_key, $values ) {
	if ( rytkoset_theme_is_gift_membership_cart_item( $values ) ) {
		$item->update_meta_data( RYTKOSET_GIFT_MEMBERSHIP_LINE_META, 'yes' );
	}
}
add_action( 'woocommerce_checkout_create_order_line_item', 'rytkoset_theme_copy_gift_membership_cart_mode', 10, 3 );

/**
 * Keeps gift lines identifiable so validation can reject an order-again request.
 *
 * @param array                 $data Cart line data.
 * @param WC_Order_Item_Product $item Original line.
 * @return array
 */
function rytkoset_theme_keep_gift_membership_reorder_mode( $data, $item ) {
	if ( rytkoset_theme_is_gift_membership_order_item( $item ) ) {
		$data[ RYTKOSET_GIFT_MEMBERSHIP_CART_FIELD ] = 'yes';
	}

	return $data;
}
add_filter( 'woocommerce_order_again_cart_item_data', 'rytkoset_theme_keep_gift_membership_reorder_mode', 10, 2 );

/**
 * Tests for a gift marker even when its configuration or the product is unreadable.
 *
 * @param int $product_id Product or variation ID.
 * @return bool
 */
function rytkoset_theme_is_gift_membership_product_id( $product_id ) {
	return $product_id > 0 && metadata_exists( 'post', $product_id, RYTKOSET_GIFT_MEMBERSHIP_PRODUCT_META );
}

/**
 * Checks the persisted gift identity independently of catalog and order status.
 *
 * @param WC_Product|null $product Product.
 * @return bool
 */
function rytkoset_theme_is_gift_membership_product( $product ) {
	return $product instanceof WC_Product && (
		rytkoset_theme_is_gift_membership_product_id( $product->get_id() ) ||
		rytkoset_theme_is_gift_membership_product_id( $product->get_parent_id() )
	);
}

/**
 * Preserves each existing product's identity during admin, REST and import saves.
 *
 * @param WC_Product $product Incoming product.
 * @return void
 */
function rytkoset_theme_enforce_gift_membership_product_settings( $product ) {
	$key        = RYTKOSET_GIFT_MEMBERSHIP_PRODUCT_META;
	$product_id = $product->get_id();

	if ( $product_id ) {
		if ( ! rytkoset_theme_is_gift_membership_product_id( $product_id ) ) {
			$product->delete_meta_data( $key );
			return;
		}

		$product->update_meta_data( $key, get_post_meta( $product_id, $key, true ) );
	} elseif ( ! $product->meta_exists( $key ) ) {
		return;
	}

	$product->delete_meta_data( rytkoset_theme_get_membership_product_meta_key() );
	$product->delete_meta_data( rytkoset_theme_get_member_names_required_meta_key() );
	$product->set_virtual( true );
	$product->set_sold_individually( true );
	$product->set_catalog_visibility( 'hidden' );

	if ( in_array( $product->get_status(), array( 'publish', 'future', 'private' ), true ) ) {
		$product->set_status( 'draft' );
	}
}
add_action( 'woocommerce_before_product_object_save', 'rytkoset_theme_enforce_gift_membership_product_settings' );

/**
 * Keeps gift drafts unpublished when WordPress updates the product post directly.
 *
 * @param array $data    Filtered post data.
 * @param array $postarr Submitted post data.
 * @return array
 */
function rytkoset_theme_keep_gift_membership_post_draft( $data, $postarr ) {
	if ( 'product' !== $data['post_type'] || ! in_array( $data['post_status'], array( 'publish', 'future', 'private' ), true ) ) {
		return $data;
	}

	if ( rytkoset_theme_is_gift_membership_product_id( (int) ( $postarr['ID'] ?? 0 ) ) ) {
		$data['post_status'] = 'draft';
	}

	return $data;
}
add_filter( 'wp_insert_post_data', 'rytkoset_theme_keep_gift_membership_post_draft', 10, 2 );

/**
 * Blocks product purchases while gift checkout is being prepared.
 *
 * @param bool       $purchasable WooCommerce purchasability.
 * @param WC_Product $product     Product or variation.
 * @return bool
 */
function rytkoset_theme_filter_gift_membership_purchasability( $purchasable, $product ) {
	return $purchasable && ! rytkoset_theme_is_gift_membership_product( $product );
}
add_filter( 'woocommerce_is_purchasable', 'rytkoset_theme_filter_gift_membership_purchasability', PHP_INT_MAX, 2 );
add_filter( 'woocommerce_variation_is_purchasable', 'rytkoset_theme_filter_gift_membership_purchasability', PHP_INT_MAX, 2 );

/**
 * Preserves gift identity when WooCommerce saves a product line.
 *
 * @param WC_Order_Item $item WooCommerce line item.
 * @return void
 */
function rytkoset_theme_stamp_gift_membership_order_item( $item ) {
	if ( ! $item instanceof WC_Order_Item_Product || 'yes' === $item->get_meta( RYTKOSET_GIFT_MEMBERSHIP_LINE_META, true ) ) {
		return;
	}

	if (
		rytkoset_theme_is_gift_membership_order_item( $item ) ||
		( $item->get_id() && 'yes' === wc_get_order_item_meta( $item->get_id(), RYTKOSET_GIFT_MEMBERSHIP_LINE_META, true ) )
	) {
		$item->update_meta_data( RYTKOSET_GIFT_MEMBERSHIP_LINE_META, 'yes' );
	}
}
add_action( 'woocommerce_before_order_item_object_save', 'rytkoset_theme_stamp_gift_membership_order_item' );

/**
 * Checks both the order snapshot and the current product for manual or imported orders.
 *
 * @param WC_Order_Item_Product $item Product line.
 * @return bool
 */
function rytkoset_theme_is_gift_membership_order_item( $item ) {
	return 'yes' === $item->get_meta( RYTKOSET_GIFT_MEMBERSHIP_LINE_META, true )
		|| rytkoset_theme_is_gift_membership_product_id( $item->get_product_id() )
		|| rytkoset_theme_is_gift_membership_product_id( $item->get_variation_id() );
}

/**
 * Checks whether an order contains a gift membership line.
 *
 * @param WC_Order $order Order.
 * @return bool
 */
function rytkoset_theme_order_has_gift_membership( $order ) {
	return rytkoset_theme_contains_gift_membership_items( $order->get_items() );
}

/**
 * Blocks payment through WooCommerce's order-pay endpoint for staged gifts.
 *
 * @param bool     $needs_payment Existing payment requirement.
 * @param WC_Order $order         Order.
 * @return bool
 */
function rytkoset_theme_block_draft_gift_order_payment( $needs_payment, $order ) {
	return $needs_payment && ! rytkoset_theme_order_has_gift_membership( $order );
}
add_filter( 'woocommerce_order_needs_payment', 'rytkoset_theme_block_draft_gift_order_payment', PHP_INT_MAX, 2 );

/**
 * Stops classic checkout before WooCommerce can complete an order for free.
 *
 * @param int      $order_id Order ID.
 * @param array    $data     Checkout fields.
 * @param WC_Order $order    Order.
 * @return void
 * @throws Exception When a staged gift reached checkout.
 */
function rytkoset_theme_reject_gift_at_classic_checkout( $order_id, $data = array(), $order = null ) {
	$order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );

	if ( $order instanceof WC_Order && rytkoset_theme_order_has_gift_membership( $order ) ) {
		throw new Exception( esc_html( rytkoset_theme_gift_membership_purchase_notice() ) );
	}
}
add_action( 'woocommerce_checkout_order_processed', 'rytkoset_theme_reject_gift_at_classic_checkout', 1, 3 );

/**
 * Stops both Store API checkout routes before payment or free completion.
 *
 * @param WC_Order $order Order.
 * @return void
 * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException When a staged gift reached checkout.
 */
function rytkoset_theme_reject_gift_at_store_api_checkout( $order ) {
	if ( rytkoset_theme_order_has_gift_membership( $order ) ) {
		throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException(
			'rytkoset_gift_membership_unavailable',
			esc_html( rytkoset_theme_gift_membership_purchase_notice() ),
			400
		);
	}
}
add_action( 'woocommerce_store_api_checkout_order_processed', 'rytkoset_theme_reject_gift_at_store_api_checkout', 1 );

/**
 * Returns the Finnish notice shared by cart and checkout.
 *
 * @return string
 */
function rytkoset_theme_gift_membership_purchase_notice() {
	return __( 'Lahjajäsenyys ei ole vielä ostettavissa.', 'rytkoset-theme' );
}

/**
 * Records a private note when a staged gift order reaches membership processing.
 *
 * @param WC_Order $order Order.
 * @return void
 */
function rytkoset_theme_note_blocked_gift_membership_order( $order ) {
	$key = '_rytkoset_gift_membership_blocked';
	if ( 'yes' === $order->get_meta( $key, true ) ) {
		return;
	}

	$order->add_order_note(
		__( 'Tilaus sisältää keskeneräisen lahjajäsenyyden. Jäsenyyksiä ei aktivoitu. Tarkista tilaus ja mahdollinen maksu.', 'rytkoset-theme' ),
		false
	);
	$order->update_meta_data( $key, 'yes' );
	$order->save_meta_data();
}
