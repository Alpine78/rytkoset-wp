<?php
/**
 * PHPUnit bootstrap for the Rytköset theme unit tests.
 *
 * The theme has no WordPress test install. These are lightweight unit tests: this bootstrap
 * defines just enough WordPress/WooCommerce stubs (sanitizers, an in-memory user-meta store,
 * a controllable "now", and minimal WP_User/WP_Post/WC_Order/WC_Product objects) to load and
 * exercise the Epic 10 membership and digital-magazine-access logic without a database.
 *
 * Only pure / near-pure logic is covered here. Admin render/save callbacks (nonces, $_POST,
 * capabilities) are intentionally out of scope.
 *
 * @package Rytkoset\Tests
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	// The theme files bail unless ABSPATH is defined; point it at a throwaway path.
	define( 'ABSPATH', __DIR__ . '/' );
}

// ---------------------------------------------------------------------------
// Mutable test state (reset by Rytkoset_Theme_Test_Case::setUp()).
// ---------------------------------------------------------------------------

$GLOBALS['rytkoset_test_user_meta']    = array(); // [user_id][key] => value
$GLOBALS['rytkoset_test_users']        = array(); // [user_id] => WP_User
$GLOBALS['rytkoset_test_posts']        = array(); // [post_id] => WP_Post
$GLOBALS['rytkoset_test_get_posts_calls'] = 0;
$GLOBALS['rytkoset_test_permalink_failures'] = array(); // [post_id] => true
$GLOBALS['rytkoset_test_parent_map']   = array(); // [child_id] => parent_id (magazine articles)
$GLOBALS['rytkoset_test_mails']        = array(); // recorded wp_mail() calls
$GLOBALS['rytkoset_test_now']          = 'now';   // string accepted by DateTimeImmutable
$GLOBALS['rytkoset_test_current_user'] = 0;       // get_current_user_id()
$GLOBALS['rytkoset_test_contact_email'] = 'yhteys@rytkoset.test';
$GLOBALS['rytkoset_test_privacy_url']   = 'https://rytkoset.test/tietosuoja/';
$GLOBALS['rytkoset_test_post_meta']    = array(); // [post_id][key] => value
$GLOBALS['rytkoset_test_meta_write_failures'] = array(); // [post_id][key] => true: writes to this meta fail
$GLOBALS['rytkoset_test_object_terms'] = array(); // [post_id][taxonomy] => term slugs
$GLOBALS['rytkoset_test_products']     = array(); // [product_id] => WC_Product
$GLOBALS['rytkoset_test_orders']       = array(); // [order_id] => WC_Order (wc_get_order)
$GLOBALS['rytkoset_test_bought']       = array(); // ["user_id:product_id"] => true (wc_customer_bought_product)
$GLOBALS['rytkoset_test_bought_by_email'] = array(); // ["email:product_id"] => true (billing email match)
$GLOBALS['rytkoset_test_caps']         = array(); // [capability] => bool for the current user
$GLOBALS['rytkoset_test_object_caps']  = array(); // ["capability:object_id"] => bool, overrides the map above
$GLOBALS['rytkoset_test_current_post'] = 0;       // get_post() with no argument
$GLOBALS['rytkoset_test_options']      = array(); // [option] => value (get_option/update_option)
$GLOBALS['rytkoset_test_roles']        = array(); // [role slug] => WP_Role (get_role)
$GLOBALS['rytkoset_test_transients']   = array(); // [transient] => value
$GLOBALS['rytkoset_test_option_write_failures'] = array(); // option/transient names whose writes fail
$GLOBALS['rytkoset_test_next_post_id'] = 1000;    // auto-increment ID for wp_insert_post()
$GLOBALS['rytkoset_test_redirects']    = array(); // captured wp_safe_redirect() calls
$GLOBALS['rytkoset_test_locale']       = 'fi_FI'; // determine_locale()/get_locale()
$GLOBALS['rytkoset_test_is_admin']     = false;   // is_admin()
$GLOBALS['rytkoset_test_is_singular']  = false;   // is_singular()
$GLOBALS['rytkoset_test_attachment_image_src'] = array(); // [attachment_id] => [url, width, height]
$GLOBALS['rytkoset_test_queried_id']   = 0;       // get_queried_object_id()
$GLOBALS['rytkoset_test_has_excerpt']  = array(); // [post_id] => bool (has_excerpt())
$GLOBALS['rytkoset_test_wc_notices']   = array(); // ["type:message"] => true (wc_has_notice())
$GLOBALS['rytkoset_test_wc']           = null; // Minimal WC() container; cart is null by default.
$GLOBALS['rytkoset_test_flush_rewrite_rules_count'] = 0;
$GLOBALS['rytkoset_test_cron_events']  = array(); // [hook] => timestamp
$GLOBALS['rytkoset_test_dashboard_widgets'] = array(); // [id] => callback
$GLOBALS['rytkoset_test_http_responses'] = array(); // queued wp_remote_post() responses
$GLOBALS['rytkoset_test_http_requests']  = array(); // captured wp_remote_post() calls

// The hook registry is populated once at module load below and must NOT be reset between tests,
// otherwise add_filter()/add_action() registrations from the loaded modules would be lost.
$GLOBALS['rytkoset_test_hooks'] = array(); // [tag] => array of array{0:int priority, 1:callable}

/**
 * Resets all mutable test state to a clean baseline.
 *
 * @return void
 */
function rytkoset_test_reset(): void {
	$_GET  = array();
	$_POST = array();
	$GLOBALS['rytkoset_test_enqueued_styles'] = array();
	$GLOBALS['rytkoset_test_user_meta']     = array();
	$GLOBALS['rytkoset_test_users']         = array();
	$GLOBALS['rytkoset_test_posts']         = array();
	$GLOBALS['rytkoset_test_get_posts_calls'] = 0;
	$GLOBALS['rytkoset_test_permalink_failures'] = array();
	$GLOBALS['rytkoset_test_parent_map']    = array();
	$GLOBALS['rytkoset_test_mails']         = array();
	$GLOBALS['rytkoset_test_now']           = 'now';
	$GLOBALS['rytkoset_test_current_user']  = 0;
	$GLOBALS['rytkoset_test_privacy_url']   = 'https://rytkoset.test/tietosuoja/';
	$GLOBALS['rytkoset_test_post_meta']     = array();
	$GLOBALS['rytkoset_test_meta_write_failures'] = array();
	$GLOBALS['rytkoset_test_object_terms']  = array();
	$GLOBALS['rytkoset_test_products']      = array();
	$GLOBALS['rytkoset_test_orders']        = array();
	$GLOBALS['rytkoset_test_bought']        = array();
	$GLOBALS['rytkoset_test_bought_by_email'] = array();
	$GLOBALS['rytkoset_test_caps']          = array();
	$GLOBALS['rytkoset_test_object_caps']   = array();
	$GLOBALS['rytkoset_test_current_post']  = 0;
	$GLOBALS['rytkoset_test_options']       = array();
	$GLOBALS['rytkoset_test_roles']         = array();
	$GLOBALS['rytkoset_test_transients']    = array();
	$GLOBALS['rytkoset_test_option_write_failures'] = array();
	$GLOBALS['rytkoset_test_next_post_id']  = 1000;
	$GLOBALS['rytkoset_test_redirects']     = array();
	$GLOBALS['rytkoset_test_locale']        = 'fi_FI';
	$GLOBALS['rytkoset_test_is_admin']      = false;
	$GLOBALS['rytkoset_test_is_singular']   = false;
	$GLOBALS['rytkoset_test_attachment_image_src'] = array();
	$GLOBALS['rytkoset_test_queried_id']    = 0;
	$GLOBALS['rytkoset_test_has_excerpt']   = array();
	$GLOBALS['rytkoset_test_wc_notices']    = array();
	$GLOBALS['rytkoset_test_wc']            = new Rytkoset_Test_WC();
	WC_Admin_Meta_Boxes::$errors             = array();
	$GLOBALS['rytkoset_test_contact_email'] = 'yhteys@rytkoset.test';
	$GLOBALS['rytkoset_test_environment_type'] = 'production';
	$GLOBALS['rytkoset_test_flush_rewrite_rules_count'] = 0;
	$GLOBALS['rytkoset_test_cron_events']   = array();
	$GLOBALS['rytkoset_test_dashboard_widgets'] = array();
	$GLOBALS['rytkoset_test_removed_meta_boxes'] = array();
	$GLOBALS['rytkoset_test_post_type_create_caps'] = array();
	$GLOBALS['rytkoset_test_http_responses'] = array();
	$GLOBALS['rytkoset_test_http_requests']  = array();

	if ( isset( $GLOBALS['wpdb'] ) && $GLOBALS['wpdb'] instanceof Rytkoset_Test_WPDB ) {
		$GLOBALS['wpdb']->reset();
	}
}

/**
 * Registers a stub WP_User in the test registry.
 *
 * @param int    $id           User ID.
 * @param string $email        Email address.
 * @param string $display_name Display name.
 * @param string $login        Login name.
 * @return WP_User
 */
function rytkoset_test_register_user( int $id, string $email = '', string $display_name = '', string $login = '' ): WP_User {
	$user                                   = new WP_User( $id, $email, $display_name, $login );
	$GLOBALS['rytkoset_test_users'][ $id ] = $user;

	return $user;
}

/**
 * Registers a stub WP_User whose holder has proven control of the email address (#744).
 *
 * Stores the proof directly, without firing the verification action, so a test can
 * set up an existing verified account without triggering the pending-benefit sweep.
 *
 * @param int    $id           User ID.
 * @param string $email        Email address.
 * @param string $display_name Display name.
 * @param string $login        Login name.
 * @return WP_User
 */
function rytkoset_test_register_verified_user( int $id, string $email = '', string $display_name = '', string $login = '' ): WP_User {
	$user = rytkoset_test_register_user( $id, $email, $display_name, $login );

	update_user_meta( $id, 'rytkoset_verified_email', strtolower( $email ) );

	return $user;
}

/**
 * Registers a stub WP_Post in the test registry.
 *
 * @param int    $id     Post ID.
 * @param string $type   Post type.
 * @param string $title  Post title.
 * @param int    $parent Parent post ID.
 * @return WP_Post
 */
function rytkoset_test_register_post( int $id, string $type = 'post', string $title = '', int $parent = 0, int $menu_order = 0 ): WP_Post {
	$post                                  = new WP_Post( $id, $type, $title, $parent, $menu_order );
	$GLOBALS['rytkoset_test_posts'][ $id ] = $post;

	return $post;
}

/**
 * Registers a stub WC_Product in the test registry (used by wc_get_product()).
 *
 * @param int                 $id     Product ID.
 * @param string              $status Product status (publish, draft, …).
 * @param string              $name   Product name.
 * @param array<string,mixed> $meta   Meta key => value map.
 * @return WC_Product
 */
function rytkoset_test_register_product( int $id, string $status = 'publish', string $name = '', array $meta = array() ): WC_Product {
	$product                                   = new WC_Product( $meta, $id, $status, $name );
	$GLOBALS['rytkoset_test_products'][ $id ] = $product;

	return $product;
}

// ---------------------------------------------------------------------------
// Minimal object stubs.
// ---------------------------------------------------------------------------

class WP_User {
	public int $ID;
	public string $user_email;
	public string $display_name;
	public string $user_login;

	/** @var string Registration time (UTC, mysql format); empty when a test does not need it. */
	public string $user_registered = '';

	public function __construct( int $id = 0, string $email = '', string $display_name = '', string $login = '' ) {
		$this->ID           = $id;
		$this->user_email   = $email;
		$this->display_name = $display_name;
		$this->user_login   = '' !== $login ? $login : 'user' . $id;
	}

	public function exists(): bool {
		return $this->ID > 0;
	}

	/** @var string[] Roles, for tests that add or remove a secondary role. */
	public array $roles = array();

	public function add_role( $role ): void {
		if ( ! in_array( $role, $this->roles, true ) ) {
			$this->roles[] = (string) $role;
		}
	}

	public function remove_role( $role ): void {
		$this->roles = array_values( array_diff( $this->roles, array( (string) $role ) ) );
	}
}

class WP_Post {
	public int $ID;
	public string $post_type;
	public string $post_title;
	public string $post_date = '1970-01-01 00:00:00';
	public string $post_date_gmt = '1970-01-01 00:00:00';
	public int $post_parent;
	public int $menu_order;
	public string $post_excerpt = '';
	public string $post_name    = '';
	public int $post_author     = 0;
	public string $post_status  = 'publish';
	public string $post_content = '';
	public string $post_password = '';

	public function __construct( int $id = 0, string $type = 'post', string $title = '', int $parent = 0, int $menu_order = 0 ) {
		$this->ID          = $id;
		$this->post_type   = $type;
		$this->post_title  = $title;
		$this->post_parent = $parent;
		$this->menu_order  = $menu_order;
	}
}

class WC_Product {
	/** @var array<string,mixed> */
	private array $meta;
	private int $id;
	private string $status;
	private string $name;

	/**
	 * @param array<string,mixed> $meta   Meta key => value map.
	 * @param int                 $id     Product ID.
	 * @param string              $status Product status.
	 * @param string              $name   Product name.
	 */
	public function __construct( array $meta = array(), int $id = 0, string $status = 'publish', string $name = '' ) {
		$this->meta   = $meta;
		$this->id     = $id;
		$this->status = $status;
		$this->name   = $name;
	}

	public function get_meta( string $key, bool $single = true ) {
		return $this->meta[ $key ] ?? '';
	}

	public function meta_exists( string $key ): bool {
		return array_key_exists( $key, $this->meta );
	}

	public function get_id(): int {
		return $this->id;
	}

	public function get_status(): string {
		return $this->status;
	}

	public function set_status( string $status ): void {
		$this->status = $status;
	}

	public function update_meta_data( string $key, $value ): void {
		$this->meta[ $key ] = $value;
	}

	public function delete_meta_data( string $key ): void {
		unset( $this->meta[ $key ] );
	}

	public function get_name(): string {
		return $this->name;
	}

	public function get_sku(): string {
		return (string) ( $this->meta['_sku'] ?? '' );
	}

	public function get_price(): string {
		return (string) ( $this->meta['_price'] ?? '' );
	}

	public function get_catalog_visibility(): string {
		return (string) ( $this->meta['_catalog_visibility'] ?? 'visible' );
	}

	public function set_catalog_visibility( string $visibility ): void {
		$this->meta['_catalog_visibility'] = $visibility;
	}

	public function is_purchasable(): bool {
		return (bool) ( $this->meta['_is_purchasable'] ?? true );
	}

	public function is_type( string $type ): bool {
		return $type === ( $this->meta['_type'] ?? 'simple' );
	}

	public function backorders_allowed(): bool {
		return (bool) ( $this->meta['_backorders_allowed'] ?? false );
	}

	public function is_in_stock(): bool {
		return (bool) ( $this->meta['_is_in_stock'] ?? true );
	}

	public function managing_stock(): bool {
		return 'yes' === ( $this->meta['_manage_stock'] ?? 'no' );
	}

	public function get_stock_quantity(): ?int {
		$stock = $this->meta['_stock'] ?? null;

		return null === $stock ? null : (int) $stock;
	}

	public function get_attribute( string $name ): string {
		return (string) ( $this->meta[ $name ] ?? '' );
	}

	public function get_parent_id(): int {
		return (int) ( $this->meta['_parent_id'] ?? 0 );
	}

	public function is_virtual(): bool {
		return 'yes' === ( $this->meta['_virtual'] ?? 'no' );
	}

	public function set_virtual( bool $virtual ): void {
		$this->meta['_virtual'] = $virtual ? 'yes' : 'no';
	}

	public function set_sold_individually( bool $sold_individually ): void {
		$this->meta['_sold_individually'] = $sold_individually ? 'yes' : 'no';
	}

	public function is_sold_individually(): bool {
		return 'yes' === ( $this->meta['_sold_individually'] ?? 'no' );
	}

	public function needs_shipping(): bool {
		return ! $this->is_virtual();
	}
}

/**
 * Minimal stand-in for WC_Product_Variable.
 *
 * Only get_variation_price() is modelled; the theme uses it to read the lowest ticket price of a
 * variable event product. Variation prices come from the _variation_prices meta array.
 */
class WC_Product_Variable extends WC_Product {

	/**
	 * @param string $min_or_max Which end of the variation price range to return.
	 * @return string
	 */
	public function get_variation_price( string $min_or_max = 'min' ): string {
		$prices = $this->get_meta( '_variation_prices' );

		if ( ! is_array( $prices ) || array() === $prices ) {
			return '';
		}

		sort( $prices, SORT_NUMERIC );

		return (string) ( 'min' === $min_or_max ? reset( $prices ) : end( $prices ) );
	}
}

/**
 * Registers a stub WC_Product_Variable in the test registry (used by wc_get_product()).
 *
 * @param int                 $id     Product ID.
 * @param string              $status Product status (publish, draft, …).
 * @param string              $name   Product name.
 * @param array<string,mixed> $meta   Meta key => value map, incl. _variation_prices.
 * @return WC_Product_Variable
 */
function rytkoset_test_register_variable_product( int $id, string $status = 'publish', string $name = '', array $meta = array() ): WC_Product_Variable {
	$product                                  = new WC_Product_Variable( $meta, $id, $status, $name );
	$GLOBALS['rytkoset_test_products'][ $id ] = $product;

	return $product;
}

class Rytkoset_Test_Cart {
	/** @var array<int,array<string,mixed>> */
	public array $items = array();

	/** @return array<int,array<string,mixed>> */
	public function get_cart(): array {
		return $this->items;
	}

	public function remove_cart_item( $key ): void {
		unset( $this->items[ $key ] );
	}
}
class_alias( Rytkoset_Test_Cart::class, 'WC_Cart' );

class WC_Discounts {
	public function __construct( private object $discounted ) {}

	public function get_object(): object {
		return $this->discounted;
	}
}

class Rytkoset_Test_WC {
	public ?Rytkoset_Test_Cart $cart = null;
	public ?object $session = null;
}

class WC_Admin_Meta_Boxes {
	/** @var string[] */
	public static array $errors = array();

	public static function add_error( $text ): void {
		self::$errors[] = (string) $text;
	}
}

/**
 * Minimal stand-in for a WooCommerce order line item (WC_Order_Item_Product).
 */
class Rytkoset_Test_Order_Item {
	private WC_Product $product;
	private string $name;
	private int $quantity;
	private array $meta = array();

	public function __construct( WC_Product $product, string $name = 'Jäsenmaksu', int $quantity = 1 ) {
		$this->product  = $product;
		$this->name     = $name;
		$this->quantity = $quantity;
	}

	public function get_meta( string $key, bool $single = true ) {
		return $this->meta[ $key ] ?? '';
	}

	public function update_meta_data( string $key, $value ): void {
		$this->meta[ $key ] = $value;
	}

	public function save(): int {
		return 1;
	}

	public function get_id(): int {
		return 0;
	}

	public function get_product_id(): int {
		return $this->product->get_parent_id() ?: $this->product->get_id();
	}

	public function get_variation_id(): int {
		return $this->product->get_parent_id() ? $this->product->get_id() : 0;
	}

	public function get_product(): WC_Product {
		return $this->product;
	}

	public function get_name(): string {
		return $this->name;
	}

	public function get_quantity(): int {
		return $this->quantity;
	}
}
class_alias( Rytkoset_Test_Order_Item::class, 'WC_Order_Item_Product' );

class WC_Coupon {
	/** @var array<string,mixed> */
	private array $meta;

	/**
	 * @param array<string,mixed> $meta Meta key => value map.
	 */
	public function __construct( array $meta = array() ) {
		$this->meta = $meta;
	}

	public function get_meta( string $key, bool $single = true ) {
		return $this->meta[ $key ] ?? '';
	}
}

class WC_Order {
	/** @var array<string,mixed> */
	public array $meta = array();
	public int $user_id = 0;
	public int $id = 0;
	public string $status = 'pending';
	public ?DateTimeImmutable $date_created = null;
	public string $order_number = '';
	public string $billing_email = '';
	public string $billing_first_name = '';
	public string $billing_last_name = '';
	public string $billing_phone = '';
	public string $customer_note = '';
	public string $order_key = '';
	public string $payment_method = '';
	public string $payment_method_title = '';
	public string $edit_order_url = '';
	public bool $payment_needed = false;
	public string $checkout_payment_url = '';
	/** @var Rytkoset_Test_Order_Item[] */
	public array $items = array();
	/** @var string[] */
	public array $notes = array();
	public int $save_count = 0;

	public function get_id(): int {
		return $this->id;
	}

	public function get_order_number(): string {
		return '' !== $this->order_number ? $this->order_number : (string) $this->id;
	}

	public function get_status(): string {
		return $this->status;
	}

	public function get_date_created(): ?DateTimeImmutable {
		return $this->date_created;
	}

	public function get_meta( string $key, bool $single = true ) {
		return $this->meta[ $key ] ?? '';
	}

	public function update_meta_data( string $key, $value ): void {
		$this->meta[ $key ] = $value;
	}

	public function save_meta_data(): void {
		++$this->save_count;
	}

	public function get_user_id(): int {
		return $this->user_id;
	}

	public function get_billing_email(): string {
		return $this->billing_email;
	}

	public function get_billing_first_name(): string {
		return $this->billing_first_name;
	}

	public function get_billing_last_name(): string {
		return $this->billing_last_name;
	}

	public function get_billing_phone(): string {
		return $this->billing_phone;
	}

	public function get_customer_note( string $context = 'view' ): string {
		return 'view' === $context
			? (string) apply_filters( 'woocommerce_order_get_customer_note', $this->customer_note, $this )
			: $this->customer_note;
	}

	public function get_formatted_billing_full_name(): string {
		return trim( $this->billing_first_name . ' ' . $this->billing_last_name );
	}

	public function get_order_key(): string {
		return '' !== $this->order_key ? $this->order_key : 'wc_order_' . $this->id;
	}

	public function get_formatted_order_total(): string {
		return '10,00 €';
	}

	public function get_edit_order_url(): string {
		return '' !== $this->edit_order_url
			? $this->edit_order_url
			: 'https://rytkoset.test/wp-admin/post.php?post=' . $this->id . '&action=edit';
	}

	public function get_payment_method(): string {
		return $this->payment_method;
	}

	public function get_payment_method_title(): string {
		return $this->payment_method_title;
	}

	public function needs_payment(): bool {
		return $this->payment_needed;
	}

	public function get_checkout_payment_url( bool $on_checkout = false ): string {
		if ( '' !== $this->checkout_payment_url ) {
			return $this->checkout_payment_url;
		}

		return home_url( '/kassa/order-pay/' . $this->id . '/?pay_for_order=true&key=wc_order_' . $this->id );
	}

	/** @return Rytkoset_Test_Order_Item[] */
	public function get_items(): array {
		return $this->items;
	}

	public function add_order_note( string $note, bool $is_customer_note = false ): void {
		$this->notes[] = $note;
	}

	public function meta_exists( string $key ): bool {
		return array_key_exists( $key, $this->meta );
	}

	public function delete_meta_data( string $key ): void {
		unset( $this->meta[ $key ] );
	}

	/** When true, save() throws like a failing data store. */
	public bool $fail_save = false;

	public function save(): void {
		if ( $this->fail_save ) {
			throw new Exception( 'Order could not be saved.' );
		}

		++$this->save_count;
	}

	public function update_status( string $new_status, string $note = '', bool $manual = false ): void {
		$this->status = $new_status;

		if ( '' !== $note ) {
			$this->add_order_note( $note, false );
		}
	}
}

/**
 * Minimal WP_Error stand-in covering the methods the security login/registration filters use.
 */
class WP_Error {
	/** @var array<string,string[]> */
	private array $errors = array();
	/** @var array<string,mixed> */
	private array $error_data = array();

	public function __construct( string $code = '', string $message = '', $data = '' ) {
		if ( '' !== $code ) {
			$this->add( $code, $message );

			if ( '' !== $data ) {
				$this->add_data( $data, $code );
			}
		}
	}

	public function add( string $code, string $message = '' ): void {
		$this->errors[ $code ][] = $message;
	}

	public function remove( string $code ): void {
		unset( $this->errors[ $code ] );
	}

	/** @return string[] */
	public function get_error_codes(): array {
		return array_keys( $this->errors );
	}

	/**
	 * @param string $code Optional error code; when given, returns only that code's messages.
	 * @return string[]
	 */
	public function get_error_messages( string $code = '' ): array {
		if ( '' !== $code ) {
			return $this->errors[ $code ] ?? array();
		}

		return $this->errors ? array_merge( ...array_values( $this->errors ) ) : array();
	}

	public function get_error_message( string $code = '' ): string {
		$messages = $this->get_error_messages( $code );

		return $messages[0] ?? '';
	}

	public function get_error_code(): string {
		$codes = $this->get_error_codes();

		return $codes[0] ?? '';
	}

	public function add_data( $data, string $code = '' ): void {
		$code = '' !== $code ? $code : $this->get_error_code();

		if ( '' !== $code ) {
			$this->error_data[ $code ] = $data;
		}
	}

	public function get_error_data( string $code = '' ) {
		$code = '' !== $code ? $code : $this->get_error_code();

		return $this->error_data[ $code ] ?? null;
	}
}

/** Minimal REST request stand-in for chat handler integration tests. */
class WP_REST_Request {
	public function __construct( private string $method = 'GET', private string $route = '' ) {}

	public function get_method(): string {
		return $this->method;
	}

	public function get_route(): string {
		return $this->route;
	}

	/** @var array<string,mixed> */
	private array $params = array();
	/** @var array<string,string> */
	private array $headers = array();

	public function set_param( string $key, $value ): void {
		$this->params[ $key ] = $value;
	}

	public function get_param( string $key ) {
		return $this->params[ $key ] ?? null;
	}

	public function set_header( string $key, string $value ): void {
		$this->headers[ strtolower( $key ) ] = $value;
	}

	public function get_header( string $key ): string {
		return $this->headers[ strtolower( $key ) ] ?? '';
	}
}

/** Minimal REST response stand-in for chat handler integration tests. */
class WP_REST_Response {
	private $data;
	private int $status;

	public function __construct( $data = null, int $status = 200 ) {
		$this->data   = $data;
		$this->status = $status;
	}

	public function get_data() {
		return $this->data;
	}

	public function get_status(): int {
		return $this->status;
	}
}

/**
 * Raised by wp_safe_redirect() so tests can exercise handlers that call exit.
 */
class Rytkoset_Test_Redirect_Exception extends RuntimeException {
	public string $location;
	public int $status;

	public function __construct( string $location, int $status = 302 ) {
		parent::__construct( $location, $status );

		$this->location = $location;
		$this->status   = $status;
	}
}

/**
 * Minimal WP_Role stand-in for the event-role capability helpers.
 */
class WP_Role {
	public string $name;
	/** @var array<string,bool> */
	public array $capabilities;

	/**
	 * @param string              $name         Role slug.
	 * @param array<string,bool> $capabilities Capability => granted map.
	 */
	public function __construct( string $name, array $capabilities = array() ) {
		$this->name         = $name;
		$this->capabilities = $capabilities;
	}

	public function has_cap( string $cap ): bool {
		return ! empty( $this->capabilities[ $cap ] );
	}
}

class Rytkoset_Test_WPDB {
	public string $prefix = 'wp_';
	public string $users = 'wp_users';
	public string $posts = 'wp_posts';
	public string $options = 'wp_options';
	public string $last_query = '';
	public string $last_error = '';
	/** @var array<int,mixed> */
	public array $last_prepare_args = array();
	public $get_var_result = null;
	public $get_row_result = null;
	public $get_col_result = array();
	public $get_results_result = array();
	/** @var array<int,array<string,mixed>> */
	public array $updates = array();

	public function reset(): void {
		$this->last_query        = '';
		$this->last_error        = '';
		$this->last_prepare_args = array();
		$this->get_var_result    = null;
		$this->get_row_result    = null;
		$this->get_col_result    = array();
		$this->get_results_result = array();
		$this->updates           = array();
	}

	public function prepare( string $query, ...$args ): string {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}

		$this->last_prepare_args = $args;

		foreach ( $args as $arg ) {
			$replacement = is_int( $arg ) || is_float( $arg )
				? (string) $arg
				: "'" . addslashes( (string) $arg ) . "'";
			$query       = (string) preg_replace( '/%d|%s/', $replacement, $query, 1 );
		}

		return $query;
	}

	public function get_var( string $query = '' ) {
		$this->last_query = $query;

		return $this->get_var_result;
	}

	public function get_row( string $query = '' ) {
		$this->last_query = $query;

		return $this->get_row_result;
	}

	public function get_col( string $query = '' ) {
		$this->last_query = $query;

		return $this->get_col_result;
	}

	public function get_results( string $query = '' ) {
		$this->last_query = $query;

		return $this->get_results_result;
	}

	/**
	 * @param array<string,mixed> $data
	 * @param array<string,mixed> $where
	 */
	/**
	 * Emulates the atomic lock statements the theme runs against the options table:
	 * `INSERT IGNORE` (fails when the row exists) and the compare-and-swap `UPDATE` / `DELETE`.
	 */
	public function query( string $query ) {
		$this->last_query = $query;
		$args             = array_map( 'strval', $this->last_prepare_args );

		if ( false !== strpos( $query, 'INSERT IGNORE' ) && 2 === count( $args ) ) {
			if ( array_key_exists( $args[0], $GLOBALS['rytkoset_test_options'] ) ) {
				return 0;
			}

			$GLOBALS['rytkoset_test_options'][ $args[0] ] = $args[1];

			return 1;
		}

		if ( 0 === strpos( $query, 'UPDATE' ) && 3 === count( $args ) ) {
			if ( (string) ( $GLOBALS['rytkoset_test_options'][ $args[1] ] ?? '' ) !== $args[2] ) {
				return 0;
			}

			$GLOBALS['rytkoset_test_options'][ $args[1] ] = $args[0];

			return 1;
		}

		if ( 0 === strpos( $query, 'DELETE' ) && 2 === count( $args ) ) {
			if ( (string) ( $GLOBALS['rytkoset_test_options'][ $args[0] ] ?? '' ) !== $args[1] ) {
				return 0;
			}

			unset( $GLOBALS['rytkoset_test_options'][ $args[0] ] );

			return 1;
		}

		return 0;
	}

	public function esc_like( string $text ): string {
		return addcslashes( $text, '_%\\' );
	}

	public function update( string $table, array $data, array $where, array $format = array(), array $where_format = array() ): int {
		$this->updates[] = array(
			'table' => $table,
			'data'  => $data,
			'where' => $where,
		);

		return 1;
	}
}

$GLOBALS['wpdb'] = new Rytkoset_Test_WPDB();

// ---------------------------------------------------------------------------
// WordPress function stubs.
// ---------------------------------------------------------------------------

if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
	define( 'MINUTE_IN_SECONDS', 60 );
}
if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 3600 );
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}

function _n( $single, $plural, $number, $domain = 'default' ) {
	return 1 === (int) $number ? $single : $plural;
}

function __( $text, $domain = 'default' ) {
	return $text;
}

function esc_html__( $text, $domain = 'default' ) {
	return esc_html( __( $text, $domain ) );
}

function esc_attr__( $text, $domain = 'default' ) {
	return esc_attr( __( $text, $domain ) );
}

function esc_html_e( $text, $domain = 'default' ): void {
	echo esc_html__( $text, $domain ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Test bootstrap escaping helper.
}

function esc_attr_e( $text, $domain = 'default' ): void {
	echo esc_attr__( $text, $domain ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Test bootstrap escaping helper.
}

function is_wp_error( $thing ): bool {
	return $thing instanceof WP_Error;
}

function wp_remote_post( $url, $args = array() ) {
	$GLOBALS['rytkoset_test_http_requests'][] = array(
		'url'  => (string) $url,
		'args' => $args,
	);

	if ( empty( $GLOBALS['rytkoset_test_http_responses'] ) ) {
		return new WP_Error( 'http_response_missing', 'No queued HTTP response.' );
	}

	return array_shift( $GLOBALS['rytkoset_test_http_responses'] );
}

function wp_remote_retrieve_response_code( $response ): int {
	return is_array( $response ) ? (int) ( $response['response']['code'] ?? 0 ) : 0;
}

function wp_remote_retrieve_body( $response ): string {
	return is_array( $response ) ? (string) ( $response['body'] ?? '' ) : '';
}

function wp_json_encode( $value, $flags = 0, $depth = 512 ) {
	return json_encode( $value, (int) $flags, (int) $depth );
}

function sanitize_email( $email ) {
	$email = trim( (string) $email );

	return preg_replace( '/[^a-zA-Z0-9.!#$%&\'*+\/=?^_`{|}~@-]/', '', $email );
}

function wp_timezone(): DateTimeZone {
	return new DateTimeZone( 'Europe/Helsinki' );
}

function get_post_type( $post = null ) {
	$post = get_post( $post );

	return $post instanceof WP_Post ? $post->post_type : false;
}

function has_term( $term, $taxonomy, $post = null ): bool {
	$post_id = $post instanceof WP_Post ? $post->ID : (int) $post;
	$terms   = $GLOBALS['rytkoset_test_object_terms'][ $post_id ][ (string) $taxonomy ] ?? array();

	return in_array( (string) $term, $terms, true );
}

function get_post_status( $post = null ) {
	$post = get_post( $post );

	return $post instanceof WP_Post ? $post->post_status : false;
}

function esc_url_raw( $url ) {
	return $url;
}

function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES );
}

function esc_attr( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES );
}

function esc_url( $url ) {
	return (string) $url;
}

// Rendering-only stand-in; this is not a sanitizer security test.
function wp_kses( $data, $allowed_html, $allowed_protocols = array() ) {
	return strip_tags( (string) $data, array_keys( $allowed_html ) );
}

function wp_kses_post( $data ) {
	return (string) $data;
}

function sanitize_key( $key ) {
	$key = strtolower( (string) $key );

	return preg_replace( '/[^a-z0-9_\-]/', '', $key );
}

/**
 * Simplified slug sanitizer: lower-cased ASCII words joined by hyphens.
 */
function sanitize_title( $title, $fallback_title = '', $context = 'save' ) {
	$slug = strtr( mb_strtolower( (string) $title ), array( 'ä' => 'a', 'ö' => 'o', 'å' => 'a' ) );
	$slug = trim( (string) preg_replace( '/[^a-z0-9_]+/', '-', $slug ), '-' );

	return '' === $slug ? (string) $fallback_title : $slug;
}

function clean_post_cache( $post ): void {
}

function sanitize_text_field( $str ) {
	$str = (string) $str;
	$str = wp_strip_all_tags_simple( $str );
	$str = preg_replace( '/[\r\n\t ]+/', ' ', $str );

	return trim( $str );
}

function sanitize_textarea_field( $str ) {
	$str = (string) $str;
	$str = wp_strip_all_tags_simple( $str );
	$str = preg_replace( "/\r\n|\r/", "\n", $str );
	$str = preg_replace( "/[ \t]+/", ' ', $str );

	return trim( $str );
}

function wp_strip_all_tags_simple( string $str ): string {
	return trim( strip_tags( $str ) );
}

function absint( $value ) {
	return abs( (int) $value );
}

function wp_unslash( $value ) {
	if ( is_array( $value ) ) {
		return array_map( 'wp_unslash', $value );
	}

	return stripslashes( (string) $value );
}

function is_email( $email ) {
	return filter_var( (string) $email, FILTER_VALIDATE_EMAIL ) ? $email : false;
}

function current_datetime(): DateTimeImmutable {
	// Matches WordPress: current_datetime() is anchored to the site timezone (wp_timezone()),
	// the same zone the event deadline cutoff is built in, so boundary comparisons line up.
	return new DateTimeImmutable( (string) $GLOBALS['rytkoset_test_now'], wp_timezone() );
}

function current_time( $type = 'mysql' ) {
	$now = current_datetime();

	if ( 'timestamp' === $type || 'U' === $type ) {
		return $now->getTimestamp();
	}

	return $now->format( 'Y-m-d H:i:s' );
}

function wp_is_post_revision( $post ) {
	return false;
}

function wp_verify_nonce( $nonce, $action = -1 ) {
	return hash_equals( (string) $action, (string) $nonce ) ? 1 : false;
}

function wp_create_nonce( $action = -1 ) {
	return (string) $action;
}

function wp_nonce_field( $action = -1, $name = '_wpnonce', $referer = true, $display = true ) {
	$field = '<input type="hidden" name="' . esc_html( (string) $name ) . '" value="' . esc_html( wp_create_nonce( $action ) ) . '" />';

	if ( $display ) {
		echo $field; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Test bootstrap HTML helper.
	}

	return $field;
}

function get_current_user_id(): int {
	return (int) $GLOBALS['rytkoset_test_current_user'];
}

function is_user_logged_in(): bool {
	return get_current_user_id() > 0;
}

function wp_get_current_user(): WP_User {
	$user = get_userdata( get_current_user_id() );

	return $user instanceof WP_User ? $user : new WP_User();
}

function get_user_meta( $user_id, $key = '', $single = false ) {
	$value = $GLOBALS['rytkoset_test_user_meta'][ (int) $user_id ][ $key ] ?? null;

	if ( $single ) {
		return null === $value ? '' : $value;
	}

	return null === $value ? array() : array( $value );
}

function update_user_meta( $user_id, $key, $value ): bool {
	$GLOBALS['rytkoset_test_user_meta'][ (int) $user_id ][ $key ] = $value;

	return true;
}

function delete_user_meta( $user_id, $key ): bool {
	unset( $GLOBALS['rytkoset_test_user_meta'][ (int) $user_id ][ $key ] );

	return true;
}

function get_userdata( $user_id ) {
	return $GLOBALS['rytkoset_test_users'][ (int) $user_id ] ?? false;
}

function get_user_by( $field, $value ) {
	if ( 'email' === $field ) {
		foreach ( $GLOBALS['rytkoset_test_users'] as $user ) {
			if ( $user->user_email === $value ) {
				return $user;
			}
		}
	}

	if ( 'id' === $field || 'ID' === $field ) {
		return get_userdata( (int) $value );
	}

	return false;
}

function get_users( $args = array() ): array {
	$users = array_values( $GLOBALS['rytkoset_test_users'] );

	if ( isset( $args['meta_key'] ) ) {
		$meta_key     = (string) $args['meta_key'];
		$meta_value   = isset( $args['meta_value'] ) ? (string) $args['meta_value'] : '';
		$meta_compare = isset( $args['meta_compare'] ) ? strtoupper( (string) $args['meta_compare'] ) : '=';
		$users        = array_values(
			array_filter(
				$users,
				static function ( WP_User $user ) use ( $meta_key, $meta_value, $meta_compare ): bool {
					$value = get_user_meta( $user->ID, $meta_key, true );

					if ( 'LIKE' === $meta_compare ) {
						return str_contains( serialize( $value ), $meta_value );
					}

					return (string) $value === $meta_value;
				}
			)
		);
	}

	usort( $users, static fn( WP_User $a, WP_User $b ): int => $a->ID <=> $b->ID );

	if ( isset( $args['number'] ) && (int) $args['number'] > 0 ) {
		$users = array_slice( $users, 0, (int) $args['number'] );
	}

	if ( 'ids' === ( $args['fields'] ?? '' ) ) {
		return array_map( static fn( WP_User $user ): int => $user->ID, $users );
	}

	return $users;
}

function get_post( $post = null ) {
	if ( $post instanceof WP_Post ) {
		return $post;
	}

	if ( null === $post ) {
		$post = (int) $GLOBALS['rytkoset_test_current_post'];
	}

	return $GLOBALS['rytkoset_test_posts'][ (int) $post ] ?? null;
}

function get_the_ID() {
	return (int) $GLOBALS['rytkoset_test_current_post'];
}

function get_page_by_path( $page_path, $output = 'OBJECT', $post_type = 'page' ) {
	$page_path  = trim( (string) $page_path, '/' );
	$post_types = (array) $post_type;

	foreach ( $GLOBALS['rytkoset_test_posts'] as $post ) {
		if ( ! $post instanceof WP_Post || ! in_array( $post->post_type, $post_types, true ) ) {
			continue;
		}

		$segments = array();
		$current  = $post;
		$seen     = array();

		while ( $current instanceof WP_Post && ! isset( $seen[ $current->ID ] ) ) {
			$seen[ $current->ID ] = true;
			array_unshift( $segments, (string) $current->post_name );

			$current = $current->post_parent > 0
				? ( $GLOBALS['rytkoset_test_posts'][ $current->post_parent ] ?? null )
				: null;
		}

		if ( $page_path === implode( '/', $segments ) ) {
			return $post;
		}
	}

	return null;
}

function get_the_title( $post = 0 ) {
	$id = $post instanceof WP_Post ? $post->ID : (int) $post;

	return isset( $GLOBALS['rytkoset_test_posts'][ $id ] )
		? $GLOBALS['rytkoset_test_posts'][ $id ]->post_title
		: '';
}

function get_the_time( $format = '', $post = null ) {
	return wp_date( '' === $format ? get_option( 'time_format' ) : $format, current_datetime()->getTimestamp() );
}

function get_the_date( $format = '', $post = null ) {
	$format = '' === $format ? get_option( 'date_format' ) : $format;

	return wp_date( $format, current_datetime()->getTimestamp() );
}

function get_permalink( $post_id ) {
	$post_id = (int) ( $post_id instanceof WP_Post ? $post_id->ID : $post_id );

	if ( ! empty( $GLOBALS['rytkoset_test_permalink_failures'][ $post_id ] ) ) {
		return false;
	}

	return 'https://rytkoset.test/?p=' . $post_id;
}

function get_post_type_archive_link( $post_type ) {
	return 'https://rytkoset.test/' . (string) $post_type . '/';
}

function get_edit_post_link( $post = 0, $context = 'display' ) {
	$id = $post instanceof WP_Post ? $post->ID : (int) $post;

	return 'https://rytkoset.test/wp-admin/post.php?post=' . $id . '&action=edit';
}

function get_bloginfo( $show = '' ) {
	return 'Rytkösten sukuseura ry';
}

function wp_specialchars_decode( $text, $quote_style = ENT_QUOTES ) {
	return html_entity_decode( (string) $text, $quote_style );
}

function wp_mail( $to, $subject, $message, $headers = '', $attachments = array() ) {
	// Mirrors core's short-circuit filter; tests also use it to act in the middle of a send run.
	$pre = apply_filters( 'pre_wp_mail', null, compact( 'to', 'subject', 'message', 'headers', 'attachments' ) );

	if ( null !== $pre ) {
		return (bool) $pre;
	}

	$GLOBALS['rytkoset_test_mails'][] = array(
		'to'      => $to,
		'subject' => $subject,
		'message' => $message,
		'headers' => $headers,
	);

	return true;
}

function __return_zero(): int {
	return 0;
}

function wp_hash( $data, $scheme = 'auth', $algo = 'md5' ): string {
	return hash_hmac( $algo, (string) $data, 'rytkoset-test-salt-' . $scheme );
}

function wp_cache_delete( $key, $group = '' ): bool {
	return true;
}

function get_transient( $transient ) {
	return $GLOBALS['rytkoset_test_transients'][ (string) $transient ] ?? false;
}

function set_transient( $transient, $value, $expiration = 0 ): bool {
	if ( in_array( (string) $transient, $GLOBALS['rytkoset_test_option_write_failures'], true ) ) {
		return false;
	}

	$GLOBALS['rytkoset_test_transients'][ (string) $transient ] = $value;

	return true;
}

function delete_transient( $transient ): bool {
	unset( $GLOBALS['rytkoset_test_transients'][ (string) $transient ] );

	return true;
}

function wp_next_scheduled( $hook ) {
	return $GLOBALS['rytkoset_test_cron_events'][ (string) $hook ] ?? false;
}

function wp_schedule_event( $timestamp, $recurrence, $hook, $args = array(), $wp_error = false ) {
	$GLOBALS['rytkoset_test_cron_events'][ (string) $hook ] = (int) $timestamp;

	return true;
}

function wp_schedule_single_event( $timestamp, $hook, $args = array(), $wp_error = false ) {
	$GLOBALS['rytkoset_test_cron_events'][ (string) $hook ] = (int) $timestamp;

	return true;
}

function wp_clear_scheduled_hook( $hook, $args = array(), $wp_error = false ) {
	unset( $GLOBALS['rytkoset_test_cron_events'][ (string) $hook ] );

	return 1;
}

function update_meta_cache( $meta_type, $object_ids ) {
	return true;
}

function wp_add_dashboard_widget( $widget_id, $widget_name, $callback, $control_callback = null, $callback_args = null, $context = 'normal', $priority = 'core' ): void {
	$GLOBALS['rytkoset_test_dashboard_widgets'][ (string) $widget_id ] = $callback;
}

function untrailingslashit( $value ) {
	return rtrim( (string) $value, '/\\' );
}

function username_exists( $username ) {
	foreach ( $GLOBALS['rytkoset_test_users'] as $user ) {
		if ( $user->user_login === (string) $username ) {
			return $user->ID;
		}
	}

	return false;
}

function wp_rand( $min = 0, $max = 0 ) {
	return null !== ( $GLOBALS['rytkoset_test_wp_rand'] ?? null ) ? (int) array_shift( $GLOBALS['rytkoset_test_wp_rand'] ) : random_int( (int) $min, (int) $max );
}

function wp_print_inline_script_tag( $data, $attributes = array() ): void {
	echo '<script>' . $data . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Test bootstrap.
}

function remove_meta_box( $id, $screen, $context ): void {
	$GLOBALS['rytkoset_test_removed_meta_boxes'][] = (string) $screen . ':' . (string) $context . ':' . (string) $id;
}

function number_format_i18n( $number, $decimals = 0 ): string {
	return number_format( (float) $number, (int) $decimals, ',', ' ' );
}

function wp_safe_redirect( $location, $status = 302, $x_redirect_by = 'WordPress' ) {
	$redirect = array(
		'location' => (string) $location,
		'status'   => (int) $status,
	);

	$GLOBALS['rytkoset_test_redirects'][] = $redirect;

	throw new Rytkoset_Test_Redirect_Exception( $redirect['location'], $redirect['status'] );
}

// Minimal real hook system: add_filter()/add_action() register callbacks at module load and
// apply_filters()/do_action() run them in priority order. This lets the access gate exercise the
// #420 manual-grant + #201 purchase callbacks that both hook
// 'rytkoset_theme_user_has_purchased_digital_magazine'. accepted_args is ignored — PHP tolerates
// extra positional arguments — so all hook args are forwarded to every callback.
function add_filter( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['rytkoset_test_hooks'][ $tag ][] = array( (int) $priority, $callback );

	return true;
}

function add_action( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
	return add_filter( $tag, $callback, $priority, $accepted_args );
}

function remove_filter( $tag, $callback, $priority = 10 ) {
	if ( empty( $GLOBALS['rytkoset_test_hooks'][ $tag ] ) ) {
		return false;
	}

	foreach ( $GLOBALS['rytkoset_test_hooks'][ $tag ] as $index => $hook ) {
		if ( (int) $priority === $hook[0] && $callback === $hook[1] ) {
			unset( $GLOBALS['rytkoset_test_hooks'][ $tag ][ $index ] );

			return true;
		}
	}

	return false;
}

function remove_action( $tag, $callback, $priority = 10 ) {
	return remove_filter( $tag, $callback, $priority );
}

function apply_filters( $tag, $value, ...$args ) {
	if ( empty( $GLOBALS['rytkoset_test_hooks'][ $tag ] ) ) {
		return $value;
	}

	$hooks = $GLOBALS['rytkoset_test_hooks'][ $tag ];
	usort( $hooks, static fn( $a, $b ) => $a[0] <=> $b[0] );

	foreach ( $hooks as $hook ) {
		$value = call_user_func( $hook[1], $value, ...$args );
	}

	return $value;
}

function do_action( $tag, ...$args ) {
	if ( empty( $GLOBALS['rytkoset_test_hooks'][ $tag ] ) ) {
		return;
	}

	$hooks = $GLOBALS['rytkoset_test_hooks'][ $tag ];
	usort( $hooks, static fn( $a, $b ) => $a[0] <=> $b[0] );

	foreach ( $hooks as $hook ) {
		call_user_func( $hook[1], ...$args );
	}
}

// Reported as "never fired" so module load takes the deferred add_action() path.
function did_action( $hook_name ) {
	return 0;
}

// ---------------------------------------------------------------------------
// Theme dependencies provided by modules we do not load (functions.php, digital-magazines.php).
// ---------------------------------------------------------------------------

// Note: rytkoset_theme_get_contact_email() is provided by the real inc/customizer-contact.php
// (loaded via functions.php below); get_theme_mod() returns the test contact email for it.

// ---------------------------------------------------------------------------
// Post meta store (used by the digital magazine and members-only-page logic).
// ---------------------------------------------------------------------------

function get_post_meta( $post_id, $key = '', $single = false ) {
	$value = $GLOBALS['rytkoset_test_post_meta'][ (int) $post_id ][ $key ] ?? null;

	if ( $single ) {
		return null === $value ? '' : $value;
	}

	return null === $value ? array() : array( $value );
}

function metadata_exists( $meta_type, $object_id, $meta_key ) {
	return 'post' === $meta_type && array_key_exists( $meta_key, $GLOBALS['rytkoset_test_post_meta'][ (int) $object_id ] ?? array() );
}

function update_post_meta( $post_id, $key, $value ): bool {
	if ( ! empty( $GLOBALS['rytkoset_test_meta_write_failures'][ (int) $post_id ][ $key ] ) ) {
		return false;
	}

	$GLOBALS['rytkoset_test_post_meta'][ (int) $post_id ][ $key ] = $value;

	return true;
}

function delete_post_meta( $post_id, $key ): bool {
	if ( ! empty( $GLOBALS['rytkoset_test_meta_write_failures'][ (int) $post_id ][ $key ] ) ) {
		return false;
	}

	unset( $GLOBALS['rytkoset_test_post_meta'][ (int) $post_id ][ $key ] );

	return true;
}

function wp_insert_post( $postarr, $wp_error = false ) {
	if ( ! is_array( $postarr ) || empty( $postarr['post_type'] ) ) {
		return $wp_error ? new WP_Error( 'invalid_post', 'Invalid post data.' ) : 0;
	}

	$post_id = isset( $postarr['ID'] ) ? absint( $postarr['ID'] ) : (int) $GLOBALS['rytkoset_test_next_post_id']++;
	$post    = rytkoset_test_register_post(
		$post_id,
		(string) $postarr['post_type'],
		(string) ( $postarr['post_title'] ?? '' ),
		absint( $postarr['post_parent'] ?? 0 ),
		absint( $postarr['menu_order'] ?? 0 )
	);

	if ( isset( $postarr['post_status'] ) ) {
		$post->post_status = (string) $postarr['post_status'];
	}

	// Mirrors core: a published post without an explicit slug gets one from its title.
	$post->post_name = isset( $postarr['post_name'] ) && '' !== (string) $postarr['post_name']
		? sanitize_title( (string) $postarr['post_name'] )
		: ( 'publish' === $post->post_status ? sanitize_title( $post->post_title ) : '' );

	foreach ( (array) ( $postarr['meta_input'] ?? array() ) as $meta_key => $meta_value ) {
		update_post_meta( $post_id, (string) $meta_key, $meta_value );
	}

	return $post_id;
}

/**
 * Updates an already-registered post in place. Only the fields the theme touches
 * (title, status) and any meta_input are applied.
 */
function wp_update_post( $postarr, $wp_error = false ) {
	$post_id = isset( $postarr['ID'] ) ? absint( $postarr['ID'] ) : 0;
	$post    = $GLOBALS['rytkoset_test_posts'][ $post_id ] ?? null;

	if ( $post_id <= 0 || ! $post instanceof WP_Post ) {
		return $wp_error ? new WP_Error( 'invalid_post', 'Invalid post ID.' ) : 0;
	}

	if ( array_key_exists( 'post_title', $postarr ) ) {
		$post->post_title = (string) $postarr['post_title'];
	}

	if ( array_key_exists( 'post_status', $postarr ) ) {
		$post->post_status = (string) $postarr['post_status'];
	}

	// Mirrors core: an existing slug is kept unless the update names a new one.
	if ( array_key_exists( 'post_name', $postarr ) ) {
		$post->post_name = sanitize_title( (string) $postarr['post_name'] );
	}

	foreach ( (array) ( $postarr['meta_input'] ?? array() ) as $meta_key => $meta_value ) {
		update_post_meta( $post_id, (string) $meta_key, $meta_value );
	}

	return $post_id;
}

/**
 * Resolves a post's parent ID. The explicit parent map wins (articles registered without a
 * WP_Post), otherwise the registered post's own post_parent is used.
 */
function wp_get_post_parent_id( $post = 0 ) {
	$id = $post instanceof WP_Post ? $post->ID : (int) $post;

	if ( isset( $GLOBALS['rytkoset_test_parent_map'][ $id ] ) ) {
		return (int) $GLOBALS['rytkoset_test_parent_map'][ $id ];
	}

	$registered = $GLOBALS['rytkoset_test_posts'][ $id ] ?? null;

	return $registered instanceof WP_Post ? (int) $registered->post_parent : 0;
}

/**
 * Capability check controlled by $GLOBALS['rytkoset_test_caps'] (defaults to denied).
 */
// Form attribute helpers with WordPress's own string comparison semantics.
function selected( $selected, $current = true, $display = true ) {
	$result = (string) $selected === (string) $current ? " selected='selected'" : '';
	if ( $display ) {
		echo $result; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed literal.
	}
	return $result;
}

function checked( $checked, $current = true, $display = true ) {
	$result = (string) $checked === (string) $current ? " checked='checked'" : '';
	if ( $display ) {
		echo $result; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed literal.
	}
	return $result;
}

// Post type object with the capabilities the theme checks; every type maps to core's post caps.
function get_post_type_object( $post_type ) {
	// Tests may give a post type its own create capability; default edit_posts.
	$create = $GLOBALS['rytkoset_test_post_type_create_caps'][ (string) $post_type ] ?? 'edit_posts';

	return (object) array(
		'name' => (string) $post_type,
		'cap'  => (object) array(
			'create_posts' => $create,
			'edit_posts'   => 'edit_posts',
		),
	);
}

function current_user_can( $capability, ...$args ) {
	// Optional per-object answer, e.g. "edit_post:123", for object-level checks.
	if ( isset( $args[0] ) && is_scalar( $args[0] ) ) {
		$object_key = $capability . ':' . $args[0];

		if ( isset( $GLOBALS['rytkoset_test_object_caps'][ $object_key ] ) ) {
			return (bool) $GLOBALS['rytkoset_test_object_caps'][ $object_key ];
		}
	}

	return ! empty( $GLOBALS['rytkoset_test_caps'][ $capability ] );
}

// ---------------------------------------------------------------------------
// WooCommerce product / purchase lookups.
// ---------------------------------------------------------------------------

function wc_get_product( $product_id ) {
	return $GLOBALS['rytkoset_test_products'][ (int) $product_id ] ?? false;
}

function wc_get_page_permalink( $page ) {
	if ( 'myaccount' === $page ) {
		return 'https://rytkoset.test/oma-tili/';
	}

	return 'https://rytkoset.test/' . trim( (string) $page, '/' ) . '/';
}

function WC(): Rytkoset_Test_WC {
	return $GLOBALS['rytkoset_test_wc'];
}

/**
 * Minimal wc_get_products(): supports status, category, catalog visibility,
 * limit, return format and name ordering.
 */
function wc_get_products( $args = array() ) {
	$products = array_values( $GLOBALS['rytkoset_test_products'] );
	$statuses = isset( $args['status'] ) ? (array) $args['status'] : array();

	if ( ! empty( $statuses ) ) {
		$products = array_values(
			array_filter(
				$products,
				static fn( WC_Product $product ): bool => in_array( $product->get_status(), $statuses, true )
			)
		);
	}

	if ( ! empty( $args['category'] ) ) {
		$categories = (array) $args['category'];
		$products   = array_values(
			array_filter(
				$products,
				static function ( WC_Product $product ) use ( $categories ): bool {
					$product_categories = $GLOBALS['rytkoset_test_object_terms'][ $product->get_id() ]['product_cat'] ?? array();

					return array() !== array_intersect( $categories, $product_categories );
				}
			)
		);
	}

	if ( 'catalog' === ( $args['visibility'] ?? '' ) ) {
		$products = array_values(
			array_filter(
				$products,
				static fn( WC_Product $product ): bool => ! in_array( $product->get_catalog_visibility(), array( 'hidden', 'search' ), true )
			)
		);
	}

	if ( 'name' === ( $args['orderby'] ?? '' ) ) {
		usort(
			$products,
			static fn( WC_Product $a, WC_Product $b ): int => strcmp( $a->get_name(), $b->get_name() )
		);
	}

	if ( isset( $args['limit'] ) && (int) $args['limit'] > 0 ) {
		$products = array_slice( $products, 0, (int) $args['limit'] );
	}

	if ( 'ids' === ( $args['return'] ?? '' ) ) {
		return array_map( static fn( WC_Product $product ): int => $product->get_id(), $products );
	}

	return $products;
}

function wc_get_order( $order_id ) {
	if ( $order_id instanceof WC_Order ) {
		return $order_id;
	}

	return $GLOBALS['rytkoset_test_orders'][ (int) $order_id ] ?? false;
}

/**
 * Minimal wc_get_orders() against the rytkoset_test_orders registry.
 */
function wc_get_orders( $args = array() ) {
	$args    = apply_filters( 'woocommerce_order_query_args', $args );
	$matches = array();

	foreach ( $GLOBALS['rytkoset_test_orders'] as $order ) {
		if ( ! empty( $args['post__in'] ) && ! in_array( $order->get_id(), $args['post__in'], true ) ) {
			continue;
		}

		if ( ! empty( $args['exclude'] ) && in_array( $order->get_id(), array_map( 'intval', (array) $args['exclude'] ), true ) ) {
			continue;
		}

		if ( isset( $args['billing_email'] )
			&& 0 !== strcasecmp( $order->get_billing_email(), (string) $args['billing_email'] ) ) {
			continue;
		}

		if ( isset( $args['status'] ) && ! in_array( $order->get_status(), (array) $args['status'], true ) ) {
			continue;
		}

		if ( isset( $args['meta_query'] ) && is_array( $args['meta_query'] ) ) {
			$meta_matches = true;
			$any_equal    = false;
			$has_equal    = false;

			foreach ( $args['meta_query'] as $clause ) {
				if ( ! is_array( $clause ) || empty( $clause['key'] ) ) {
					continue;
				}

				$compare = strtoupper( (string) ( $clause['compare'] ?? '=' ) );

				// A key list behaves like WooCommerce's `meta_key IN (...)`: any listed key may match.
				if ( is_array( $clause['key'] ) ) {
					$clause_match = false;

					foreach ( $clause['key'] as $meta_key ) {
						$clause_match = $clause_match || 0 === strcasecmp( (string) $order->get_meta( (string) $meta_key, true ), (string) ( $clause['value'] ?? '' ) );
					}

					if ( ! $clause_match ) {
						$meta_matches = false;
						break;
					}

					continue;
				}

				$value = $order->get_meta( (string) $clause['key'], true );

				if ( 'EXISTS' === $compare && '' === (string) $value ) {
					$meta_matches = false;
					break;
				}

				// Equality clauses, compared case-insensitively like MySQL's default collation.
				if ( '=' === $compare && array_key_exists( 'value', $clause ) ) {
					$has_equal = true;
					$any_equal = $any_equal || 0 === strcasecmp( (string) $value, (string) $clause['value'] );
				}
			}

			if ( $meta_matches && $has_equal && ! $any_equal ) {
				$meta_matches = false;
			}

			if ( ! $meta_matches ) {
				continue;
			}
		}

		$matches[] = $order;
	}

	if ( 'ID' === ( $args['orderby'] ?? '' ) ) {
		$direction = 'DESC' === strtoupper( (string) ( $args['order'] ?? 'DESC' ) ) ? -1 : 1;
		usort(
			$matches,
			static function ( $a, $b ) use ( $direction ) {
				return $direction * ( $a->get_id() <=> $b->get_id() );
			}
		);
	}

	if ( isset( $args['limit'] ) && (int) $args['limit'] > 0 ) {
		$matches = array_slice( $matches, 0, (int) $args['limit'] );
	}

	return $matches;
}

function wc_customer_bought_product( $email, $user_id, $product_id ): bool {
	if ( ! empty( $GLOBALS['rytkoset_test_bought'][ (int) $user_id . ':' . (int) $product_id ] ) ) {
		return true;
	}

	// Mirrors WooCommerce: a non-empty email also matches orders by billing email.
	return '' !== (string) $email
		&& ! empty( $GLOBALS['rytkoset_test_bought_by_email'][ strtolower( (string) $email ) . ':' . (int) $product_id ] );
}

function wpautop( $text ) {
	return '<p>' . (string) $text . '</p>';
}

// ---------------------------------------------------------------------------
// Minimal get_posts(): supports post_type, post_parent, fields=ids, search, meta_key/value
// and an OR/AND meta_query, with menu_order-then-title ordering. Enough for the magazine
// reverse product lookups, article listing and chat source candidate search.
// ---------------------------------------------------------------------------

function get_posts( $args = array() ) {
	++$GLOBALS['rytkoset_test_get_posts_calls'];
	$types  = (array) ( $args['post_type'] ?? 'post' );
	$fields = $args['fields'] ?? '';
	$parent = array_key_exists( 'post_parent', $args ) ? (int) $args['post_parent'] : null;
	$search = trim( (string) ( $args['s'] ?? '' ) );
	$in     = isset( $args['post__in'] ) ? array_map( 'intval', (array) $args['post__in'] ) : null;

	$matches = array();

	foreach ( $GLOBALS['rytkoset_test_posts'] as $id => $post ) {
		if ( ! in_array( $post->post_type, $types, true ) ) {
			continue;
		}

		if ( null !== $in && ! in_array( (int) $id, $in, true ) ) {
			continue;
		}

		if ( isset( $args['post_status'] ) ) {
			$post_statuses = (array) $args['post_status'];

			if ( ! in_array( 'any', $post_statuses, true ) && ! in_array( $post->post_status, $post_statuses, true ) ) {
				continue;
			}
		}

		if ( array_key_exists( 'has_password', $args ) && null !== $args['has_password'] ) {
			$has_password = '' !== $post->post_password;

			if ( (bool) $args['has_password'] !== $has_password ) {
				continue;
			}
		}

		if ( null !== $parent && (int) $post->post_parent !== $parent ) {
			continue;
		}

		if ( isset( $args['meta_key'] ) && array_key_exists( 'meta_value', $args )
			&& (string) get_post_meta( $id, $args['meta_key'], true ) !== (string) $args['meta_value'] ) {
			continue;
		}

		if ( isset( $args['meta_query'] ) && ! rytkoset_test_match_meta_query( $id, $args['meta_query'] ) ) {
			continue;
		}

		if ( isset( $args['post__not_in'] ) && in_array( (int) $id, array_map( 'intval', (array) $args['post__not_in'] ), true ) ) {
			continue;
		}

		if ( '' !== $search ) {
			$haystack     = mb_strtolower( $post->post_title . "\n" . $post->post_content );
			$search_terms = preg_split( '/\s+/u', mb_strtolower( $search ) );

			foreach ( array_filter( (array) $search_terms ) as $search_term ) {
				if ( false === mb_strpos( $haystack, $search_term ) ) {
					continue 2;
				}
			}
		}

		$matches[] = $post;
	}

	if ( 'ID' === ( $args['orderby'] ?? '' ) ) {
		$id_order = 'ASC' === strtoupper( (string) ( $args['order'] ?? 'DESC' ) ) ? 1 : -1;
		usort(
			$matches,
			static function ( WP_Post $a, WP_Post $b ) use ( $id_order ) {
				return $id_order * ( $a->ID <=> $b->ID );
			}
		);
	} elseif ( 'date' === ( $args['orderby'] ?? '' ) ) {
		$order = 'ASC' === strtoupper( (string) ( $args['order'] ?? 'DESC' ) ) ? 1 : -1;

		usort(
			$matches,
			static function ( WP_Post $a, WP_Post $b ) use ( $order ) {
				$date_comparison = strcmp( $a->post_date_gmt, $b->post_date_gmt );

				return 0 !== $date_comparison
					? $order * $date_comparison
					: $order * ( $a->ID <=> $b->ID );
			}
		);
	} else {
		usort(
			$matches,
			static function ( WP_Post $a, WP_Post $b ) {
				return $a->menu_order !== $b->menu_order
					? $a->menu_order <=> $b->menu_order
					: strcmp( $a->post_title, $b->post_title );
			}
		);
	}

	$limit = isset( $args['numberposts'] ) ? (int) $args['numberposts'] : (int) ( $args['posts_per_page'] ?? 0 );

	if ( $limit > 0 ) {
		$matches = array_slice( $matches, 0, $limit );
	}

	if ( 'ids' === $fields ) {
		return array_map( static fn( WP_Post $p ) => $p->ID, $matches );
	}

	return $matches;
}

/**
 * Evaluates a (subset of a) WP_Query meta_query against the test post-meta store.
 */
function rytkoset_test_match_meta_query( int $post_id, array $meta_query ): bool {
	$relation = strtoupper( $meta_query['relation'] ?? 'AND' );
	$results  = array();

	foreach ( $meta_query as $key => $clause ) {
		if ( ! is_int( $key ) || ! is_array( $clause ) || ! isset( $clause['key'] ) ) {
			continue;
		}

		$compare = strtoupper( (string) ( $clause['compare'] ?? '=' ) );
		$exists  = array_key_exists( $clause['key'], $GLOBALS['rytkoset_test_post_meta'][ $post_id ] ?? array() );

		if ( 'NOT EXISTS' === $compare ) {
			$results[] = ! $exists;
			continue;
		}

		if ( 'EXISTS' === $compare ) {
			$results[] = $exists;
			continue;
		}

		if ( 'IN' === $compare || 'NOT IN' === $compare ) {
			$haystack  = array_map( 'strval', (array) ( $clause['value'] ?? array() ) );
			$in        = in_array( (string) get_post_meta( $post_id, $clause['key'], true ), $haystack, true );
			$results[] = ( 'IN' === $compare ) ? $in : ! $in;
			continue;
		}

		if ( 'LIKE' === $compare ) {
			$value = get_post_meta( $post_id, $clause['key'], true );
			$results[] = str_contains( is_array( $value ) ? serialize( $value ) : (string) $value, (string) $clause['value'] );
			continue;
		}

		$results[] = (string) get_post_meta( $post_id, $clause['key'], true ) === (string) ( $clause['value'] ?? '' );
	}

	if ( empty( $results ) ) {
		return true;
	}

	return 'OR' === $relation ? in_array( true, $results, true ) : ! in_array( false, $results, true );
}

// ---------------------------------------------------------------------------
// Options, roles, locale and conditional-tag stubs.
// ---------------------------------------------------------------------------

function get_option( $option, $default_value = false ) {
	if ( array_key_exists( $option, $GLOBALS['rytkoset_test_options'] ) ) {
		return $GLOBALS['rytkoset_test_options'][ $option ];
	}

	// Sensible defaults for the date/time formats read by the privacy formatter.
	$defaults = array(
		'date_format' => 'j.n.Y',
		'time_format' => 'H:i',
	);

	if ( array_key_exists( $option, $defaults ) ) {
		return $defaults[ $option ];
	}

	return $default_value;
}

function update_option( $option, $value, $autoload = null ): bool {
	if ( in_array( (string) $option, $GLOBALS['rytkoset_test_option_write_failures'], true ) ) {
		return false;
	}

	$GLOBALS['rytkoset_test_options'][ $option ] = $value;

	return true;
}

function add_option( $option, $value = '', $deprecated = '', $autoload = 'yes' ): bool {
	if ( array_key_exists( $option, $GLOBALS['rytkoset_test_options'] ) ) {
		return false;
	}

	$GLOBALS['rytkoset_test_options'][ $option ] = $value;

	return true;
}

function delete_option( $option ): bool {
	unset( $GLOBALS['rytkoset_test_options'][ $option ] );

	return true;
}

function wp_generate_password( $length = 12, $special_chars = true, $extra_special_chars = false ): string {
	return substr( str_repeat( 'Ab12Cd34Ef56Gh78', (int) ceil( $length / 16 ) ), 0, $length );
}

function flush_rewrite_rules( $hard = true ): void {
	++$GLOBALS['rytkoset_test_flush_rewrite_rules_count'];
}

function get_role( $role ) {
	return $GLOBALS['rytkoset_test_roles'][ $role ] ?? null;
}

function determine_locale() {
	return (string) $GLOBALS['rytkoset_test_locale'];
}

function get_locale() {
	return (string) $GLOBALS['rytkoset_test_locale'];
}

function is_admin(): bool {
	return (bool) $GLOBALS['rytkoset_test_is_admin'];
}

function is_singular( $post_types = '' ): bool {
	return (bool) $GLOBALS['rytkoset_test_is_singular'];
}

function get_queried_object_id(): int {
	return (int) $GLOBALS['rytkoset_test_queried_id'];
}

function has_excerpt( $post = 0 ): bool {
	$id = $post instanceof WP_Post ? $post->ID : (int) $post;

	return ! empty( $GLOBALS['rytkoset_test_has_excerpt'][ $id ] );
}

// ---------------------------------------------------------------------------
// Shortcode / formatting helpers (newsletter + privacy).
// ---------------------------------------------------------------------------

function wp_strip_all_tags( $text, $remove_breaks = false ) {
	return trim( strip_tags( (string) $text ) );
}

function has_shortcode( $content, $tag ): bool {
	return is_string( $content ) && 1 === preg_match( '/\[' . preg_quote( $tag, '/' ) . '\b/', $content );
}

function shortcode_exists( $tag ): bool {
	return 'acymailing_form_shortcode' === $tag;
}

function shortcode_parse_atts( $text ) {
	$atts = array();

	if ( preg_match_all( '/(\w+)\s*=\s*"([^"]*)"|(\w+)\s*=\s*\'([^\']*)\'|(\w+)\s*=\s*([^\s"\']+)/', (string) $text, $matches, PREG_SET_ORDER ) ) {
		foreach ( $matches as $match ) {
			if ( '' !== $match[1] ) {
				$atts[ strtolower( $match[1] ) ] = $match[2];
			} elseif ( isset( $match[3] ) && '' !== $match[3] ) {
				$atts[ strtolower( $match[3] ) ] = $match[4];
			} elseif ( isset( $match[5] ) && '' !== $match[5] ) {
				$atts[ strtolower( $match[5] ) ] = $match[6];
			}
		}
	}

	return $atts;
}

function wp_date( $format, $timestamp = null, $timezone = null ) {
	$timestamp = null === $timestamp ? time() : (int) $timestamp;

	return ( new DateTimeImmutable( '@' . $timestamp ) )->setTimezone( wp_timezone() )->format( $format );
}

function wp_parse_url( $url, $component = -1 ) {
	$parsed = parse_url( (string) $url );

	if ( -1 === $component ) {
		return $parsed;
	}

	if ( false === $parsed ) {
		return null;
	}

	$keys = array(
		PHP_URL_SCHEME   => 'scheme',
		PHP_URL_HOST     => 'host',
		PHP_URL_PORT     => 'port',
		PHP_URL_USER     => 'user',
		PHP_URL_PASS     => 'pass',
		PHP_URL_PATH     => 'path',
		PHP_URL_QUERY    => 'query',
		PHP_URL_FRAGMENT => 'fragment',
	);
	$key  = $keys[ $component ] ?? null;

	return ( $key && isset( $parsed[ $key ] ) ) ? $parsed[ $key ] : null;
}

function add_query_arg( $args, $url ) {
	$separator = ( false === strpos( (string) $url, '?' ) ) ? '?' : '&';

	return $url . $separator . http_build_query( $args );
}

function trailingslashit( $string ) {
	return rtrim( (string) $string, '/\\' ) . '/';
}

// ---------------------------------------------------------------------------
// Stubs needed once functions.php (and the remaining inc modules) are loaded.
// ---------------------------------------------------------------------------

function get_template_directory() {
	return dirname( __DIR__ ) . '/wp-content/themes/rytkoset-theme';
}

function get_template_directory_uri() {
	return 'https://rytkoset.test/wp-content/themes/rytkoset-theme';
}

// Records enqueued styles by handle so tests can assert what an enqueue callback loaded.
function wp_enqueue_style( $handle, $src = '', $deps = array(), $ver = false, $media = 'all' ) {
	$GLOBALS['rytkoset_test_enqueued_styles'][ $handle ] = array(
		'src'  => $src,
		'deps' => $deps,
		'ver'  => $ver,
	);
}

function get_theme_mod( $name, $default_value = false ) {
	if ( 'rytkoset_theme_contact_email' === $name ) {
		return (string) $GLOBALS['rytkoset_test_contact_email'];
	}

	return $GLOBALS['rytkoset_test_options'][ 'theme_mod_' . $name ] ?? $default_value;
}

function wp_login_url( $redirect = '' ): string {
	return home_url( '/wp-login.php' ) . ( '' !== $redirect ? '?redirect_to=' . rawurlencode( $redirect ) : '' );
}

function wp_registration_url(): string {
	return home_url( '/wp-login.php?action=register' );
}

function get_privacy_policy_url(): string {
	return (string) $GLOBALS['rytkoset_test_privacy_url'];
}

function wp_lostpassword_url( $redirect = '' ): string {
	return home_url( '/wp-login.php?action=lostpassword' ) . ( '' !== $redirect ? '&redirect_to=' . rawurlencode( $redirect ) : '' );
}

function wp_get_environment_type(): string {
	return (string) ( $GLOBALS['rytkoset_test_environment_type'] ?? 'production' );
}

function home_url( $path = '' ) {
	return 'https://rytkoset.test' . $path;
}

function site_url( $path = '' ) {
	return 'https://rytkoset.test' . $path;
}

function admin_url( $path = '', $scheme = 'admin' ) {
	return 'https://rytkoset.test/wp-admin/' . ltrim( (string) $path, '/' );
}

function wp_get_attachment_caption( $attachment_id ) {
	return (string) get_post_meta( (int) $attachment_id, '_wp_attachment_caption', true );
}

// Image sources for the album gallery renderer; every size returns the registered source.
function wp_get_attachment_image_src( $attachment_id, $size = 'thumbnail' ) {
	$src = $GLOBALS['rytkoset_test_attachment_image_src'][ (int) $attachment_id ] ?? null;

	return is_array( $src ) ? $src : false;
}

function wp_get_attachment_image_srcset( $attachment_id, $size = 'medium' ) {
	return false;
}

function post_password_required( $post = null ): bool {
	$post = get_post( $post );

	return $post instanceof WP_Post && '' !== $post->post_password;
}

function get_post_field( $field, $post = 0 ) {
	$post = get_post( $post );

	return $post instanceof WP_Post && isset( $post->{$field} ) ? $post->{$field} : '';
}

function wc_has_notice( $message, $notice_type = 'success' ): bool {
	return ! empty( $GLOBALS['rytkoset_test_wc_notices'][ $notice_type . ':' . $message ] );
}

function wc_add_notice( $message, $notice_type = 'success' ): void {
	$GLOBALS['rytkoset_test_wc_notices'][ $notice_type . ':' . $message ] = true;
}

function wc_print_notice( $message, $notice_type = 'success' ): void {
	wc_add_notice( $message, $notice_type );
	echo '<div class="woocommerce-' . esc_attr( $notice_type ) . '">' . esc_html( $message ) . '</div>';
}

function wc_clean( $value ) {
	return sanitize_text_field( (string) $value );
}

function wc_get_price_including_tax( $product ) {
	return $product instanceof WC_Product ? (float) $product->get_price() : 0.0;
}

function wc_price( $price ): string {
	return number_format( (float) $price, 2, ',', ' ' ) . ' €';
}

function taxonomy_exists( $taxonomy ): bool {
	return false;
}

function wc_get_account_endpoint_url( $endpoint ): string {
	$endpoint = trim( (string) $endpoint, '/' );
	$slugs    = array(
		'orders'          => 'tilaukset',
		'view-order'      => 'tarkastele-tilausta',
		'downloads'       => 'lataukset',
		'edit-account'    => 'tilin-tiedot',
		'edit-address'    => 'osoitteet',
		'payment-methods' => 'maksutavat',
		'lost-password'   => 'unohtunut-salasana',
		'customer-logout' => 'kirjaudu-ulos',
		'rytkoset_newsletter' => 'uutiskirje',
		'rytkoset_membership' => 'jasentiedot',
	);

	return home_url( '/tili/' . ( $slugs[ $endpoint ] ?? $endpoint ) . '/' );
}

function wc_get_order_statuses(): array {
	return array(
		'wc-pending'    => 'Odottaa maksua',
		'wc-processing' => 'Käsittelyssä',
		'wc-on-hold'    => 'Pidossa',
		'wc-completed'  => 'Valmis',
		'wc-cancelled'  => 'Peruttu',
		'wc-refunded'   => 'Hyvitetty',
		'wc-failed'     => 'Epäonnistui',
	);
}

function wc_get_order_status_name( $status ): string {
	$status   = (string) $status;
	$statuses = wc_get_order_statuses();
	$key      = 0 === strpos( $status, 'wc-' ) ? $status : 'wc-' . $status;

	return $statuses[ $key ] ?? $status;
}

// ---------------------------------------------------------------------------
// Load the modules under test.
// ---------------------------------------------------------------------------

$rytkoset_theme_inc = dirname( __DIR__ ) . '/wp-content/themes/rytkoset-theme/inc';

require_once $rytkoset_theme_inc . '/user-membership.php';
require_once $rytkoset_theme_inc . '/user-memberships-admin.php';
require_once $rytkoset_theme_inc . '/woocommerce-membership.php';
require_once $rytkoset_theme_inc . '/woocommerce-gift-membership.php';
require_once $rytkoset_theme_inc . '/woocommerce-member-coupon.php';
require_once $rytkoset_theme_inc . '/digital-magazines.php';
require_once $rytkoset_theme_inc . '/digital-magazine-access.php';
require_once $rytkoset_theme_inc . '/digital-magazines-admin.php';
require_once $rytkoset_theme_inc . '/woocommerce-digital-magazine.php';
require_once $rytkoset_theme_inc . '/members-only-pages.php';
require_once $rytkoset_theme_inc . '/events.php';
require_once $rytkoset_theme_inc . '/event-registrations.php';
require_once $rytkoset_theme_inc . '/woocommerce-translations.php';
require_once $rytkoset_theme_inc . '/woocommerce-mollie.php';
require_once $rytkoset_theme_inc . '/security.php';
require_once $rytkoset_theme_inc . '/seo-meta.php';
require_once $rytkoset_theme_inc . '/media-library.php';
require_once $rytkoset_theme_inc . '/event-roles.php';
require_once $rytkoset_theme_inc . '/woocommerce-event-registration.php';
require_once $rytkoset_theme_inc . '/woocommerce-event-privacy.php';
require_once $rytkoset_theme_inc . '/woocommerce-checkout-session.php';
require_once $rytkoset_theme_inc . '/newsletter.php';
require_once $rytkoset_theme_inc . '/member-newsletter.php';
require_once $rytkoset_theme_inc . '/event-registration-privacy.php';
require_once $rytkoset_theme_inc . '/event-registration-anonymization.php';
require_once $rytkoset_theme_inc . '/event-participants-messaging.php';
require_once $rytkoset_theme_inc . '/event-participants-admin.php';
require_once $rytkoset_theme_inc . '/event-registration-summary.php';
require_once $rytkoset_theme_inc . '/event-feedback.php';
require_once $rytkoset_theme_inc . '/email.php';
require_once $rytkoset_theme_inc . '/gallery-albums.php';
require_once $rytkoset_theme_inc . '/media-usage.php';

// functions.php pulls in the remaining inc modules (icons, share, customizer-contact, …) and
// defines the shared theme helpers (asset version, gallery alt fallback, order-status mapping,
// WooCommerce error de-duplication, forum helpers). The require_once calls above are idempotent.
require_once dirname( __DIR__ ) . '/wp-content/themes/rytkoset-theme/functions.php';

require_once __DIR__ . '/Rytkoset_Theme_Test_Case.php';
