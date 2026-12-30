<?php
/**
 * Attribute map: AliExpress attribute names and values ("Color", "BK", "black color") onto the
 * shop's own global attributes and terms ("Colour": "Black"), or left out. Used at import, and a
 * background job puts it on products already in the shop. Variants keep their AliExpress SKU id
 * (_lantern_sku_id), so sync still finds them after a rename.
 *
 * @package LafuLantern
 */

defined( 'ABSPATH' ) || exit;

/**
 * Attribute map.
 */
class Lafu_Lantern_Attributes {

	const MAP       = 'lafu_lantern_attr_map';
	const SEEN      = 'lafu_lantern_attr_seen';
	const JOB       = 'lafu_lantern_attr_job';
	const HOOK      = 'lafu_lantern_attr_step';
	const SCAN      = 'lafu_lantern_attr_scan';
	const SCAN_HOOK = 'lafu_lantern_attr_scan_step';
	const GROUP     = 'lafu-lantern';
	const BATCH     = 25; // Products per step.
	const PAGE      = 50; // Products per preview request.

	const MAX_NAMES  = 80;
	const MAX_VALUES = 200;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'step' ) );
		add_action( self::SCAN_HOOK, array( __CLASS__, 'scan_step' ) );
	}

	/**
	 * Key for a name or value: lower case, trimmed, single spaces.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function key( $text ) {
		$text = trim( preg_replace( '/\s+/u', ' ', (string) $text ) );
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text ) : strtolower( $text );
	}

	/**
	 * The saved map: name key => do (keep|map|drop), tax, values (value key => term id).
	 *
	 * @return array
	 */
	public static function map() {
		$map = get_option( self::MAP, array() );
		return is_array( $map ) ? $map : array();
	}

	/**
	 * Attribute names and values seen on AliExpress products: name key => name, products, values (key => label, n).
	 *
	 * @return array
	 */
	public static function seen() {
		$seen = get_option( self::SEEN, array() );
		return is_array( $seen ) ? $seen : array();
	}

	/**
	 * Remember attribute names and values so the settings list fills itself.
	 *
	 * @param array $attributes List of name + values.
	 */
	public static function record( array $attributes ) {
		$seen = self::seen();
		foreach ( $attributes as $a ) {
			$name = trim( (string) ( isset( $a['name'] ) ? $a['name'] : '' ) );
			$k    = self::key( $name );
			if ( '' === $k ) {
				continue;
			}
			if ( ! isset( $seen[ $k ] ) ) {
				if ( count( $seen ) >= self::MAX_NAMES ) {
					continue;
				}
				$seen[ $k ] = array(
					'name'     => mb_substr( $name, 0, 80 ),
					'products' => 0,
					'values'   => array(),
				);
			}
			++$seen[ $k ]['products'];
			foreach ( (array) ( isset( $a['values'] ) ? $a['values'] : array() ) as $value ) {
				$vk = self::key( $value );
				if ( '' === $vk ) {
					continue;
				}
				if ( isset( $seen[ $k ]['values'][ $vk ] ) ) {
					++$seen[ $k ]['values'][ $vk ]['n'];
				} elseif ( count( $seen[ $k ]['values'] ) < self::MAX_VALUES ) {
					$seen[ $k ]['values'][ $vk ] = array(
						'label' => mb_substr( trim( (string) $value ), 0, 80 ),
						'n'     => 1,
					);
				}
			}
		}
		update_option( self::SEEN, $seen, false );
	}

	/**
	 * Fill the list from the AliExpress attributes of products already in the shop (local
	 * attributes of Lantern products). Runs in the background in small steps, never in a page load.
	 *
	 * @return array scan status
	 */
	public static function scan_start() {
		$scan = self::scan_status();
		if ( 'running' === $scan['status'] ) {
			return $scan;
		}
		$total = Lafu_Lantern_Batch::count( true );
		delete_option( self::SEEN );
		update_option(
			self::SCAN,
			array(
				'status' => $total ? 'running' : 'done',
				'after'  => 0,
				'done'   => 0,
				'total'  => $total,
			),
			false
		);
		if ( $total ) {
			self::schedule_hook( self::SCAN_HOOK, 1 );
		} else {
			update_option( self::SEEN . '_scanned', time(), false );
		}
		return self::scan_status();
	}

	/**
	 * Progress of the attribute scan.
	 *
	 * @return array status, done, total
	 */
	public static function scan_status() {
		$scan = get_option( self::SCAN, array() );
		$scan = array_merge(
			array(
				'status' => '',
				'after'  => 0,
				'done'   => 0,
				'total'  => 0,
			),
			is_array( $scan ) ? $scan : array()
		);
		return array(
			'status' => (string) $scan['status'],
			'after'  => (int) $scan['after'],
			'done'   => (int) $scan['done'],
			'total'  => (int) $scan['total'],
		);
	}

	/**
	 * One scan step: the attributes of the next products.
	 */
	public static function scan_step() {
		$scan = self::scan_status();
		if ( 'running' !== $scan['status'] ) {
			return;
		}
		$ids  = Lafu_Lantern_Batch::ids( $scan['after'], self::BATCH, true );
		$list = array();
		foreach ( $ids as $pid ) {
			$product = wc_get_product( $pid );
			if ( ! $product ) {
				continue;
			}
			foreach ( $product->get_attributes() as $attr ) {
				if ( $attr instanceof WC_Product_Attribute && ! $attr->is_taxonomy() ) {
					$list[] = array(
						'name'   => $attr->get_name(),
						'values' => $attr->get_options(),
					);
				}
			}
		}
		if ( $list ) {
			self::record( $list );
		}
		$scan['done'] += count( $ids );
		$scan['after'] = $ids ? (int) end( $ids ) : $scan['after'];
		if ( count( $ids ) < self::BATCH ) {
			$scan['status'] = 'done';
			update_option( self::SEEN . '_scanned', time(), false );
		}
		update_option( self::SCAN, $scan, false );
		if ( 'running' === $scan['status'] ) {
			self::schedule_hook( self::SCAN_HOOK, 1 );
		}
	}

	/**
	 * Global attributes of the shop: taxonomy => label.
	 *
	 * @return array
	 */
	public static function taxonomies() {
		$out = array();
		foreach ( wc_get_attribute_taxonomies() as $t ) {
			$out[ wc_attribute_taxonomy_name( $t->attribute_name ) ] = (string) $t->attribute_label;
		}
		asort( $out, SORT_NATURAL | SORT_FLAG_CASE );
		return $out;
	}

	/**
	 * Terms of a global attribute matching a search.
	 *
	 * @param string $tax   Taxonomy.
	 * @param string $q     Search.
	 * @param int[]  $ids   Also these term ids (labels of saved choices).
	 * @return array List of id + label.
	 */
	public static function terms( $tax, $q = '', array $ids = array() ) {
		if ( ! taxonomy_exists( $tax ) || 0 !== strpos( $tax, 'pa_' ) ) {
			return array();
		}
		$args = array(
			'taxonomy'   => $tax,
			'hide_empty' => false,
			'number'     => 30,
			'orderby'    => 'name',
		);
		if ( $ids ) {
			$args['include'] = array_map( 'absint', $ids );
			$args['number']  = 0;
		} elseif ( '' !== $q ) {
			$args['name__like'] = $q;
		}
		$out   = array();
		$terms = get_terms( $args );
		foreach ( is_wp_error( $terms ) ? array() : $terms as $t ) {
			$out[] = array(
				'id'    => (int) $t->term_id,
				'label' => (string) $t->name,
			);
		}
		return $out;
	}

	/**
	 * Save the map from the settings form.
	 *
	 * @param array $rows List of key (name key), do (keep|map|drop), tax, vk (value keys) and term (term ids, same order).
	 */
	public static function save( array $rows ) {
		$taxes = self::taxonomies();
		$seen  = self::seen();
		$map   = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['key'] ) ) {
				continue;
			}
			$k = self::key( $row['key'] );
			if ( ! isset( $seen[ $k ] ) ) {
				continue;
			}
			$do  = isset( $row['do'] ) ? sanitize_key( $row['do'] ) : 'keep';
			$tax = isset( $row['tax'] ) ? sanitize_key( $row['tax'] ) : '';
			if ( ! in_array( $do, array( 'map', 'drop' ), true ) || ( 'map' === $do && ! isset( $taxes[ $tax ] ) ) ) {
				continue; // Keep as is, or no shop attribute picked.
			}
			$entry = array( 'do' => $do );
			if ( 'map' === $do ) {
				$entry['tax']    = $tax;
				$entry['values'] = array();
				$vks             = isset( $row['vk'] ) ? (array) $row['vk'] : array();
				$terms           = isset( $row['term'] ) ? (array) $row['term'] : array();
				foreach ( $vks as $i => $vk ) {
					$vk      = self::key( $vk );
					$term_id = isset( $terms[ $i ] ) ? absint( $terms[ $i ] ) : 0;
					if ( $term_id && '' !== $vk && term_exists( $term_id, $tax ) ) {
						$entry['values'][ $vk ] = $term_id;
					}
				}
			}
			$map[ $k ] = $entry;
		}
		update_option( self::MAP, $map, false );
	}

	/**
	 * The term an AliExpress value becomes in a global attribute: the one picked in the map, else a
	 * term with the same name (case ignored), else a new term.
	 *
	 * @param string $tax    Taxonomy.
	 * @param array  $rule   Map entry.
	 * @param string $value  AliExpress value.
	 * @param bool   $create Create a missing term.
	 * @return WP_Term|null
	 */
	public static function term_for( $tax, array $rule, $value, $create = true ) {
		$vk = self::key( $value );
		if ( ! empty( $rule['values'][ $vk ] ) ) {
			$t = get_term( (int) $rule['values'][ $vk ], $tax );
			if ( $t instanceof WP_Term ) {
				return $t;
			}
		}
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return null;
		}
		$t = get_term_by( 'name', $value, $tax );
		if ( ! $t ) {
			$t = get_term_by( 'slug', sanitize_title( $value ), $tax );
		}
		if ( $t instanceof WP_Term ) {
			return $t;
		}
		if ( ! $create ) {
			return null;
		}
		$r = wp_insert_term( $value, $tax );
		if ( is_wp_error( $r ) ) {
			$id = $r->get_error_data( 'term_exists' );
			return $id ? get_term( (int) $id, $tax ) : null;
		}
		return get_term( (int) $r['term_id'], $tax );
	}

	/**
	 * How the map treats the attributes of one product being imported.
	 *
	 * @param array $attributes AliExpress attributes (name + values).
	 * @param array $variants   Variants that will be imported (options: name => value).
	 * @return array Per attribute: name, mode (local|tax), tax, terms (value => WP_Term). Dropped ones are left out.
	 */
	public static function resolve( array $attributes, array $variants ) {
		$map  = self::map();
		$out  = array();
		$drop = array();
		foreach ( $attributes as $a ) {
			$rule = isset( $map[ self::key( $a['name'] ) ] ) ? $map[ self::key( $a['name'] ) ] : null;
			if ( $rule && 'drop' === $rule['do'] ) {
				$drop[] = (string) $a['name'];
			}
		}
		// Leave out only what still leaves every variant different from the others.
		if ( $drop && ! self::still_unique( $variants, $drop ) ) {
			$drop = array();
		}
		foreach ( $attributes as $a ) {
			$name = (string) $a['name'];
			if ( in_array( $name, $drop, true ) ) {
				continue;
			}
			$rule = isset( $map[ self::key( $name ) ] ) ? $map[ self::key( $name ) ] : null;
			$row  = array(
				'name'  => $name,
				'mode'  => 'local',
				'tax'   => '',
				'terms' => array(),
			);
			if ( $rule && 'map' === $rule['do'] && taxonomy_exists( (string) $rule['tax'] ) ) {
				$terms = array();
				foreach ( (array) $a['values'] as $value ) {
					$t = self::term_for( $rule['tax'], $rule, $value );
					if ( ! $t ) {
						$terms = null;
						break;
					}
					$terms[ (string) $value ] = $t;
				}
				if ( null !== $terms ) {
					$row['mode']  = 'tax';
					$row['tax']   = (string) $rule['tax'];
					$row['terms'] = $terms;
				}
			}
			$out[] = $row;
		}
		return $out;
	}

	/**
	 * Every variant still differs from the others without these attributes.
	 *
	 * @param array    $variants Variants (options: name => value).
	 * @param string[] $without  Attribute names left out.
	 * @return bool
	 */
	public static function still_unique( array $variants, array $without ) {
		$keys = array();
		foreach ( $variants as $v ) {
			$opts = array();
			foreach ( (array) ( isset( $v['options'] ) ? $v['options'] : array() ) as $name => $value ) {
				if ( ! in_array( (string) $name, $without, true ) ) {
					$opts[ self::key( $name ) ] = self::key( $value );
				}
			}
			ksort( $opts );
			$keys[] = wp_json_encode( $opts );
		}
		return count( $keys ) === count( array_unique( $keys ) );
	}

	/* ------------------------------------------------ Products already in the shop */

	/**
	 * Put the map on one product already in the shop. Local attributes that the map turns into a
	 * global attribute are converted (variations too); ones the map leaves out are removed when the
	 * variations stay different. Global attributes are left as they are, so running it again changes
	 * nothing.
	 *
	 * @param int  $pid Product.
	 * @param bool $dry Only count.
	 * @return int Attributes changed.
	 */
	public static function apply_product( $pid, $dry = false ) {
		$product = wc_get_product( $pid );
		if ( ! $product || ! $product->is_type( 'variable' ) ) {
			return 0;
		}
		$map        = self::map();
		$attributes = $product->get_attributes();
		$variations = array_filter( array_map( 'wc_get_product', $product->get_children() ) );
		$changed    = 0;
		$renames    = array(); // Old variation key => array( new key, value => slug ).
		$drops      = array();
		foreach ( $attributes as $slot => $attr ) {
			if ( ! $attr instanceof WC_Product_Attribute || $attr->is_taxonomy() ) {
				continue;
			}
			$rule = isset( $map[ self::key( $attr->get_name() ) ] ) ? $map[ self::key( $attr->get_name() ) ] : null;
			if ( ! $rule ) {
				continue;
			}
			$old_key = sanitize_title( $attr->get_name() );
			if ( 'drop' === $rule['do'] ) {
				$drops[ $slot ] = $old_key;
				continue;
			}
			if ( 'map' !== $rule['do'] || ! taxonomy_exists( (string) $rule['tax'] ) || isset( $attributes[ $rule['tax'] ] ) ) {
				continue; // The product already has that global attribute: leave it to the shop.
			}
			$slugs = array();
			$ids   = array();
			foreach ( $attr->get_options() as $value ) {
				$t = self::term_for( $rule['tax'], $rule, $value, ! $dry );
				if ( ! $t && ! $dry ) {
					continue 2;
				}
				$slugs[ self::key( $value ) ] = $t ? $t->slug : sanitize_title( $value );
				if ( $t ) {
					$ids[] = (int) $t->term_id;
				}
			}
			++$changed;
			if ( $dry ) {
				continue;
			}
			$new = new WC_Product_Attribute();
			$new->set_id( wc_attribute_taxonomy_id_by_name( $rule['tax'] ) );
			$new->set_name( $rule['tax'] );
			$new->set_options( array_values( array_unique( $ids ) ) );
			$new->set_position( $attr->get_position() );
			$new->set_visible( $attr->get_visible() );
			$new->set_variation( $attr->get_variation() );
			unset( $attributes[ $slot ] );
			$attributes[ $rule['tax'] ] = $new;
			$renames[ $old_key ]        = array( $rule['tax'], $slugs );
		}
		if ( $drops ) {
			$opts = array();
			foreach ( $variations as $variation ) {
				$opts[] = array( 'options' => $variation->get_attributes() );
			}
			if ( self::still_unique( $opts, array_values( $drops ) ) ) {
				$changed += count( $drops );
				if ( ! $dry ) {
					foreach ( array_keys( $drops ) as $slot ) {
						unset( $attributes[ $slot ] );
					}
				}
			} else {
				$drops = array();
			}
		}
		if ( $dry || ! $changed ) {
			return $changed;
		}
		$product->set_attributes( $attributes );
		$product->save();
		foreach ( $variations as $variation ) {
			$set = array();
			foreach ( $variation->get_attributes() as $key => $value ) {
				if ( in_array( $key, $drops, true ) ) {
					continue;
				}
				if ( isset( $renames[ $key ] ) ) {
					list( $tax, $slugs ) = $renames[ $key ];
					$vk                  = self::key( $value );
					$set[ $tax ]         = isset( $slugs[ $vk ] ) ? $slugs[ $vk ] : sanitize_title( $value );
					continue;
				}
				$set[ $key ] = $value;
			}
			$variation->set_attributes( $set );
			$variation->save();
		}
		WC_Product_Variable::sync( $pid );
		wc_delete_product_transients( $pid );
		/* translators: %d: number of attributes */
		Lafu_Lantern_Sync::log( $pid, sprintf( __( 'Attribute map applied. Attributes changed: %d.', 'lafu-lantern' ), $changed ) );
		return $changed;
	}

	/**
	 * What the map would change on products already in the shop, one page of products per call so
	 * a large shop never loads everything at once. Nothing is changed.
	 *
	 * @param int $after Last product id of the page before (0 for the first page).
	 * @return array ok, products, changes, attributes (for this page), next (product id to continue after, 0 when done), total (first page only).
	 */
	public static function preview( $after = 0 ) {
		$after = max( 0, (int) $after );
		$ids   = Lafu_Lantern_Batch::ids( $after, self::PAGE, true );
		$out   = array(
			'ok'         => true,
			'products'   => 0,
			'changes'    => 0,
			'attributes' => 0,
			'next'       => count( $ids ) < self::PAGE ? 0 : (int) end( $ids ),
		);
		if ( 0 === $after ) {
			$out['total'] = Lafu_Lantern_Batch::count( true );
		}
		foreach ( $ids as $pid ) {
			++$out['products'];
			$n = self::apply_product( $pid, true );
			if ( $n ) {
				++$out['changes'];
				$out['attributes'] += $n;
			}
		}
		return $out;
	}

	/**
	 * Start putting the map on every product.
	 *
	 * @return array status
	 */
	public static function start() {
		$job = self::job();
		if ( 'running' === $job['status'] ) {
			return self::status();
		}
		$total = Lafu_Lantern_Batch::count( true );
		update_option(
			self::JOB,
			array(
				'status'  => $total ? 'running' : 'done',
				'after'   => 0,
				'pos'     => 0,
				'total'   => $total,
				'changed' => 0,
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
	 * Stop a running job (products already changed stay).
	 *
	 * @return array status
	 */
	public static function cancel() {
		$job = self::job();
		if ( 'running' === $job['status'] ) {
			$job['status'] = 'cancelled';
			$job['ended']  = time();
			update_option( self::JOB, $job, false );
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
		);
	}

	/**
	 * The stored job.
	 *
	 * @return array
	 */
	private static function job() {
		$job = get_option( self::JOB, array() );
		return array_merge(
			array(
				'status'  => '',
				'after'   => 0,
				'pos'     => 0,
				'total'   => 0,
				'changed' => 0,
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
		self::schedule_hook( self::HOOK, $delay );
	}

	/**
	 * Schedule the next step of a background job (Action Scheduler ships with WooCommerce).
	 *
	 * @param string $hook  Hook.
	 * @param int    $delay Seconds.
	 */
	private static function schedule_hook( $hook, $delay ) {
		if ( ! function_exists( 'as_schedule_single_action' ) ) {
			return;
		}
		as_unschedule_all_actions( $hook, array(), self::GROUP );
		as_schedule_single_action( time() + max( 1, (int) $delay ), $hook, array(), self::GROUP );
	}

	/**
	 * One step: the next products.
	 */
	public static function step() {
		$job = self::job();
		if ( 'running' !== $job['status'] ) {
			return;
		}
		$slice = Lafu_Lantern_Batch::ids( (int) $job['after'], self::BATCH, true );
		foreach ( $slice as $pid ) {
			if ( self::apply_product( (int) $pid ) ) {
				++$job['changed'];
			}
		}
		$job['pos']   = (int) $job['pos'] + count( $slice );
		$job['after'] = $slice ? (int) end( $slice ) : (int) $job['after'];
		$latest       = self::job();
		if ( 'running' !== $latest['status'] ) {
			return; // Cancelled during the step.
		}
		if ( count( $slice ) < self::BATCH ) {
			$job['status'] = 'done';
			$job['ended']  = time();
			$job['total']  = max( (int) $job['total'], (int) $job['pos'] );
			update_option( self::JOB, $job, false );
			/* translators: %d: number of products */
			Lafu_Lantern_Sync::log( 0, sprintf( __( 'Attribute map applied to products already in the shop. Products changed: %d.', 'lafu-lantern' ), (int) $job['changed'] ) );
			return;
		}
		update_option( self::JOB, $job, false );
		self::schedule( 2 );
	}
}
