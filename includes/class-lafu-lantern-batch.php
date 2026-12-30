<?php
/**
 * Lantern products in small pages, so no request ever loads the whole catalogue: background jobs
 * and previews walk the products by id, one page at a time.
 *
 * @package LafuLantern
 */

defined( 'ABSPATH' ) || exit;

/**
 * Paged product reads.
 */
class Lafu_Lantern_Batch {

	/**
	 * Largest page any caller may ask for.
	 */
	const MAX = 200;

	/**
	 * Id floor for the running query (see where()).
	 *
	 * @var int
	 */
	private static $after = 0;

	/**
	 * Query args for Lantern products.
	 *
	 * @param bool $variable_only Only products with variants.
	 * @return array
	 */
	private static function args( $variable_only ) {
		$args = array(
			'post_type'        => 'product',
			'post_status'      => array( 'publish', 'private', 'draft', 'pending' ),
			'fields'           => 'ids',
			'meta_key'         => '_lantern_ae_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Lantern products only, one page at a time.
			'suppress_filters' => false,
		);
		if ( $variable_only ) {
			$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- variable products only, one page at a time.
				array(
					'taxonomy' => 'product_type',
					'field'    => 'slug',
					'terms'    => 'variable',
				),
			);
		}
		return $args;
	}

	/**
	 * The next page of Lantern products after an id, lowest id first.
	 *
	 * @param int  $after         Last id of the page before (0 to start).
	 * @param int  $limit         Page size, at most MAX.
	 * @param bool $variable_only Only products with variants.
	 * @return int[]
	 */
	public static function ids( $after, $limit, $variable_only = false ) {
		self::$after = max( 0, (int) $after );
		add_filter( 'posts_where', array( __CLASS__, 'where' ), 10, 2 );
		$query = new WP_Query(
			array_merge(
				self::args( $variable_only ),
				array(
					'posts_per_page' => max( 1, min( self::MAX, (int) $limit ) ),
					'orderby'        => 'ID',
					'order'          => 'ASC',
					'no_found_rows'  => true,
					'lafu_ln_after'  => true,
				)
			)
		);
		remove_filter( 'posts_where', array( __CLASS__, 'where' ), 10 );
		return array_map( 'intval', (array) $query->posts );
	}

	/**
	 * How many Lantern products there are (one COUNT, no rows loaded).
	 *
	 * @param bool $variable_only Only products with variants.
	 * @return int
	 */
	public static function count( $variable_only = false ) {
		$query = new WP_Query(
			array_merge(
				self::args( $variable_only ),
				array(
					'posts_per_page' => 1,
					'no_found_rows'  => false,
				)
			)
		);
		return (int) $query->found_posts;
	}

	/**
	 * Adds "ID > after" to the page query only.
	 *
	 * @param string   $where SQL.
	 * @param WP_Query $query Query.
	 * @return string
	 */
	public static function where( $where, $query ) {
		global $wpdb;
		if ( $query instanceof WP_Query && $query->get( 'lafu_ln_after' ) ) {
			$where .= $wpdb->prepare( " AND {$wpdb->posts}.ID > %d", self::$after );
		}
		return $where;
	}
}
