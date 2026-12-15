<?php
/**
 * Draft gift membership products and order safeguards.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const RYTKOSET_GIFT_MEMBERSHIP_PRODUCT_META = '_rytkoset_gift_membership';
const RYTKOSET_GIFT_MEMBERSHIP_LINE_META    = '_rytkoset_gift_membership_line';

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
 * Reads the stored gift configuration, including for a variation of a gift product.
 *
 * @param WC_Product|null $product Product.
 * @return array{type:string,period:string,expires:string}|array<never>
 */
function rytkoset_theme_get_gift_membership_product_configuration( $product ) {
	if ( ! $product instanceof WC_Product ) {
		return array();
	}

	$parent_id  = $product->get_parent_id();
	$product_id = $parent_id > 0 ? $parent_id : $product->get_id();
	$gift       = get_post_meta( $product_id, RYTKOSET_GIFT_MEMBERSHIP_PRODUCT_META, true );

	return is_array( $gift ) ? $gift : array();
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
 * Checks whether a shop manager can prepare a gift draft from a membership product.
 *
 * @param WC_Product|null $product Source product.
 * @return bool
 */
function rytkoset_theme_can_create_gift_membership_draft( $product ) {
	return rytkoset_theme_is_membership_product( $product )
		&& $product->is_type( 'simple' )
		&& 'trash' !== $product->get_status()
		&& current_user_can( get_post_type_object( 'product' )->cap->create_posts )
		&& current_user_can( 'edit_post', $product->get_id() )
		&& empty( rytkoset_theme_get_membership_product_validation_errors( $product ) );
}

/**
 * Adds the gift draft action to an eligible source product row.
 *
 * @param array   $actions Row actions.
 * @param WP_Post $post    Product post.
 * @return array
 */
function rytkoset_theme_gift_membership_product_row_action( $actions, $post ) {
	if ( 'product' !== $post->post_type || ! function_exists( 'wc_get_product' ) ) {
		return $actions;
	}

	if ( ! rytkoset_theme_can_create_gift_membership_draft( wc_get_product( $post->ID ) ) ) {
		return $actions;
	}

	$url = wp_nonce_url(
		add_query_arg(
			array(
				'action'     => 'rytkoset_create_gift_membership_draft',
				'product_id' => $post->ID,
			),
			admin_url( 'admin-post.php' )
		),
		'rytkoset_create_gift_membership_draft_' . $post->ID
	);

	$actions['rytkoset_create_gift_membership_draft'] = sprintf(
		'<a href="%s">%s</a>',
		esc_url( $url ),
		esc_html__( 'Luo lahjatuotteen luonnos', 'rytkoset-theme' )
	);

	return $actions;
}
add_filter( 'post_row_actions', 'rytkoset_theme_gift_membership_product_row_action', 10, 2 );

/**
 * Creates a separate draft with the source product's membership terms.
 *
 * @return void
 */
function rytkoset_theme_handle_create_gift_membership_draft() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The source ID is needed to verify the action nonce.
	$source_id = isset( $_GET['product_id'] ) ? absint( $_GET['product_id'] ) : 0;
	check_admin_referer( 'rytkoset_create_gift_membership_draft_' . $source_id );

	$source = $source_id && function_exists( 'wc_get_product' ) ? wc_get_product( $source_id ) : null;
	if ( ! rytkoset_theme_can_create_gift_membership_draft( $source ) ) {
		wp_die( esc_html__( 'Tästä tuotteesta ei voi luoda lahjatuotteen luonnosta.', 'rytkoset-theme' ), '', array( 'response' => 403 ) );
	}

	$gift = new WC_Product_Simple();
	$gift->set_name(
		sprintf(
			/* translators: %s: source membership product name. */
			__( '%s lahjaksi', 'rytkoset-theme' ),
			$source->get_name()
		)
	);
	$gift->set_regular_price( $source->get_regular_price() );
	$gift->set_tax_status( $source->get_tax_status() );
	$gift->set_tax_class( $source->get_tax_class() );
	$gift->set_status( 'draft' );
	$gift->update_meta_data(
		RYTKOSET_GIFT_MEMBERSHIP_PRODUCT_META,
		array(
			'type'    => rytkoset_theme_get_membership_product_type( $source ),
			'period'  => rytkoset_theme_get_membership_product_period( $source ),
			'expires' => rytkoset_theme_get_membership_product_expiry_date( $source ),
		)
	);

	$gift_id = $gift->save();
	if ( ! $gift_id || ! rytkoset_theme_is_gift_membership_product( $gift ) ) {
		wp_die( esc_html__( 'Lahjatuotteen luonnoksen tallennus epäonnistui.', 'rytkoset-theme' ), '', array( 'response' => 500 ) );
	}

	$edit_url = get_edit_post_link( $gift_id, 'raw' );
	wp_safe_redirect( $edit_url ? $edit_url : admin_url( 'edit.php?post_type=product' ) );
	exit;
}
add_action( 'admin_post_rytkoset_create_gift_membership_draft', 'rytkoset_theme_handle_create_gift_membership_draft' );

/**
 * Shows the copied membership terms in the regular product editor.
 *
 * @param WC_Product $product Gift draft.
 * @return void
 */
function rytkoset_theme_render_gift_membership_product_fields( $product ) {
	$gift = rytkoset_theme_get_gift_membership_product_configuration( $product );
	$type = rytkoset_theme_normalize_membership_type( $gift['type'] ?? '' );

	echo '<div class="options_group">';
	echo '<p><strong>' . esc_html__( 'Lahjajäsenyys', 'rytkoset-theme' ) . '</strong></p>';
	echo '<p>' . esc_html__( 'Lahjatuote pysyy luonnoksena, kunnes lahjakassa on käytettävissä.', 'rytkoset-theme' ) . '</p>';

	if ( '' !== $type ) {
		echo '<p>' . esc_html( rytkoset_theme_get_membership_type_label( $type ) ) . '</p>';

		if ( 'lifetime' !== $type ) {
			$period  = rytkoset_theme_sanitize_user_membership_period( $gift['period'] ?? '' );
			$expires = rytkoset_theme_sanitize_user_membership_expires( $gift['expires'] ?? '' );
			if ( '' !== $period && '' !== $expires ) {
				echo '<p>' . esc_html(
					sprintf(
						/* translators: 1: membership period, 2: expiry date. */
						__( 'Jäsenkausi %1$s, voimassa %2$s asti.', 'rytkoset-theme' ),
						$period,
						rytkoset_theme_get_user_membership_expires_display( $expires )
					)
				) . '</p>';
			}
		}
	}

	echo '</div>';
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
	foreach ( $order->get_items() as $item ) {
		if ( rytkoset_theme_is_gift_membership_order_item( $item ) ) {
			return true;
		}
	}

	return false;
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
