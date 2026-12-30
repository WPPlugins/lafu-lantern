<?php
/**
 * Apply to all products: put the pricing rules on every Lantern product at once, from the costs the
 * last sync stored (no AliExpress calls). A preview shows what would change first; the job runs in
 * the background in small steps, and changes bigger than the shop's limit can be held for review.
 *
 * @package LafuLantern
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reprice job.
 */
class Lafu_Lantern_Reprice {

	const OPTION = 'lafu_lantern_reprice';
	const HOOK   = 'lafu_lantern_reprice_step';
	const GROUP  = 'lafu-lantern';
	const BATCH  = 50; // Products per step (with their variants).
	const PAGE   = 50; // Products per preview request.

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'step' ) );
	}

	/**
	 * Lantern items with a stored AliExpress cost on a page of products: item id => product id.
	 *
	 * @param int[] $ids Product ids.
	 * @return array
	 */
	public static function items( array $ids ) {
		$out = array();
		foreach ( $ids as $pid ) {
			$product = wc_get_product( $pid );
			if ( ! $product ) {
				continue;
			}
			foreach ( $product->is_type( 'variable' ) ? $product->get_children() : array( $pid ) as $iid ) {
				if ( (float) get_post_meta( $iid, '_lantern_cost', true ) > 0 ) {
					$out[ (int) $iid ] = (int) $pid;
				}
			}
		}
		return $out;
	}

	/**
	 * What one item costs you and what the rules make of it.
	 *
	 * @param int   $iid Item.
	 * @param int   $pid Product.
	 * @param array $s   Pricing settings.
	 * @return array landed (by the settings), real (with shipping, VAT and duty always), price.
	 */
	public static function target( $iid, $pid, array $s ) {
		$fee      = (string) get_post_meta( $pid, '_lantern_ship_cost', true );
		$shipping = array(
			'fee'       => '' === $fee ? -1 : (float) $fee,
			'shipsFrom' => 'CN',
		);
		$v        = array(
			'price'     => (float) get_post_meta( $iid, '_lantern_cost', true ),
			'shipsFrom' => (string) get_post_meta( $iid, '_lantern_ships_from', true ),
		);
		$from     = '' !== $v['shipsFrom'] ? $v['shipsFrom'] : 'CN';
		$real     = array_merge(
			$s,
			array(
				'include_shipping' => true,
				'vat'              => true,
				'duty'             => true,
			)
		);
		return array(
			'landed' => Lafu_Lantern_Pricing::landed_cost( $v['price'], $shipping['fee'], $from, $s ),
			'real'   => Lafu_Lantern_Pricing::landed_cost( $v['price'], $shipping['fee'], $from, $real ),
			'price'  => Lafu_Lantern_Importer::target_price( $v, $shipping, $s ),
		);
	}

	/**
	 * What applying these settings would do to the shop, one page of products per call so a large
	 * shop never loads everything at once. The admin screen adds the pages up. Nothing is changed.
	 *
	 * @param array $s     Pricing settings (saved or from the form).
	 * @param int   $after Last product id of the page before (0 for the first page).
	 * @return array Counts for this page, the raw changes and margins (chg, mnow, mnew), top, next (0 when done), total (first page only).
	 */
	public static function preview( array $s, $after = 0 ) {
		$after = max( 0, (int) $after );
		$ids   = Lafu_Lantern_Batch::ids( $after, self::PAGE );
		$limit = (int) Lafu_Lantern_Sync::settings()['max_jump'];
		$out   = array(
			'ok'       => true,
			'items'    => 0,
			'locked'   => 0,
			'up'       => 0,
			'down'     => 0,
			'same'     => 0,
			'over'     => 0,
			'lossNow'  => 0,
			'lossNew'  => 0,
			'held'     => count( Lafu_Lantern_Sync::held_ids() ),
			'limit'    => $limit,
			'currency' => get_woocommerce_currency(),
		);
		$chg   = array();
		$mnow  = array();
		$mnew  = array();
		$top   = array();
		foreach ( self::items( $ids ) as $iid => $pid ) {
			if ( 'yes' === get_post_meta( $iid, '_lantern_lock_price', true ) ) {
				++$out['locked'];
				continue;
			}
			$item = wc_get_product( $iid );
			if ( ! $item ) {
				continue;
			}
			++$out['items'];
			$t   = self::target( $iid, $pid, $s );
			$now = (float) $item->get_price( 'edit' );
			$new = (float) $t['price'];
			// Margin on what AliExpress really charges (shipping, VAT and duty), whatever the settings.
			$m1              = Lafu_Lantern_Pricing::margin( $now, $t['real'] );
			$m2              = Lafu_Lantern_Pricing::margin( $new, $t['real'] );
			$m1              = null === $m1 ? -100 : $m1;
			$m2              = null === $m2 ? -100 : $m2;
			$out['lossNow'] += $m1 < 0 ? 1 : 0;
			$out['lossNew'] += $m2 < 0 ? 1 : 0;
			$mnow[]          = $m1;
			$mnew[]          = $m2;
			if ( abs( $new - $now ) < 0.005 ) {
				++$out['same'];
				continue;
			}
			$pct   = $now > 0 ? ( $new - $now ) / $now * 100 : 100;
			$chg[] = $pct;
			++$out[ $new > $now ? 'up' : 'down' ];
			if ( $limit > 0 && abs( $pct ) > $limit ) {
				++$out['over'];
			}
			$top[] = array(
				'name' => $item->get_name(),
				'url'  => (string) get_edit_post_link( $pid, 'raw' ),
				'now'  => $now,
				'new'  => $new,
				'pct'  => round( $pct ),
			);
		}
		usort(
			$top,
			static function ( $a, $b ) {
				return abs( $b['pct'] ) <=> abs( $a['pct'] );
			}
		);
		$out['top']  = array_slice( $top, 0, 8 );
		$out['chg']  = array_map( 'round', $chg );
		$out['mnow'] = array_map( 'round', $mnow );
		$out['mnew'] = array_map( 'round', $mnew );
		$out['next'] = count( $ids ) < self::PAGE ? 0 : (int) end( $ids );
		$out['read'] = count( $ids );
		if ( 0 === $after ) {
			$out['total'] = Lafu_Lantern_Batch::count();
		}
		return $out;
	}

	/**
	 * Start applying the saved pricing to every product.
	 *
	 * @param bool $hold Keep changes bigger than the sync limit for review instead of applying them.
	 * @return array status
	 */
	public static function start( $hold ) {
		$job = self::job();
		if ( 'running' === $job['status'] ) {
			return self::status();
		}
		$total = Lafu_Lantern_Batch::count();
		update_option(
			self::OPTION,
			array(
				'status'  => $total ? 'running' : 'done',
				'after'   => 0,
				'pos'     => 0,
				'total'   => $total,
				'changed' => 0,
				'held'    => 0,
				'hold'    => (bool) $hold,
				'started' => time(),
				'ended'   => $total ? 0 : time(),
			),
			false
		);
		if ( $total ) {
			self::schedule( 1 );
		}
		return self::status();
	}

	/**
	 * Stop a running job (prices already changed stay).
	 *
	 * @return array status
	 */
	public static function cancel() {
		$job = self::job();
		if ( 'running' === $job['status'] ) {
			$job['status'] = 'cancelled';
			$job['ended']  = time();
			update_option( self::OPTION, $job, false );
		}
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::HOOK, array(), self::GROUP );
		}
		return self::status();
	}

	/**
	 * Progress.
	 *
	 * @return array
	 */
	public static function status() {
		$job = self::job();
		return array(
			'ok'      => true,
			'status'  => (string) $job['status'],
			'done'    => (int) $job['pos'],
			'total'   => (int) $job['total'],
			'changed' => (int) $job['changed'],
			'held'    => (int) $job['held'],
			'ended'   => (int) $job['ended'],
		);
	}

	/**
	 * The stored job.
	 *
	 * @return array
	 */
	private static function job() {
		$job = get_option( self::OPTION, array() );
		return array_merge(
			array(
				'status'  => '',
				'after'   => 0,
				'pos'     => 0,
				'total'   => 0,
				'changed' => 0,
				'held'    => 0,
				'hold'    => true,
				'started' => 0,
				'ended'   => 0,
			),
			is_array( $job ) ? $job : array()
		);
	}

	/**
	 * Schedule the next step.
	 *
	 * @param int $delay Seconds.
	 */
	private static function schedule( $delay ) {
		if ( ! function_exists( 'as_schedule_single_action' ) ) {
			return;
		}
		as_unschedule_all_actions( self::HOOK, array(), self::GROUP );
		as_schedule_single_action( time() + max( 1, (int) $delay ), self::HOOK, array(), self::GROUP );
	}

	/**
	 * One step: reprice the next items.
	 */
	public static function step() {
		$job = self::job();
		if ( 'running' !== $job['status'] ) {
			return;
		}
		$s       = Lafu_Lantern_Pricing::settings();
		$limit   = $job['hold'] ? (int) Lafu_Lantern_Sync::settings()['max_jump'] : 0;
		$parents = array();
		$slice   = Lafu_Lantern_Batch::ids( (int) $job['after'], self::BATCH );
		foreach ( array_keys( self::items( $slice ) ) as $iid ) {
			$item = wc_get_product( (int) $iid );
			if ( ! $item || 'yes' === get_post_meta( $item->get_id(), '_lantern_lock_price', true ) ) {
				continue;
			}
			$pid = $item->is_type( 'variation' ) ? $item->get_parent_id() : $item->get_id();
			$t   = self::target( $item->get_id(), $pid, $s );
			$now = (float) $item->get_price( 'edit' );
			if ( Lafu_Lantern_Sync::price_jump( $item->get_id(), $now, (float) $t['price'], $limit ) ) {
				++$job['held'];
				continue;
			}
			$compare = Lafu_Lantern_Pricing::compare_price( (float) $t['price'], $s );
			$regular = $compare > (float) $t['price'] ? $compare : (float) $t['price'];
			if ( abs( (float) $t['price'] - $now ) < 0.005 && abs( $regular - (float) $item->get_regular_price( 'edit' ) ) < 0.005 ) {
				continue; // Price and "was" price already right.
			}
			Lafu_Lantern_Importer::set_price( $item, (float) $t['price'], $s );
			$item->save();
			++$job['changed'];
			$parents[ $pid ] = true;
		}
		foreach ( array_keys( $parents ) as $pid ) {
			$product = wc_get_product( $pid );
			if ( $product && $product->is_type( 'variable' ) ) {
				WC_Product_Variable::sync( $pid );
			}
			wc_delete_product_transients( $pid );
		}
		$job['pos']   = (int) $job['pos'] + count( $slice );
		$job['after'] = $slice ? (int) end( $slice ) : (int) $job['after'];
		// Re-read: a cancel during the step wins.
		$latest = self::job();
		if ( 'running' !== $latest['status'] ) {
			return;
		}
		if ( count( $slice ) < self::BATCH ) {
			$job['status'] = 'done';
			$job['ended']  = time();
			$job['total']  = max( (int) $job['total'], (int) $job['pos'] );
			update_option( self::OPTION, $job, false );
			/* translators: 1: prices changed, 2: prices held */
			Lafu_Lantern_Sync::log( 0, sprintf( __( 'Pricing applied to all products: %1$d prices changed, %2$d held for your review.', 'lafu-lantern' ), (int) $job['changed'], (int) $job['held'] ) );
			return;
		}
		update_option( self::OPTION, $job, false );
		self::schedule( 2 );
	}
}
