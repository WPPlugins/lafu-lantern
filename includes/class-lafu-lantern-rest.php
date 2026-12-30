<?php
/**
 * Admin REST endpoints used by the LAFU Lantern screens.
 *
 * @package Lafu_Lantern
 */

defined( 'ABSPATH' ) || exit;

/**
 * Namespace lafu-lantern/v1; every route needs the manage_woocommerce capability and the REST nonce.
 * Service errors come back with HTTP 200 and `ok: false`, so the screen can show their text.
 */
class Lafu_Lantern_Rest {

	const NS = 'lafu-lantern/v1';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Permission for every route.
	 *
	 * @return bool
	 */
	public static function can() {
		return current_user_can( 'manage_woocommerce' );
	}

	/**
	 * Routes.
	 */
	public static function routes() {
		$routes = array(
			'search'          => 'search',
			'feeds'           => 'feeds',
			'feed'            => 'feed',
			'categories'      => 'categories',
			'preview'         => 'preview',
			'import'          => 'import',
			'products'        => 'products',
			'product'         => 'product',
			'sync'            => 'sync',
			'freight'         => 'freight',
			'product-ship'    => 'product_ship',
			'bulk-preview'    => 'bulk_preview',
			'bulk-start'      => 'bulk_start',
			'bulk-status'     => 'bulk_status',
			'bulk-control'    => 'bulk_control',
			'store-batch'     => 'store_batch',
			'reprice-preview' => 'reprice_preview',
			'reprice-start'   => 'reprice_start',
			'reprice-status'  => 'reprice_status',
			'reprice-cancel'  => 'reprice_cancel',
			'attr-terms'      => 'attr_terms',
			'attr-preview'    => 'attr_preview',
			'attr-start'      => 'attr_start',
			'attr-status'     => 'attr_status',
			'attr-cancel'     => 'attr_cancel',
			'relink'          => 'relink',
			'order'           => 'order',
			'order-check'     => 'order_check',
			'orders'          => 'orders',
			'refresh'         => 'refresh',
			'order-unknown'   => 'order_unknown',
			'usage'           => 'usage',
			'migrate/dry-run' => 'migrate_dry_run',
			'migrate/batch'   => 'migrate_batch',
			'migrate/finish'  => 'migrate_finish',
		);
		foreach ( $routes as $path => $callback ) {
			register_rest_route(
				self::NS,
				'/' . $path,
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, $callback ),
					'permission_callback' => array( __CLASS__, 'can' ),
				)
			);
		}
	}

	/**
	 * Answer with HTTP 200.
	 *
	 * @param array $data Data.
	 * @return WP_REST_Response
	 */
	private static function out( array $data ) {
		return new WP_REST_Response( $data, 200 );
	}

	/**
	 * Shop price and import state for search and feed items.
	 *
	 * @param array $answer Service answer with items.
	 * @return array
	 */
	private static function with_shop_prices( array $answer ) {
		if ( empty( $answer['ok'] ) ) {
			return $answer;
		}
		$s = Lafu_Lantern_Pricing::settings();
		foreach ( $answer['items'] as &$item ) {
			$item['shopPrice'] = Lafu_Lantern_Pricing::price( Lafu_Lantern_Pricing::landed_cost( (float) $item['price'], -1, 'CN', $s ), $s );
			$found             = Lafu_Lantern_Importer::find( (string) $item['id'] );
			$item['imported']  = $found ? array(
				'id'   => $found,
				'edit' => get_edit_post_link( $found, 'raw' ),
			) : null;
		}
		unset( $item );
		$answer['shopCurrency'] = get_woocommerce_currency();
		return $answer;
	}

	/**
	 * AliExpress product id from an id or a pasted product link.
	 *
	 * @param string $raw Input.
	 * @return string
	 */
	public static function ae_id( $raw ) {
		$raw = trim( (string) $raw );
		if ( preg_match( '#/item/(\d{6,20})#', $raw, $m ) || preg_match( '#^(\d{6,20})$#', $raw, $m ) || preg_match( '#[?&](?:productId|itemId)=(\d{6,20})#', $raw, $m ) ) {
			return $m[1];
		}
		return '';
	}

	/**
	 * Search AliExpress (keyword, optional category).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function search( WP_REST_Request $request ) {
		$keyword = sanitize_text_field( (string) $request->get_param( 'keyword' ) );
		$id      = self::ae_id( $keyword );
		if ( '' !== $id ) {
			return self::out(
				array(
					'ok'     => true,
					'direct' => $id,
				)
			);
		}
		$s = Lafu_Lantern_Pricing::settings();
		return self::out(
			self::with_shop_prices(
				Lafu_Lantern_Api::call(
					'search',
					array(
						'keyword'    => $keyword,
						'categoryId' => preg_replace( '/\D/', '', (string) $request->get_param( 'categoryId' ) ),
						'page'       => max( 1, (int) $request->get_param( 'page' ) ),
						'pageSize'   => 24,
						'sort'       => sanitize_key( (string) $request->get_param( 'sort' ) ),
						'country'    => $s['ship_to'],
						'currency'   => get_woocommerce_currency(),
						'lang'       => Lafu_Lantern_Importer::lang(),
					)
				)
			)
		);
	}

	/**
	 * Curated AliExpress collections (cached a day).
	 *
	 * @return WP_REST_Response
	 */
	public static function feeds() {
		$cached = get_transient( 'lafu_lantern_feeds' );
		if ( is_array( $cached ) ) {
			return self::out( $cached );
		}
		$answer = Lafu_Lantern_Api::call( 'feeds' );
		if ( ! empty( $answer['ok'] ) ) {
			set_transient( 'lafu_lantern_feeds', $answer, DAY_IN_SECONDS );
		}
		return self::out( $answer );
	}

	/**
	 * Products of one collection.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function feed( WP_REST_Request $request ) {
		$s = Lafu_Lantern_Pricing::settings();
		return self::out(
			self::with_shop_prices(
				Lafu_Lantern_Api::call(
					'feed',
					array(
						'feed'     => sanitize_text_field( (string) $request->get_param( 'feed' ) ),
						'page'     => max( 1, (int) $request->get_param( 'page' ) ),
						'pageSize' => 24,
						'country'  => $s['ship_to'],
						'currency' => get_woocommerce_currency(),
						'lang'     => Lafu_Lantern_Importer::lang(),
					)
				)
			)
		);
	}

	/**
	 * AliExpress categories (cached a week).
	 *
	 * @return WP_REST_Response
	 */
	public static function categories() {
		$key    = 'lafu_lantern_categories_' . Lafu_Lantern_Importer::lang();
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return self::out( $cached );
		}
		$answer = Lafu_Lantern_Api::call( 'categories', array( 'lang' => Lafu_Lantern_Importer::lang() ) );
		if ( ! empty( $answer['ok'] ) ) {
			set_transient( $key, $answer, WEEK_IN_SECONDS );
		}
		return self::out( $answer );
	}

	/**
	 * Everything the import preview shows: variants with shop prices, shipping options, safety verdict.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function preview( WP_REST_Request $request ) {
		$id = self::ae_id( (string) $request->get_param( 'id' ) );
		if ( '' === $id ) {
			return self::out( Lafu_Lantern_Api::error( 'bad_request', __( 'Paste an AliExpress product link or number.', 'lafu-lantern' ) ) );
		}
		$s      = Lafu_Lantern_Pricing::settings();
		$answer = Lafu_Lantern_Api::call(
			'product',
			array(
				'id'       => $id,
				'country'  => $s['ship_to'],
				'currency' => get_woocommerce_currency(),
				'lang'     => Lafu_Lantern_Importer::lang(),
			)
		);
		if ( empty( $answer['ok'] ) ) {
			return self::out( $answer );
		}
		$p        = (array) $answer['product'];
		$variants = Lafu_Lantern_Importer::one_per_option( (array) $p['variants'] );
		$first    = $variants ? Lafu_Lantern_Importer::best_variant( $variants ) : array();
		$freight  = $first ? Lafu_Lantern_Api::call(
			'freight',
			array(
				'id'      => $id,
				'skuId'   => (string) $first['skuId'],
				'country' => $s['ship_to'],
			)
		) : array();
		$options  = ! empty( $freight['ok'] ) ? (array) $freight['options'] : array();
		$cheapest = $options ? (float) $options[0]['fee'] : 0;
		foreach ( $variants as &$v ) {
			$v['shipsOk'] = Lafu_Lantern_Importer::ships_ok( $v );
			$landed       = Lafu_Lantern_Pricing::landed_cost( (float) $v['price'], $cheapest, (string) $v['shipsFrom'], $s );
			$v['landed']  = round( $landed, 2 );
			$v['shop']    = Lafu_Lantern_Pricing::price( $landed, $s );
			$v['compare'] = Lafu_Lantern_Pricing::compare_price( $v['shop'], $s );
		}
		unset( $v );
		$found = Lafu_Lantern_Importer::find( $id );
		return self::out(
			array(
				'ok'           => true,
				'product'      => array(
					'id'         => $id,
					'title'      => (string) $p['title'],
					'url'        => (string) $p['url'],
					'brand'      => (string) $p['brand'],
					'images'     => array_slice( (array) $p['images'], 0, 12 ),
					'specs'      => array_slice( (array) $p['specs'], 0, 12 ),
					'store'      => (array) $p['store'],
					'orders'     => (int) $p['orders'],
					'attributes' => (array) $p['attributes'],
					'variants'   => $variants,
					'blocked'    => Lafu_Lantern_Tukes::block_reason( $p ),
					'imported'   => $found ? array(
						'id'   => $found,
						'edit' => get_edit_post_link( $found, 'raw' ),
					) : null,
				),
				'shipping'     => $options,
				'shippingNote' => self::shipping_note( $freight, (string) $s['ship_to'] ),
				'noDelivery'   => ! $options,
				'shipTo'       => (string) $s['ship_to'],
				'shopCurrency' => get_woocommerce_currency(),
				'status'       => (string) Lafu_Lantern_Settings::get( 'import_status' ),
				'category'     => (int) Lafu_Lantern_Settings::get( 'import_category' ),
			)
		);
	}

	/**
	 * Why there is no shipping, in plain words (AliExpress answers codes like DELIVERY_NOT_AVAILABLE_TO_YOUR_ADDRESS).
	 *
	 * @param array  $freight Freight answer.
	 * @param string $to      Ship-to country code.
	 * @return string
	 */
	private static function shipping_note( array $freight, $to ) {
		if ( ! empty( $freight['ok'] ) && ! empty( $freight['options'] ) ) {
			return '';
		}
		$countries = function_exists( 'WC' ) && WC()->countries ? WC()->countries->get_countries() : array();
		$name      = isset( $countries[ $to ] ) ? $countries[ $to ] : $to;
		/* translators: %s: country name */
		return sprintf( __( 'This seller does not deliver to %s. Customers there could not get it.', 'lafu-lantern' ), $name );
	}

	/**
	 * Import one product, with the choices made in the preview.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function import( WP_REST_Request $request ) {
		$opts = array();
		if ( null !== $request->get_param( 'title' ) ) {
			$opts['title'] = sanitize_text_field( (string) $request->get_param( 'title' ) );
		}
		if ( null !== $request->get_param( 'status' ) ) {
			$opts['status'] = 'publish' === $request->get_param( 'status' ) ? 'publish' : 'draft';
		}
		if ( is_array( $request->get_param( 'categories' ) ) ) {
			$opts['categories'] = array_map( 'absint', $request->get_param( 'categories' ) );
		}
		if ( is_array( $request->get_param( 'skus' ) ) ) {
			$opts['skus'] = array_map( 'sanitize_text_field', array_map( 'strval', $request->get_param( 'skus' ) ) );
		}
		if ( is_array( $request->get_param( 'images' ) ) ) {
			$opts['images'] = array_slice( array_map( 'esc_url_raw', array_map( 'strval', $request->get_param( 'images' ) ) ), 0, 20 );
		}
		if ( is_array( $request->get_param( 'specs' ) ) ) {
			$opts['specs'] = array();
			foreach ( array_slice( $request->get_param( 'specs' ), 0, 30 ) as $spec ) {
				if ( is_array( $spec ) && isset( $spec['name'], $spec['value'] ) ) {
					$opts['specs'][] = array(
						'name'  => sanitize_text_field( (string) $spec['name'] ),
						'value' => sanitize_text_field( (string) $spec['value'] ),
					);
				}
			}
		}
		if ( is_array( $request->get_param( 'prices' ) ) ) {
			$opts['prices'] = array();
			foreach ( $request->get_param( 'prices' ) as $sku => $price ) {
				$opts['prices'][ sanitize_text_field( (string) $sku ) ] = max( 0, (float) $price );
			}
		}
		if ( is_array( $request->get_param( 'rename' ) ) ) {
			$opts['rename'] = array();
			foreach ( $request->get_param( 'rename' ) as $name => $values ) {
				foreach ( (array) $values as $old => $new ) {
					$opts['rename'][ sanitize_text_field( (string) $name ) ][ sanitize_text_field( (string) $old ) ] = sanitize_text_field( (string) $new );
				}
			}
		}
		$result = Lafu_Lantern_Importer::import( self::ae_id( (string) $request->get_param( 'id' ) ), $opts );
		if ( ! empty( $result['ok'] ) ) {
			$result['editUrl'] = get_edit_post_link( (int) $result['productId'], 'raw' );
			$result['viewUrl'] = get_permalink( (int) $result['productId'] );
		}
		return self::out( $result );
	}

	/**
	 * Imported products, newest first, with their sync state.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function products( WP_REST_Request $request ) {
		$page   = max( 1, (int) $request->get_param( 'page' ) );
		$filter = sanitize_key( (string) $request->get_param( 'filter' ) );
		$meta   = array(
			array(
				'key'     => '_lantern_ae_id',
				'compare' => 'EXISTS',
			),
		);
		if ( 'paused' === $filter ) {
			$meta[] = array(
				'key'     => '_lantern_sync',
				'value'   => '0',
				'compare' => '=',
			);
		}
		$args = array(
			'post_type'      => 'product',
			'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page' => 24,
			'paged'          => $page,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'meta_query'     => $meta, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin list of imported products, 24 a page.
		);
		$q    = sanitize_text_field( (string) $request->get_param( 'q' ) );
		if ( '' !== $q ) {
			$args['s'] = $q;
		}
		if ( 'draft' === $filter ) {
			$args['post_status'] = array( 'draft', 'pending' );
		}
		if ( 'out' === $filter ) {
			$args['meta_query'][] = array(
				'key'   => '_stock_status',
				'value' => 'outofstock',
			);
		}
		$query = new WP_Query( $args );
		$items = array();
		foreach ( $query->posts as $post ) {
			$product = wc_get_product( $post );
			if ( ! $product ) {
				continue;
			}
			$image   = wp_get_attachment_image_url( (int) $product->get_image_id(), 'woocommerce_thumbnail' );
			$items[] = array(
				'id'       => $product->get_id(),
				'title'    => $product->get_name(),
				'status'   => $product->get_status(),
				'image'    => $image ? $image : '',
				'price'    => html_entity_decode( wp_strip_all_tags( wc_price( (float) $product->get_price() ) ), ENT_QUOTES, 'UTF-8' ),
				'stock'    => $product->get_stock_status(),
				'variants' => $product->is_type( 'variable' ) ? count( $product->get_children() ) : 1,
				'sync'     => '0' !== (string) get_post_meta( $product->get_id(), '_lantern_sync', true ),
				'locked'   => 'yes' === get_post_meta( $product->get_id(), '_lantern_lock_price', true ),
				'synced'   => (int) get_post_meta( $product->get_id(), '_lantern_last_sync', true ),
				'aeUrl'    => (string) get_post_meta( $product->get_id(), '_lantern_ae_url', true ),
				'edit'     => get_edit_post_link( $product->get_id(), 'raw' ),
				'view'     => get_permalink( $product->get_id() ),
			);
		}
		return self::out(
			array(
				'ok'    => true,
				'total' => (int) $query->found_posts,
				'page'  => $page,
				'pages' => (int) $query->max_num_pages,
				'items' => $items,
			)
		);
	}

	/**
	 * Turn syncing of one product on or off.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function product( WP_REST_Request $request ) {
		$id = (int) $request->get_param( 'productId' );
		if ( ! $id || '' === (string) get_post_meta( $id, '_lantern_ae_id', true ) || ! current_user_can( 'edit_post', $id ) ) {
			return self::out( Lafu_Lantern_Api::error( 'not_found', __( 'Product not found.', 'lafu-lantern' ) ) );
		}
		if ( null !== $request->get_param( 'sync' ) ) {
			update_post_meta( $id, '_lantern_sync', $request->get_param( 'sync' ) ? '1' : '0' );
		}
		if ( null !== $request->get_param( 'lock' ) ) {
			// The sync reads the lock per item: the product itself and each variation.
			$lock    = $request->get_param( 'lock' ) ? 'yes' : '';
			$product = wc_get_product( $id );
			$items   = $product ? array_merge( array( $id ), $product->get_children() ) : array( $id );
			foreach ( $items as $item_id ) {
				if ( 'yes' === $lock ) {
					update_post_meta( (int) $item_id, '_lantern_lock_price', 'yes' );
				} else {
					delete_post_meta( (int) $item_id, '_lantern_lock_price' );
				}
			}
		}
		return self::out( array( 'ok' => true ) );
	}

	/**
	 * Sync one product now, or one scheduled batch.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function sync( WP_REST_Request $request ) {
		$product_id = (int) $request->get_param( 'productId' );
		if ( $product_id ) {
			return self::out(
				array(
					'ok'     => true,
					'result' => Lafu_Lantern_Sync::sync_product( $product_id, true ),
				)
			);
		}
		return self::out( array( 'ok' => true ) + Lafu_Lantern_Sync::run_batch() );
	}

	/**
	 * Shipping options for a product to the shop's main country (product edit screen).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function product_ship( WP_REST_Request $request ) {
		$id    = (int) $request->get_param( 'productId' );
		$ae_id = (string) get_post_meta( $id, '_lantern_ae_id', true );
		if ( '' === $ae_id ) {
			return self::out( Lafu_Lantern_Api::error( 'not_found', __( 'This product is not linked to AliExpress.', 'lafu-lantern' ) ) );
		}
		$product = wc_get_product( $id );
		$sku     = '';
		foreach ( $product && $product->is_type( 'variable' ) ? $product->get_children() : array( $id ) as $item_id ) {
			$sku = (string) get_post_meta( (int) $item_id, '_lantern_sku_id', true );
			if ( '' !== $sku ) {
				break;
			}
		}
		$answer = Lafu_Lantern_Api::call(
			'freight',
			array(
				'id'       => $ae_id,
				'skuId'    => $sku,
				'quantity' => 1,
				'country'  => Lafu_Lantern_Pricing::settings()['ship_to'],
			)
		);
		if ( ! empty( $answer['ok'] ) ) {
			$answer['current'] = (string) get_post_meta( $id, '_lantern_ship_code', true );
		}
		return self::out( $answer );
	}

	/**
	 * What "Import all" would do for a search, a collection or a list of products.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function bulk_preview( WP_REST_Request $request ) {
		$job = Lafu_Lantern_Bulk::source( (array) $request->get_json_params() );
		if ( is_wp_error( $job ) ) {
			return self::out( Lafu_Lantern_Api::error( $job->get_error_code(), $job->get_error_message() ) );
		}
		return self::out( Lafu_Lantern_Bulk::preview( $job ) );
	}

	/**
	 * What the pricing in the form (or the saved pricing) would do to every product.
	 *
	 * @param WP_REST_Request $request Request (form: the Pricing form fields).
	 * @return WP_REST_Response
	 */
	public static function reprice_preview( WP_REST_Request $request ) {
		$form = $request->get_param( 'form' );
		return self::out( Lafu_Lantern_Reprice::preview( is_array( $form ) ? Lafu_Lantern_Pricing::sanitize( $form ) : Lafu_Lantern_Pricing::settings(), absint( $request->get_param( 'after' ) ) ) );
	}

	/**
	 * Save the pricing in the form (when given), then apply it to every product.
	 *
	 * @param WP_REST_Request $request Request (form, hold).
	 * @return WP_REST_Response
	 */
	public static function reprice_start( WP_REST_Request $request ) {
		$form = $request->get_param( 'form' );
		if ( is_array( $form ) ) {
			Lafu_Lantern_Pricing::save( $form );
		}
		return self::out( Lafu_Lantern_Reprice::start( false !== $request->get_param( 'hold' ) ) );
	}

	/**
	 * Progress of Apply to all products.
	 *
	 * @return WP_REST_Response
	 */
	public static function reprice_status() {
		return self::out( Lafu_Lantern_Reprice::status() );
	}

	/**
	 * Stop Apply to all products.
	 *
	 * @return WP_REST_Response
	 */
	public static function reprice_cancel() {
		return self::out( Lafu_Lantern_Reprice::cancel() );
	}

	/**
	 * Terms of a global attribute for the attribute map's term picker.
	 *
	 * @param WP_REST_Request $request Request (tax, q).
	 * @return WP_REST_Response
	 */
	public static function attr_terms( WP_REST_Request $request ) {
		return self::out(
			array(
				'ok'    => true,
				'terms' => Lafu_Lantern_Attributes::terms( sanitize_key( (string) $request->get_param( 'tax' ) ), sanitize_text_field( (string) $request->get_param( 'q' ) ) ),
			)
		);
	}

	/**
	 * What the saved attribute map would change on products already in the shop: one page per call.
	 *
	 * @param WP_REST_Request $request Request (after: last product id of the page before).
	 * @return WP_REST_Response
	 */
	public static function attr_preview( WP_REST_Request $request ) {
		return self::out( Lafu_Lantern_Attributes::preview( absint( $request->get_param( 'after' ) ) ) );
	}

	/**
	 * Put the saved attribute map on products already in the shop.
	 *
	 * @return WP_REST_Response
	 */
	public static function attr_start() {
		return self::out( Lafu_Lantern_Attributes::start() );
	}

	/**
	 * Progress of the attribute map job.
	 *
	 * @return WP_REST_Response
	 */
	public static function attr_status() {
		return self::out( Lafu_Lantern_Attributes::status() );
	}

	/**
	 * Stop the attribute map job.
	 *
	 * @return WP_REST_Response
	 */
	public static function attr_cancel() {
		return self::out( Lafu_Lantern_Attributes::cancel() );
	}

	/**
	 * Start "Import all" (or queue it behind the running one).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function bulk_start( WP_REST_Request $request ) {
		$job = Lafu_Lantern_Bulk::source( (array) $request->get_json_params() );
		if ( is_wp_error( $job ) ) {
			return self::out( Lafu_Lantern_Api::error( $job->get_error_code(), $job->get_error_message() ) );
		}
		return self::out( Lafu_Lantern_Bulk::start( $job ) );
	}

	/**
	 * Progress of "Import all".
	 *
	 * @return WP_REST_Response
	 */
	public static function bulk_status() {
		Lafu_Lantern_Bulk::drive();
		return self::out( array( 'ok' => true ) + Lafu_Lantern_Bulk::status() );
	}

	/**
	 * A store's product list sent by the browser extension.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function store_batch( WP_REST_Request $request ) {
		return self::out( Lafu_Lantern_Bulk::take_store( (string) $request->get_param( 'batch' ) ) );
	}

	/**
	 * Pause, resume or cancel "Import all".
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function bulk_control( WP_REST_Request $request ) {
		return self::out( Lafu_Lantern_Bulk::control( sanitize_key( (string) $request->get_param( 'what' ) ) ) );
	}

	/**
	 * Link a product to another AliExpress product (change supplier).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function relink( WP_REST_Request $request ) {
		$id = (int) $request->get_param( 'productId' );
		if ( ! current_user_can( 'edit_post', $id ) ) {
			return self::out( Lafu_Lantern_Api::error( 'forbidden', __( 'You cannot edit this product.', 'lafu-lantern' ) ) );
		}
		return self::out( Lafu_Lantern_Product_Tab::relink( $id, (string) $request->get_param( 'url' ) ) );
	}

	/**
	 * Shipping options for one ordered item; `pick` is the method the shop's rule would choose.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function freight( WP_REST_Request $request ) {
		$order = wc_get_order( (int) $request->get_param( 'orderId' ) );
		if ( ! $order ) {
			return self::out( Lafu_Lantern_Api::error( 'not_found', __( 'Order not found.', 'lafu-lantern' ) ) );
		}
		$item   = array(
			'aeId'     => sanitize_text_field( (string) $request->get_param( 'id' ) ),
			'skuId'    => sanitize_text_field( (string) $request->get_param( 'skuId' ) ),
			'quantity' => max( 1, (int) $request->get_param( 'quantity' ) ),
		);
		$answer = Lafu_Lantern_Orders::freight( $order, $item );
		if ( ! empty( $answer['ok'] ) ) {
			$answer['pick'] = Lafu_Lantern_Orders::pick_shipping( (array) $answer['options'], sanitize_text_field( (string) $request->get_param( 'preferred' ) ), (string) Lafu_Lantern_Settings::get( 'shipping_pick' ) );
		}
		return self::out( $answer );
	}

	/**
	 * Place the AliExpress order for a paid WooCommerce order.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function order( WP_REST_Request $request ) {
		$order = wc_get_order( (int) $request->get_param( 'orderId' ) );
		if ( ! $order ) {
			return self::out( Lafu_Lantern_Api::error( 'not_found', __( 'Order not found.', 'lafu-lantern' ) ) );
		}
		$shipping = array();
		foreach ( (array) $request->get_param( 'shipping' ) as $item_id => $code ) {
			if ( '' !== (string) $code ) {
				$shipping[ (int) $item_id ] = sanitize_text_field( (string) $code );
			}
		}
		$only = array_filter( array_map( 'intval', (array) $request->get_param( 'items' ) ) );
		return self::out( Lafu_Lantern_Orders::place( $order, $shipping, sanitize_text_field( (string) $request->get_param( 'taxId' ) ), $only ) );
	}

	/**
	 * What can be ordered on AliExpress for an order, with shipping options per item.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function order_check( WP_REST_Request $request ) {
		$order = wc_get_order( (int) $request->get_param( 'orderId' ) );
		if ( ! $order ) {
			return self::out( Lafu_Lantern_Api::error( 'not_found', __( 'Order not found.', 'lafu-lantern' ) ) );
		}
		return self::out( Lafu_Lantern_Orders::check( $order ) );
	}

	/**
	 * Orders with AliExpress items for the Orders view, by queue state.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function orders( WP_REST_Request $request ) {
		$want   = sanitize_key( (string) $request->get_param( 'state' ) );
		$labels = Lafu_Lantern_Orders::queue_labels();
		$counts = array_fill_keys( array_keys( $labels ), 0 );
		$rows   = array();
		$orders = wc_get_orders(
			array(
				'type'         => 'shop_order',
				'limit'        => 300,
				'date_created' => '>' . ( time() - Lafu_Lantern_Tracking::KEEP_DAYS * DAY_IN_SECONDS ),
				'orderby'      => 'date',
				'order'        => 'DESC',
			)
		);
		foreach ( $orders as $order ) {
			$state = Lafu_Lantern_Orders::queue_state( $order );
			if ( '' === $state ) {
				continue;
			}
			++$counts[ $state ];
			if ( '' !== $want && $want !== $state ) {
				continue;
			}
			if ( count( $rows ) >= 100 ) {
				continue;
			}
			$created = $order->get_date_created();
			$items   = array();
			foreach ( Lafu_Lantern_Orders::lantern_items( $order ) as $i ) {
				$items[] = $i['quantity'] . ' × ' . $i['name'];
			}
			ob_start();
			Lafu_Lantern_Orders::render_records( Lafu_Lantern_Tracking::records( $order ) );
			$rows[] = array(
				'id'       => $order->get_id(),
				'number'   => $order->get_order_number(),
				'date'     => $created ? wc_format_datetime( $created ) : '',
				'customer' => trim( $order->get_formatted_billing_full_name() ),
				'country'  => $order->get_shipping_country() ? $order->get_shipping_country() : $order->get_billing_country(),
				'total'    => html_entity_decode( wp_strip_all_tags( $order->get_formatted_order_total() ), ENT_QUOTES, 'UTF-8' ),
				'state'    => $state,
				'label'    => $labels[ $state ],
				'items'    => $items,
				'error'    => (string) $order->get_meta( Lafu_Lantern_Orders::ERROR_META ),
				'records'  => (string) ob_get_clean(),
				'edit'     => $order->get_edit_order_url(),
				'canOrder' => in_array( $state, array( 'to_order', 'failed' ), true ) && $order->is_paid() && (bool) Lafu_Lantern_Orders::pending_items( $order ) && '' === (string) $order->get_meta( Lafu_Lantern_Orders::UNKNOWN ),
				'unknown'  => '' !== (string) $order->get_meta( Lafu_Lantern_Orders::UNKNOWN ),
			);
		}
		return self::out(
			array(
				'ok'     => true,
				'counts' => $counts,
				'labels' => $labels,
				'items'  => $rows,
			)
		);
	}

	/**
	 * The merchant checked AliExpress: the unanswered attempt did not create an order, so allow a retry.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function order_unknown( WP_REST_Request $request ) {
		$order = wc_get_order( (int) $request->get_param( 'orderId' ) );
		if ( ! $order ) {
			return self::out( Lafu_Lantern_Api::error( 'not_found', __( 'Order not found.', 'lafu-lantern' ) ) );
		}
		$order->delete_meta_data( Lafu_Lantern_Orders::UNKNOWN );
		$order->add_order_note( __( 'Checked on AliExpress: not ordered. The order can be sent again.', 'lafu-lantern' ) );
		$order->save();
		return self::out( array( 'ok' => true ) );
	}

	/**
	 * Check every AliExpress order of one shop order now.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function refresh( WP_REST_Request $request ) {
		$order = wc_get_order( (int) $request->get_param( 'orderId' ) );
		if ( ! $order ) {
			return self::out( Lafu_Lantern_Api::error( 'not_found', __( 'Order not found.', 'lafu-lantern' ) ) );
		}
		$results = array();
		foreach ( array_keys( Lafu_Lantern_Tracking::records( $order ) ) as $ae ) {
			$results[] = Lafu_Lantern_Tracking::refresh( $order, (string) $ae );
			$order     = wc_get_order( $order->get_id() );
		}
		ob_start();
		Lafu_Lantern_Orders::render_records( Lafu_Lantern_Tracking::records( $order ) );
		return self::out(
			array(
				'ok'      => ! in_array( 'quota', $results, true ),
				'message' => in_array( 'quota', $results, true ) ? __( 'Daily limit reached. Try again tomorrow.', 'lafu-lantern' ) : __( 'Status updated.', 'lafu-lantern' ),
				'records' => (string) ob_get_clean(),
			)
		);
	}

	/**
	 * Plan and today's usage, fresh.
	 *
	 * @return WP_REST_Response
	 */
	public static function usage() {
		return self::out( Lafu_Lantern_Api::usage( true ) );
	}

	/**
	 * Migration report.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function migrate_dry_run( WP_REST_Request $request ) {
		$m = Lafu_Lantern_Migration::get( sanitize_key( (string) $request->get_param( 'from' ) ) );
		if ( ! $m ) {
			return self::out( Lafu_Lantern_Api::error( 'not_found', __( 'Unknown plugin.', 'lafu-lantern' ) ) );
		}
		return self::out( array( 'ok' => true ) + $m->dry_run() );
	}

	/**
	 * One migration batch.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function migrate_batch( WP_REST_Request $request ) {
		$m = Lafu_Lantern_Migration::get( sanitize_key( (string) $request->get_param( 'from' ) ) );
		if ( ! $m ) {
			return self::out( Lafu_Lantern_Api::error( 'not_found', __( 'Unknown plugin.', 'lafu-lantern' ) ) );
		}
		return self::out( array( 'ok' => true ) + $m->apply_batch( max( 0, (int) $request->get_param( 'offset' ) ), Lafu_Lantern_Migration::BATCH ) );
	}

	/**
	 * Finish: order history and settings; the shop owner deactivates the other plugin themselves.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function migrate_finish( WP_REST_Request $request ) {
		$id = sanitize_key( (string) $request->get_param( 'from' ) );
		$m  = Lafu_Lantern_Migration::get( $id );
		if ( ! $m ) {
			return self::out( Lafu_Lantern_Api::error( 'not_found', __( 'Unknown plugin.', 'lafu-lantern' ) ) );
		}
		$lines = $m->apply_extras();
		if ( ! empty( $lines['more'] ) ) {
			return self::out(
				array(
					'ok'   => true,
					'more' => true,
				)
			);
		}
		if ( Lafu_Lantern_Migration::finish( $id ) ) {
			$lines[] = __( 'You can now deactivate the old plugin on the Plugins screen. Its data is kept, so you can go back.', 'lafu-lantern' );
		}
		return self::out(
			array(
				'ok'    => true,
				'lines' => $lines,
			)
		);
	}
}
