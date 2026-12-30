<?php
/**
 * Move products from AliDropship (Woo plugin) to LAFU Lantern.
 *
 * @package Lafu_Lantern
 */

defined( 'ABSPATH' ) || exit;

/**
 * AliDropship keeps one row per product in `{prefix}adsw_ali_meta` (older versions `{prefix}ads_ali_meta`):
 * post_id, product_id (AliExpress id), productUrl, storeUrl, storeName. Products move with their
 * AliExpress id and store; variant ids come from the next sync, which matches variants by their
 * option values. Order history is not moved yet.
 */
class Lafu_Lantern_Migrator_AliDropship implements Lafu_Lantern_Migrator {

	/**
	 * Id.
	 *
	 * @return string
	 */
	public function id() {
		return 'alidropship';
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label() {
		return __( 'AliDropship', 'lafu-lantern' );
	}

	/**
	 * Which AliDropship table holds data: 'adsw' (current), 'ads' (older) or ''.
	 *
	 * @return string
	 */
	private function table() {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- one-off migration reads of AliDropship's own tables.
		if ( $wpdb->prefix . 'adsw_ali_meta' === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->prefix . 'adsw_ali_meta' ) )
			&& (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}adsw_ali_meta" ) > 0 ) {
			return 'adsw';
		}
		if ( $wpdb->prefix . 'ads_ali_meta' === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->prefix . 'ads_ali_meta' ) )
			&& (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}ads_ali_meta" ) > 0 ) {
			return 'ads';
		}
		// phpcs:enable
		return '';
	}

	/**
	 * One page of rows with a live WooCommerce product, lowest product id first.
	 *
	 * @param int $offset Offset.
	 * @param int $limit  Page size.
	 * @return array
	 */
	private function rows( $offset, $limit ) {
		global $wpdb;
		$table  = $this->table();
		$limit  = max( 1, (int) $limit );
		$offset = max( 0, (int) $offset );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- one-off migration read of AliDropship's own table, one page at a time.
		if ( 'adsw' === $table ) {
			return (array) $wpdb->get_results( $wpdb->prepare( "SELECT m.post_id, m.product_id, m.productUrl AS product_url, m.storeUrl AS store_url, m.storeName AS store_name FROM {$wpdb->prefix}adsw_ali_meta m JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type = 'product' ORDER BY m.post_id LIMIT %d OFFSET %d", $limit, $offset ) );
		}
		if ( 'ads' === $table ) {
			return (array) $wpdb->get_results( $wpdb->prepare( "SELECT m.post_id, m.product_id, m.productUrl AS product_url, m.storeUrl AS store_url, m.storeName AS store_name FROM {$wpdb->prefix}ads_ali_meta m JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type = 'product' ORDER BY m.post_id LIMIT %d OFFSET %d", $limit, $offset ) );
		}
		// phpcs:enable
		return array();
	}

	/**
	 * How many rows have a live WooCommerce product, and how many of them Lantern already has.
	 *
	 * @return array total, already
	 */
	private function counts() {
		global $wpdb;
		$table = $this->table();
		$out   = array(
			'total'   => 0,
			'already' => 0,
		);
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- one-off migration counts of AliDropship's own table.
		if ( 'adsw' === $table ) {
			$out['total']   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}adsw_ali_meta m JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type = 'product'" );
			$out['already'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}adsw_ali_meta m JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type = 'product' JOIN {$wpdb->postmeta} l ON l.post_id = m.post_id AND l.meta_key = %s AND l.meta_value <> ''", '_lantern_ae_id' ) );
		} elseif ( 'ads' === $table ) {
			$out['total']   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}ads_ali_meta m JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type = 'product'" );
			$out['already'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}ads_ali_meta m JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type = 'product' JOIN {$wpdb->postmeta} l ON l.post_id = m.post_id AND l.meta_key = %s AND l.meta_value <> ''", '_lantern_ae_id' ) );
		}
		// phpcs:enable
		return $out;
	}

	/**
	 * Data found.
	 *
	 * @return bool
	 */
	public function detect() {
		return '' !== $this->table();
	}

	/**
	 * Plugin file.
	 *
	 * @return string
	 */
	public function plugin_file() {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		foreach ( array( 'alidropship-woo/alidropship-woo.php', 'alidswoo/alidswoo.php' ) as $file ) {
			if ( is_plugin_active( $file ) ) {
				return $file;
			}
		}
		return '';
	}

	/**
	 * Report.
	 *
	 * @return array
	 */
	public function dry_run() {
		$counts = $this->counts();
		return array(
			'products'        => $counts['total'],
			'variations'      => 0,
			'alreadyMigrated' => $counts['already'],
			'orderItems'      => 0,
			'settings'        => array( __( 'Price rules are not moved from AliDropship. Set them in Pricing.', 'lafu-lantern' ) ),
			'warnings'        => array( __( 'Variant ids are filled in by the first sync. Order history stays in AliDropship.', 'lafu-lantern' ) ),
		);
	}

	/**
	 * Migrate a batch.
	 *
	 * @param int $offset Offset.
	 * @param int $limit  Size.
	 * @return array
	 */
	public function apply_batch( $offset, $limit ) {
		$counts   = $this->counts();
		$batch    = $this->rows( $offset, $limit );
		$migrated = 0;
		$skipped  = 0;
		foreach ( $batch as $row ) {
			$post_id = (int) $row->post_id;
			$ae_id   = preg_replace( '/\D/', '', (string) $row->product_id );
			if ( '' === $ae_id || '' !== (string) get_post_meta( $post_id, '_lantern_ae_id', true ) ) {
				++$skipped;
				continue;
			}
			update_post_meta( $post_id, '_lantern_ae_id', $ae_id );
			update_post_meta( $post_id, '_lantern_ae_url', esc_url_raw( '' !== (string) $row->product_url ? (string) $row->product_url : 'https://www.aliexpress.com/item/' . $ae_id . '.html' ) );
			update_post_meta( $post_id, '_lantern_sync', '1' );
			update_post_meta( $post_id, '_lantern_source', 'alidropship' );
			update_post_meta( $post_id, '_lantern_last_sync', 0 );
			// AliDropship keeps store links without a scheme (//www.aliexpress.com/store/5602031).
			$store_url = (string) $row->store_url;
			$store_url = 0 === strpos( $store_url, '//' ) ? 'https:' . $store_url : $store_url;
			update_post_meta(
				$post_id,
				'_lantern_store',
				array(
					'id'   => preg_match( '#/store/(\d+)#', $store_url, $m ) ? $m[1] : '',
					'name' => (string) $row->store_name,
					'url'  => esc_url_raw( $store_url ),
				)
			);
			++$migrated;
		}
		$next = $offset + count( $batch );
		return array(
			'migrated' => $migrated,
			'skipped'  => $skipped,
			'total'    => $counts['total'],
			'next'     => count( $batch ) === (int) $limit && $next < $counts['total'] ? $next : null,
		);
	}

	/**
	 * Nothing else moves yet.
	 *
	 * @return array
	 */
	public function apply_extras() {
		return array();
	}
}
