<?php
/**
 * Scheduled price and stock sync.
 *
 * @package Lafu_Lantern
 */

defined( 'ABSPATH' ) || exit;

/**
 * Every run (Action Scheduler, hourly by default) takes the products that waited longest, asks
 * AliExpress for each and updates cost, price and stock. It never spends more than half of what is
 * left of the plan's daily requests, so search, import and orders always have room. A product that
 * AliExpress no longer sells goes out of stock; nothing is deleted. Changes go to a short log.
 */
class Lafu_Lantern_Sync {

	/**
	 * Re-check a product's shipping fee this often (seconds).
	 */
	const SHIP_RECHECK = 604800;

	const HOOK       = 'lafu_lantern_sync_batch';
	const GROUP      = 'lafu-lantern';
	const OPTION     = 'lafu_lantern_sync';
	const LOG_OPTION = 'lafu_lantern_log';
	const LOG_MAX    = 300;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'run_batch' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
	}

	/**
	 * Settings with defaults.
	 *
	 * Two independent switches: sync_stock (stock follows AliExpress) and update_price (prices follow
	 * AliExpress through your pricing rules). `enabled` is true when either is on. Saves from before
	 * 1.3 only had `enabled` (stock, and prices when update_price) and are read the same way.
	 *
	 * @return array enabled, sync_stock, update_price, interval (hours), batch, max_jump (percent; 0 = no limit).
	 */
	public static function settings() {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		if ( ! isset( $saved['sync_stock'] ) && isset( $saved['enabled'] ) ) {
			$saved['sync_stock'] = ! empty( $saved['enabled'] );
			if ( empty( $saved['enabled'] ) ) {
				$saved['update_price'] = false;
			}
		}
		$s            = array_merge(
			array(
				'sync_stock'   => true,
				'update_price' => true,
				'interval'     => 1,
				'batch'        => 25,
				'max_jump'     => 30,
			),
			$saved
		);
		$s['enabled'] = ! empty( $s['sync_stock'] ) || ! empty( $s['update_price'] );
		return $s;
	}

	/**
	 * Save settings.
	 *
	 * @param array $input Raw input.
	 */
	public static function save( array $input ) {
		update_option(
			self::OPTION,
			array(
				'sync_stock'   => ! empty( $input['sync_stock'] ),
				'interval'     => in_array( (int) ( isset( $input['interval'] ) ? $input['interval'] : 1 ), array( 1, 3, 6, 12, 24 ), true ) ? (int) $input['interval'] : 1,
				'batch'        => min( 200, max( 1, (int) ( isset( $input['batch'] ) ? $input['batch'] : 25 ) ) ),
				'update_price' => ! empty( $input['update_price'] ),
				'max_jump'     => in_array( (int) ( isset( $input['max_jump'] ) ? $input['max_jump'] : 30 ), array( 0, 15, 30, 50, 100 ), true ) ? (int) $input['max_jump'] : 30,
			),
			false
		);
		self::unschedule();
		self::schedule();
	}

	/**
	 * Activation: schedule the first run.
	 */
	public static function activate() {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			self::schedule();
		}
	}

	/**
	 * Deactivation: stop the runs.
	 */
	public static function deactivate() {
		self::unschedule();
		wp_clear_scheduled_hook( Lafu_Lantern_Account::REFRESH_HOOK );
		wp_clear_scheduled_hook( Lafu_Lantern_Tracking::HOOK );
	}

	/**
	 * Keep one recurring action while sync is on.
	 */
	public static function schedule() {
		if ( ! function_exists( 'as_has_scheduled_action' ) ) {
			return;
		}
		$s = self::settings();
		if ( empty( $s['enabled'] ) ) {
			return;
		}
		if ( ! as_has_scheduled_action( self::HOOK, array(), self::GROUP ) ) {
			as_schedule_recurring_action( time() + 5 * MINUTE_IN_SECONDS, (int) $s['interval'] * HOUR_IN_SECONDS, self::HOOK, array(), self::GROUP );
		}
	}

	/**
	 * Remove the recurring action.
	 */
	public static function unschedule() {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::HOOK, array(), self::GROUP );
		}
	}

	/**
	 * One scheduled run.
	 *
	 * @return array synced, changed, budget.
	 */
	public static function run_batch() {
		$s = self::settings();
		if ( empty( $s['enabled'] ) || '' === Lafu_Lantern_Account::access_token() ) {
			return array(
				'synced'  => 0,
				'changed' => 0,
				'budget'  => 0,
			);
		}
		$usage  = Lafu_Lantern_Api::usage( true );
		$left   = ! empty( $usage['ok'] ) ? (int) $usage['remainingToday'] : 0;
		$budget = min( (int) $s['batch'], (int) floor( $left / 2 ) );
		$synced = 0;
		$change = 0;
		$errors = 0;
		foreach ( self::due_products( $budget ) as $i => $product_id ) {
			if ( $i > 0 ) {
				// About one request a second: a background run never needs to be fast, and it stays
				// clear of per-IP limits between the shop and the Lantern service.
				usleep( 1100000 );
			}
			if ( function_exists( 'set_time_limit' ) ) {
				set_time_limit( 60 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- long background run, one product at a time.
			}
			$result = self::sync_product( $product_id );
			if ( 'quota' === $result ) {
				break;
			}
			$errors = 'error' === $result ? $errors + 1 : 0;
			if ( $errors >= 3 ) {
				break; // The service is not answering; try again next run.
			}
			++$synced;
			if ( 'changed' === $result ) {
				++$change;
			}
		}
		return array(
			'synced'  => $synced,
			'changed' => $change,
			'budget'  => $budget,
		);
	}

	/**
	 * Synced products that waited longest.
	 *
	 * @param int $limit Max.
	 * @return int[]
	 */
	public static function due_products( $limit ) {
		if ( $limit < 1 ) {
			return array();
		}
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => 'product',
					'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
					'fields'         => 'ids',
					'posts_per_page' => $limit,
					'meta_key'       => '_lantern_last_sync', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- small batch, ordered by last sync.
					'orderby'        => 'meta_value_num',
					'order'          => 'ASC',
					'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- see above.
						array(
							'key'   => '_lantern_sync',
							'value' => '1',
						),
					),
				)
			)
		);
	}

	/**
	 * Sync one product.
	 *
	 * @param int  $product_id Product.
	 * @param bool $manual     Started by the admin ("Sync now"): accepts a held price jump.
	 * @return string changed, same, gone, error or quota.
	 */
	public static function sync_product( $product_id, $manual = false ) {
		$ae_id   = (string) get_post_meta( $product_id, '_lantern_ae_id', true );
		$product = wc_get_product( $product_id );
		if ( '' === $ae_id || ! $product ) {
			return 'error';
		}
		$settings = Lafu_Lantern_Pricing::settings();
		$answer   = Lafu_Lantern_Api::call(
			'product',
			array(
				'id'      => $ae_id,
				'country' => $settings['ship_to'],
			)
		);
		update_post_meta( $product_id, '_lantern_last_sync', time() );
		if ( empty( $answer['ok'] ) ) {
			$error = isset( $answer['error'] ) ? (string) $answer['error'] : '';
			if ( 'quota' === $error ) {
				return 'quota';
			}
			if ( 'not_found' === $error && ! empty( self::settings()['sync_stock'] ) && 'yes' !== get_post_meta( $product_id, Lafu_Lantern_Product_Tab::KEEP_STOCK, true ) ) {
				self::mark_gone( $product );
				return 'gone';
			}
			self::log( $product_id, isset( $answer['message'] ) ? (string) $answer['message'] : __( 'Sync failed.', 'lafu-lantern' ) );
			return 'error';
		}
		$by_sku = array();
		foreach ( (array) $answer['product']['variants'] as $v ) {
			$by_sku[ (string) $v['skuId'] ] = $v;
		}
		// Shipping in the price: check the real fee to the shop's country once a week (one call), with
		// the method orders use. Products moved from another plugin get theirs on the first sync.
		$checked = (int) get_post_meta( $product_id, '_lantern_ship_checked', true );
		if ( ! empty( $settings['include_shipping'] ) && $checked < time() - self::SHIP_RECHECK ) {
			$first = (array) reset( $answer['product']['variants'] );
			$opt   = Lafu_Lantern_Importer::shipping_for( $ae_id, isset( $first['skuId'] ) ? (string) $first['skuId'] : '', (string) get_post_meta( $product_id, '_lantern_ship_code', true ) );
			if ( ! $manual ) {
				usleep( 1100000 ); // Second call for this product: keep the batch under the per-minute limit.
			}
			if ( $opt ) {
				Lafu_Lantern_Importer::store_shipping( $product_id, $opt );
			} else {
				update_post_meta( $product_id, '_lantern_ship_checked', time() - self::SHIP_RECHECK + DAY_IN_SECONDS ); // Try again tomorrow.
			}
		}
		$shipping = array(
			'fee'       => '' === (string) get_post_meta( $product_id, '_lantern_ship_cost', true ) ? -1 : (float) get_post_meta( $product_id, '_lantern_ship_cost', true ),
			'shipsFrom' => 'CN',
		);
		$s        = self::settings();
		if ( 'yes' === get_post_meta( $product_id, Lafu_Lantern_Product_Tab::KEEP_STOCK, true ) ) {
			$s['sync_stock'] = false; // "Keep my stock" on this product.
		}
		$changed = array();
		$items   = $product->is_type( 'variable' ) ? array_map( 'wc_get_product', $product->get_children() ) : array( $product );
		foreach ( array_filter( $items ) as $item ) {
			$sku_id = (string) get_post_meta( $item->get_id(), '_lantern_sku_id', true );
			$old    = array(
				'price' => (string) $item->get_price( 'edit' ),
				'stock' => (int) $item->get_stock_quantity( 'edit' ),
			);
			if ( '' === $sku_id ) {
				$sku_id = self::match_variant( $item, (array) $answer['product']['variants'], count( $items ) );
				if ( '' === $sku_id ) {
					continue; // Unknown variant (e.g. migrated without ids): leave it as it is.
				}
				Lafu_Lantern_Importer::item_meta( $item->get_id(), $by_sku[ $sku_id ] );
			}
			if ( ! isset( $by_sku[ $sku_id ] ) ) {
				if ( ! empty( $s['sync_stock'] ) && 'outofstock' !== $item->get_stock_status( 'edit' ) ) {
					$item->set_stock_quantity( 0 );
					$item->set_stock_status( 'outofstock' );
					$item->save();
					$changed[] = sprintf( '%s: %s', $item->get_name(), __( 'no longer on AliExpress, out of stock', 'lafu-lantern' ) );
				}
				continue;
			}
			$v      = $by_sku[ $sku_id ];
			$locked = 'yes' === get_post_meta( $item->get_id(), '_lantern_lock_price', true );
			$held   = ! empty( $s['update_price'] ) && ! $locked ? self::price_jump( $item->get_id(), (float) $item->get_price( 'edit' ), Lafu_Lantern_Importer::target_price( $v, $shipping, $settings ), $manual ? 0 : (int) $s['max_jump'] ) : null;
			if ( $held && empty( $held['logged'] ) ) {
				/* translators: 1: item, 2: price now, 3: new price */
				$changed[] = sprintf( __( '%1$s: price would change %2$s → %3$s, more than your limit, so it was kept. Press Sync now on the product, or Apply to all products in Pricing, to take it.', 'lafu-lantern' ), $item->get_name(), wc_format_decimal( $held['old'], 2 ), wc_format_decimal( $held['new'], 2 ) );
			}
			if ( ! empty( $s['update_price'] ) && ! $held && ! $locked ) {
				$stock_before = array( $item->get_manage_stock( 'edit' ), $item->get_stock_quantity( 'edit' ), $item->get_stock_status( 'edit' ) );
				Lafu_Lantern_Importer::apply_item( $item, $v, $shipping, $settings );
				if ( empty( $s['sync_stock'] ) ) {
					// Prices only: apply_item also sets stock, so put it back.
					$item->set_manage_stock( $stock_before[0] );
					$item->set_stock_quantity( $stock_before[1] );
					$item->set_stock_status( $stock_before[2] );
				}
			} elseif ( ! empty( $s['sync_stock'] ) ) {
				$item->set_manage_stock( true );
				$item->set_stock_quantity( max( 0, (int) $v['stock'] ) );
				$item->set_stock_status( (int) $v['stock'] > 0 ? 'instock' : 'outofstock' );
			}
			$item->save();
			update_post_meta( $item->get_id(), '_lantern_cost', (float) $v['price'] );
			$new = array(
				'price' => (string) $item->get_price( 'edit' ),
				'stock' => (int) $item->get_stock_quantity( 'edit' ),
			);
			if ( $old['price'] !== $new['price'] ) {
				/* translators: 1: item, 2: old price, 3: new price */
				$changed[] = sprintf( __( '%1$s: price %2$s → %3$s', 'lafu-lantern' ), $item->get_name(), $old['price'], $new['price'] );
			}
			if ( ( $old['stock'] > 0 ) !== ( $new['stock'] > 0 ) ) {
				/* translators: 1: item, 2: new stock */
				$changed[] = sprintf( __( '%1$s: stock %2$d', 'lafu-lantern' ), $item->get_name(), $new['stock'] );
			}
		}
		if ( $product->is_type( 'variable' ) ) {
			WC_Product_Variable::sync( $product_id );
		}
		wc_delete_product_transients( $product_id );
		if ( $changed ) {
			self::log( $product_id, implode( '; ', array_slice( $changed, 0, 6 ) ) );
			return 'changed';
		}
		return 'same';
	}

	/**
	 * AliExpress variant for an item that has no variant id yet: a simple product takes the single (or
	 * cheapest in-stock) variant; a variation the one whose option values all match its attributes.
	 *
	 * @param WC_Product $item     Product or variation.
	 * @param array      $variants Variants from the service.
	 * @param int        $count    Items in the product.
	 * @return string Sku id or ''.
	 */
	public static function match_variant( $item, array $variants, $count ) {
		if ( ! $item->is_type( 'variation' ) ) {
			if ( 1 === $count && $variants ) {
				$best = Lafu_Lantern_Importer::best_variant( $variants );
				return (string) $best['skuId'];
			}
			return '';
		}
		$mine = array_map(
			static function ( $v ) {
				return strtolower( trim( (string) $v ) );
			},
			array_values( array_filter( (array) $item->get_attributes() ) )
		);
		if ( ! $mine ) {
			return '';
		}
		foreach ( $variants as $v ) {
			$theirs = array_map(
				static function ( $o ) {
					return strtolower( trim( (string) $o ) );
				},
				array_values( (array) $v['options'] )
			);
			if ( count( $theirs ) === count( $mine ) && ! array_diff( $mine, $theirs ) ) {
				return (string) $v['skuId'];
			}
		}
		return '';
	}

	/**
	 * Price-jump guard: when the shop price would move more than $max_jump percent (a new AliExpress
	 * cost, shipping, VAT or a pricing rule change), keep the price and remember the change for the
	 * shop owner. Sync now on the product, or Apply to all products, takes it.
	 *
	 * @param int   $item_id  Product or variation.
	 * @param float $now      Shop price now.
	 * @param float $target   Shop price by the rules.
	 * @param int   $max_jump Percent; 0 = no limit (also used to accept a held change).
	 * @return array|null old, new, at (and logged when the same change was held before) when held.
	 */
	public static function price_jump( $item_id, $now, $target, $max_jump ) {
		if ( $max_jump <= 0 || $now <= 0 || $target <= 0 || abs( $target - $now ) / $now * 100 <= $max_jump ) {
			delete_post_meta( $item_id, '_lantern_price_held' );
			return null;
		}
		$held = get_post_meta( $item_id, '_lantern_price_held', true );
		$same = is_array( $held ) && isset( $held['new'], $held['kind'] ) && abs( (float) $held['new'] - $target ) < 0.005;
		$hold = array(
			'kind' => 'price',
			'old'  => (float) $now,
			'new'  => (float) $target,
			'at'   => is_array( $held ) && isset( $held['at'] ) ? (int) $held['at'] : time(),
		);
		update_post_meta( $item_id, '_lantern_price_held', $hold );
		$hold['logged'] = $same; // Logged once, not on every sync.
		return $hold;
	}

	/**
	 * Items whose price is held.
	 *
	 * @param int $limit Most to return.
	 * @return int[] Item ids.
	 */
	public static function held_ids( $limit = 1000 ) {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => array( 'product', 'product_variation' ),
					'post_status'    => 'any',
					'posts_per_page' => $limit,
					'fields'         => 'ids',
					'meta_key'       => '_lantern_price_held', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- admin count only.
				)
			)
		);
	}

	/**
	 * AliExpress no longer sells the product: out of stock (never deleted), sync stays on in case it comes back.
	 *
	 * @param WC_Product $product Product.
	 */
	private static function mark_gone( $product ) {
		$items = $product->is_type( 'variable' ) ? array_map( 'wc_get_product', $product->get_children() ) : array( $product );
		foreach ( array_filter( $items ) as $item ) {
			$item->set_stock_quantity( 0 );
			$item->set_stock_status( 'outofstock' );
			$item->save();
		}
		if ( $product->is_type( 'variable' ) ) {
			WC_Product_Variable::sync( $product->get_id() );
		}
		self::log( $product->get_id(), __( 'AliExpress no longer sells this product. It is out of stock.', 'lafu-lantern' ) );
	}

	/**
	 * Add a line to the change log.
	 *
	 * @param int    $product_id Product.
	 * @param string $text       What happened.
	 */
	public static function log( $product_id, $text ) {
		$log = get_option( self::LOG_OPTION, array() );
		$log = is_array( $log ) ? $log : array();
		array_unshift(
			$log,
			array(
				'at'      => time(),
				'product' => (int) $product_id,
				'text'    => (string) $text,
			)
		);
		update_option( self::LOG_OPTION, array_slice( $log, 0, self::LOG_MAX ), false );
	}
}
