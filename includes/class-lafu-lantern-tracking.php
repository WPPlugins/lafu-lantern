<?php
/**
 * AliExpress order status and parcel tracking: fetched into the order, shown to the customer.
 *
 * @package Lafu_Lantern
 */

defined( 'ABSPATH' ) || exit;

/**
 * Every AliExpress order of a shop order is kept in the order meta `_lantern_ae_orders`, keyed by
 * the AliExpress order number: stage, payment, and the parcels with their tracking events. A job
 * checks open orders every hour (a few per run, never more than a quarter of the requests left
 * today). When a parcel gets its tracking number the order gets a note, the customer an email
 * (when on) and the number appears on the order page in My Account and in later emails.
 */
class Lafu_Lantern_Tracking {

	const HOOK         = 'lafu_lantern_tracking';
	const META         = '_lantern_ae_orders';
	const PER_RUN      = 30;
	const RECHECK      = 3 * HOUR_IN_SECONDS;
	const KEEP_DAYS    = 90;
	const MAX_EVENTS   = 40;
	const OPEN_STAGES  = array( 'awaiting_payment', 'processing', 'partly_shipped', 'shipped', 'cancelling', 'issue', '' );
	const SHORTCODE    = 'lafu_lantern_tracking';
	const FORM_ACTION  = 'lafu_lantern_track';
	const RATE_PREFIX  = 'lafu_lantern_track_';
	const RATE_PER_MIN = 10;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
		add_action( 'woocommerce_order_details_after_order_table', array( __CLASS__, 'customer_view' ), 15 );
		add_action( 'woocommerce_email_order_meta', array( __CLASS__, 'email_block' ), 20, 4 );
		add_filter( 'woocommerce_email_classes', array( __CLASS__, 'email_classes' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'front_assets' ) );
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'shortcode' ) );
	}

	/**
	 * Hourly job (replaces the twice-daily one of 0.1).
	 */
	public static function schedule() {
		$next = wp_next_scheduled( self::HOOK );
		if ( $next && wp_get_schedule( self::HOOK ) !== 'hourly' ) {
			wp_clear_scheduled_hook( self::HOOK );
			$next = false;
		}
		if ( ! $next ) {
			wp_schedule_event( time() + 10 * MINUTE_IN_SECONDS, 'hourly', self::HOOK );
		}
	}

	/**
	 * Stored AliExpress orders of a shop order.
	 *
	 * @param WC_Order $order Order.
	 * @return array AliExpress order number => record.
	 */
	public static function records( $order ) {
		$records = $order->get_meta( self::META );
		$records = is_array( $records ) ? $records : array();
		foreach ( $order->get_items() as $item ) {
			foreach ( self::item_ae_orders( $item ) as $ae ) {
				if ( ! isset( $records[ $ae ] ) ) {
					$records[ $ae ] = self::blank( $order, $item );
				}
			}
		}
		return $records;
	}

	/**
	 * AliExpress order numbers of one item (AliExpress splits an order per seller).
	 *
	 * @param WC_Order_Item $item Item.
	 * @return string[]
	 */
	public static function item_ae_orders( $item ) {
		$ids = array_map( 'strval', (array) $item->get_meta( '_lantern_ae_order_ids' ) );
		$one = (string) $item->get_meta( '_lantern_ae_order_id' );
		if ( '' !== $one ) {
			$ids[] = $one;
		}
		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/**
	 * A new record for an AliExpress order, seeded from what the item already knows
	 * (orders moved from another plugin carry tracking numbers without events).
	 *
	 * @param WC_Order      $order Order.
	 * @param WC_Order_Item $item  Item.
	 * @return array
	 */
	private static function blank( $order, $item ) {
		$parcels = array();
		foreach ( (array) $item->get_meta( '_lantern_tracking' ) as $t ) {
			if ( is_array( $t ) && ! empty( $t['number'] ) ) {
				$parcels[] = self::parcel_from_number( (string) $t['number'], isset( $t['carrier'] ) ? (string) $t['carrier'] : '' );
			}
		}
		$created = $order->get_date_created();
		return array(
			'stage'      => '',
			'status'     => '',
			'paid'       => false,
			'payTimeout' => 0,
			'placedAt'   => $created ? $created->getTimestamp() : time(),
			'checkedAt'  => 0,
			'total'      => array(),
			'store'      => array(),
			'parcels'    => $parcels,
			'items'      => array(),
			'notified'   => wp_list_pluck( $parcels, 'number' ),
		);
	}

	/**
	 * Parcel with only a number (no events yet).
	 *
	 * @param string $number  Tracking number.
	 * @param string $carrier Carrier.
	 * @return array
	 */
	private static function parcel_from_number( $number, $carrier ) {
		return array(
			'number'     => $number,
			'carrier'    => $carrier,
			'courier'    => '',
			'courierUrl' => '',
			'eta'        => null,
			'state'      => 'in_transit',
			'items'      => array(),
			'events'     => array(),
		);
	}

	/**
	 * Save records.
	 *
	 * @param WC_Order $order   Order.
	 * @param array    $records Records.
	 */
	public static function save_records( $order, array $records ) {
		$order->update_meta_data( self::META, $records );
		$order->save();
	}

	/**
	 * A record is still worth checking: not finished, or finished but a parcel is not delivered yet.
	 *
	 * @param array $r Record.
	 * @return bool
	 */
	public static function is_open( array $r ) {
		if ( (int) $r['placedAt'] < time() - self::KEEP_DAYS * DAY_IN_SECONDS ) {
			return false;
		}
		if ( in_array( (string) $r['stage'], self::OPEN_STAGES, true ) ) {
			return true;
		}
		if ( 'completed' !== $r['stage'] ) {
			return false;
		}
		foreach ( (array) $r['parcels'] as $p ) {
			if ( 'delivered' !== $p['state'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Hourly run: oldest-checked open AliExpress orders first.
	 *
	 * @return array checked, shipped.
	 */
	public static function run() {
		$out = array(
			'checked' => 0,
			'shipped' => 0,
		);
		if ( '' === Lafu_Lantern_Account::access_token() ) {
			return $out;
		}
		$usage  = Lafu_Lantern_Api::usage( true );
		$left   = ! empty( $usage['ok'] ) ? (int) $usage['remainingToday'] : 0;
		$budget = min( self::PER_RUN, (int) floor( $left / 8 ) ); // Two requests per order, a quarter of what is left.
		if ( $budget < 1 ) {
			return $out;
		}
		$due = array();
		foreach ( self::orders_with_lantern( 200 ) as $order ) {
			foreach ( self::records( $order ) as $ae => $r ) {
				if ( self::is_open( $r ) && (int) $r['checkedAt'] < time() - self::RECHECK ) {
					$due[] = array( (int) $r['checkedAt'], $order->get_id(), (string) $ae );
				}
			}
		}
		sort( $due );
		foreach ( array_slice( $due, 0, $budget ) as $d ) {
			$order = wc_get_order( $d[1] );
			if ( ! $order ) {
				continue;
			}
			$result = self::refresh( $order, $d[2] );
			if ( 'quota' === $result ) {
				break;
			}
			++$out['checked'];
			if ( 'shipped' === $result ) {
				++$out['shipped'];
			}
		}
		return $out;
	}

	/**
	 * Recent orders that have an AliExpress order on an item.
	 *
	 * @param int $limit Max orders.
	 * @return WC_Order[]
	 */
	public static function orders_with_lantern( $limit ) {
		$orders = wc_get_orders(
			array(
				'type'         => 'shop_order',
				'limit'        => $limit,
				'date_created' => '>' . ( time() - self::KEEP_DAYS * DAY_IN_SECONDS ),
				'status'       => array_keys( wc_get_order_statuses() ),
				'orderby'      => 'date',
				'order'        => 'DESC',
			)
		);
		return array_filter(
			$orders,
			static function ( $order ) {
				foreach ( $order->get_items() as $item ) {
					if ( '' !== (string) $item->get_meta( '_lantern_ae_order_id' ) ) {
						return true;
					}
				}
				return false;
			}
		);
	}

	/**
	 * Fetch status and tracking of one AliExpress order into the shop order.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $ae    AliExpress order number.
	 * @return string same, shipped, quota or error.
	 */
	public static function refresh( $order, $ae ) {
		$records = self::records( $order );
		if ( ! isset( $records[ $ae ] ) ) {
			return 'error';
		}
		$r      = $records[ $ae ];
		$status = Lafu_Lantern_Api::call( 'order-status', array( 'orderId' => $ae ) );
		if ( ! empty( $status['error'] ) && 'quota' === $status['error'] ) {
			return 'quota';
		}
		$known = array();
		foreach ( (array) $r['parcels'] as $p ) {
			$known[ (string) $p['number'] ] = true;
		}
		if ( ! empty( $status['ok'] ) ) {
			$o               = (array) $status['order'];
			$r['stage']      = (string) $o['stage'];
			$r['status']     = (string) $o['status'];
			$r['paid']       = ! empty( $o['paid'] );
			$r['payTimeout'] = (int) $o['payTimeoutSeconds'];
			$r['total']      = (array) $o['total'];
			$r['store']      = (array) $o['store'];
			$r['items']      = array_values( array_unique( array_map( 'strval', wp_list_pluck( (array) $o['items'], 'productId' ) ) ) );
			foreach ( (array) $o['tracking'] as $t ) {
				if ( ! empty( $t['number'] ) && ! isset( $known[ $t['number'] ] ) ) {
					$r['parcels'][]        = self::parcel_from_number( (string) $t['number'], (string) $t['carrier'] );
					$known[ $t['number'] ] = true;
				}
			}
		}
		$shipped_states = array( 'partly_shipped', 'shipped', 'completed' );
		if ( in_array( $r['stage'], $shipped_states, true ) || $r['parcels'] ) {
			$track = Lafu_Lantern_Api::call(
				'tracking',
				array(
					'orderId' => $ae,
					'lang'    => Lafu_Lantern_Importer::lang(),
				)
			);
			if ( ! empty( $track['error'] ) && 'quota' === $track['error'] ) {
				$track = array();
			}
			if ( ! empty( $track['ok'] ) && ! empty( $track['parcels'] ) ) {
				$r['parcels'] = self::merge_parcels( (array) $r['parcels'], (array) $track['parcels'] );
			}
		}
		$r['checkedAt'] = time();
		$records[ $ae ] = $r;

		$new = array();
		foreach ( (array) $r['parcels'] as $p ) {
			if ( '' !== $p['number'] && ! in_array( $p['number'], (array) $r['notified'], true ) ) {
				$new[] = $p;
			}
		}
		if ( $new ) {
			$records[ $ae ]['notified'] = array_values( array_unique( array_merge( (array) $r['notified'], wp_list_pluck( $new, 'number' ) ) ) );
		}
		self::write_item_tracking( $order, $ae, (array) $r['parcels'], isset( $r['items'] ) ? (array) $r['items'] : array() );
		self::save_records( $order, $records );
		Lafu_Lantern_Shipment_Tracking::mirror( $order, (array) $r['parcels'] );

		if ( $new ) {
			$lines = array();
			foreach ( $new as $p ) {
				$lines[] = trim( $p['carrier'] . ' ' . $p['number'] );
			}
			/* translators: 1: AliExpress order number, 2: tracking numbers */
			$order->add_order_note( sprintf( __( 'AliExpress order %1$s shipped. Tracking: %2$s', 'lafu-lantern' ), $ae, implode( ', ', $lines ) ) );
			if ( Lafu_Lantern_Settings::get( 'tracking_email' ) && function_exists( 'WC' ) ) {
				WC()->mailer(); // Loads the email classes, so the shipped email hears the action in cron too.
				do_action( 'lafu_lantern_parcel_shipped', $order->get_id(), $new );
			}
		}
		self::maybe_complete( $order );
		return $new ? 'shipped' : 'same';
	}

	/**
	 * Keep parcels we know, update them from AliExpress, add new ones. Events are capped.
	 *
	 * @param array $old   Stored parcels.
	 * @param array $fresh Parcels from the service.
	 * @return array
	 */
	public static function merge_parcels( array $old, array $fresh ) {
		$by       = array();
		$numbered = false;
		foreach ( $fresh as $p ) {
			$numbered = $numbered || '' !== (string) ( isset( $p['number'] ) ? $p['number'] : '' );
		}
		$fresh_numbers = array();
		foreach ( $fresh as $p ) {
			if ( ! empty( $p['number'] ) ) {
				$fresh_numbers[ (string) $p['number'] ] = true;
			}
		}
		foreach ( $old as $p ) {
			if ( '' === $p['number'] && $numbered ) {
				continue;
			}
			if ( $numbered && ! isset( $fresh_numbers[ $p['number'] ] ) && empty( $p['events'] ) ) {
				continue; // First-mile number of a parcel tracking now lists under its last-mile number.
			}
			$by[ '' !== $p['number'] ? $p['number'] : 'pending-' . count( $by ) ] = $p;
		}
		foreach ( $fresh as $p ) {
			$p           = array_merge( self::parcel_from_number( '', '' ), (array) $p );
			$p['events'] = array_slice( (array) $p['events'], 0, self::MAX_EVENTS );
			if ( '' === $p['number'] ) {
				if ( $numbered ) {
					continue;
				}
				foreach ( array_keys( $by ) as $k ) {
					if ( 0 === strpos( (string) $k, 'pending-' ) ) {
						unset( $by[ $k ] );
					}
				}
				$by[ 'pending-' . count( $by ) ] = $p;
				continue;
			}
			$by[ $p['number'] ] = $p;
		}
		return array_values( $by );
	}

	/**
	 * Tracking numbers on the items of one AliExpress order (read by the order box and by other plugins).
	 *
	 * @param WC_Order $order   Order.
	 * @param string   $ae      AliExpress order number.
	 * @param array    $parcels  Parcels.
	 * @param array    $products AliExpress product ids in this AliExpress order (from order-status).
	 */
	private static function write_item_tracking( $order, $ae, array $parcels, array $products ) {
		$list = array();
		foreach ( $parcels as $p ) {
			if ( '' !== $p['number'] ) {
				$list[] = array(
					'number'  => (string) $p['number'],
					'carrier' => (string) ( '' !== $p['courier'] ? $p['courier'] : $p['carrier'] ),
					'url'     => Lafu_Lantern_Settings::tracking_url( (string) $p['number'], (string) ( '' !== $p['courier'] ? $p['courier'] : $p['carrier'] ) ),
				);
			}
		}
		$products = array_map( 'strval', $products );
		foreach ( $order->get_items() as $item ) {
			if ( ! in_array( $ae, self::item_ae_orders( $item ), true ) ) {
				continue;
			}
			$ae_product = (string) $item->get_meta( '_lantern_ae_product' ); // What was bought, even if the supplier changed since.
			if ( '' === $ae_product && $item instanceof WC_Order_Item_Product ) {
				$ae_product = (string) get_post_meta( $item->get_product_id(), '_lantern_ae_id', true );
			}
			if ( $products && '' !== $ae_product && ! in_array( $ae_product, $products, true ) ) {
				continue; // Another seller's part of a split order.
			}
			if ( $products ) {
				$item->update_meta_data( '_lantern_ae_order_id', $ae );
			} elseif ( (string) $item->get_meta( '_lantern_ae_order_id' ) !== $ae ) {
				continue; // Not known yet which items this AliExpress order holds.
			}
			$item->update_meta_data( '_lantern_tracking', $list );
			$item->save();
		}
	}

	/**
	 * Complete the shop order when every item came from AliExpress and every parcel reached the chosen
	 * point. Orders with other items are left to the merchant.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function maybe_complete( $order ) {
		$when = Lafu_Lantern_Settings::get( 'complete_on' );
		if ( 'never' === $when || ! $order->has_status( array( 'processing', 'on-hold' ) ) ) {
			return;
		}
		foreach ( $order->get_items() as $item ) {
			if ( '' === (string) $item->get_meta( '_lantern_ae_order_id' ) ) {
				return;
			}
		}
		$records = self::records( $order );
		if ( ! $records ) {
			return;
		}
		foreach ( $records as $r ) {
			$numbered = array_filter(
				(array) $r['parcels'],
				static function ( $p ) {
					return '' !== $p['number'];
				}
			);
			if ( ! $numbered || ! in_array( $r['stage'], array( 'shipped', 'completed' ), true ) ) {
				return;
			}
			if ( 'delivered' === $when ) {
				foreach ( $numbered as $p ) {
					if ( 'delivered' !== $p['state'] ) {
						return;
					}
				}
			}
		}
		$order->update_status(
			'completed',
			'delivered' === $when ? __( 'Every AliExpress parcel is delivered.', 'lafu-lantern' ) : __( 'Every AliExpress parcel is on its way.', 'lafu-lantern' )
		);
	}

	/**
	 * Parcels with a tracking number, for showing to the customer.
	 *
	 * @param WC_Order $order Order.
	 * @return array
	 */
	public static function customer_parcels( $order ) {
		$out = array();
		foreach ( self::records( $order ) as $r ) {
			foreach ( (array) $r['parcels'] as $p ) {
				if ( '' !== $p['number'] ) {
					$out[] = $p;
				}
			}
		}
		return $out;
	}

	/**
	 * Labels of the parcel states.
	 *
	 * @return array
	 */
	public static function state_labels() {
		return array(
			'preparing'  => __( 'Being prepared', 'lafu-lantern' ),
			'in_transit' => __( 'On its way', 'lafu-lantern' ),
			'pickup'     => __( 'Ready for pick-up', 'lafu-lantern' ),
			'delivered'  => __( 'Delivered', 'lafu-lantern' ),
		);
	}

	/**
	 * Date of an ISO time in the site format.
	 *
	 * @param string $iso  ISO 8601.
	 * @param bool   $time With the time.
	 * @return string
	 */
	public static function when( $iso, $time = true ) {
		$ts = $iso ? strtotime( (string) $iso ) : false;
		if ( ! $ts ) {
			return '';
		}
		return wp_date( get_option( 'date_format' ) . ( $time ? ' ' . get_option( 'time_format' ) : '' ), $ts );
	}

	/**
	 * Tracking on the order page in My Account and on the thank-you page.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function customer_view( $order ) {
		if ( ! $order instanceof WC_Order || ! Lafu_Lantern_Settings::get( 'tracking_customer' ) ) {
			return;
		}
		$parcels = self::customer_parcels( $order );
		if ( ! $parcels ) {
			return;
		}
		self::render_parcels( $parcels );
	}

	/**
	 * Parcel cards for customers (My Account, tracking page).
	 *
	 * @param array $parcels Parcels.
	 */
	public static function render_parcels( array $parcels ) {
		$labels = self::state_labels();
		echo '<section class="lafu-lantern-track">';
		echo '<h2 class="lafu-lantern-track__title">' . esc_html( _n( 'Your parcel', 'Your parcels', count( $parcels ), 'lafu-lantern' ) ) . '</h2>';
		foreach ( $parcels as $p ) {
			$state  = isset( $labels[ $p['state'] ] ) ? $p['state'] : 'in_transit';
			$events = (array) $p['events'];
			$latest = $events ? $events[0] : null;
			echo '<article class="lafu-lantern-track__parcel is-' . esc_attr( $state ) . '">';
			echo '<header class="lafu-lantern-track__head">';
			echo '<span class="lafu-lantern-track__state">' . esc_html( $labels[ $state ] ) . '</span>';
			if ( ! empty( $p['eta'] ) && 'delivered' !== $state ) {
				/* translators: %s: date */
				echo '<span class="lafu-lantern-track__eta">' . esc_html( sprintf( __( 'Estimated delivery %s', 'lafu-lantern' ), self::when( (string) $p['eta'], false ) ) ) . '</span>';
			}
			echo '</header>';
			echo '<dl class="lafu-lantern-track__facts">';
			$raw_courier = '' !== $p['courier'] ? $p['courier'] : $p['carrier'];
			echo '<div><dt>' . esc_html( _n( 'Tracking number', 'Tracking numbers', 1, 'lafu-lantern' ) ) . '</dt><dd><a href="' . esc_url( Lafu_Lantern_Settings::tracking_url( (string) $p['number'], (string) $raw_courier ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( (string) $p['number'] ) . '</a></dd></div>';
			$courier = Lafu_Lantern_Carriers::label( $p );
			if ( '' !== $courier ) {
				echo '<div><dt>' . esc_html__( 'Carrier', 'lafu-lantern' ) . '</dt><dd>';
				if ( '' !== $p['courierUrl'] && $courier === $p['courier'] && ! Lafu_Lantern_Carriers::is_source( $courier ) ) {
					echo '<a href="' . esc_url( (string) $p['courierUrl'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( (string) $courier ) . '</a>';
				} else {
					echo esc_html( (string) $courier );
				}
				echo '</dd></div>';
			}
			echo '</dl>';
			if ( $latest ) {
				echo '<p class="lafu-lantern-track__latest"><strong>' . esc_html( Lafu_Lantern_Carriers::clean( (string) $latest['name'] ) ) . '</strong> ' . esc_html( Lafu_Lantern_Carriers::clean( (string) $latest['text'] ) ) . ' <time datetime="' . esc_attr( (string) $latest['at'] ) . '">' . esc_html( self::when( (string) $latest['at'] ) ) . '</time></p>';
			}
			if ( count( $events ) > 1 ) {
				echo '<details class="lafu-lantern-track__events"><summary>' . esc_html__( 'All tracking events', 'lafu-lantern' ) . '</summary><ol>';
				foreach ( $events as $e ) {
					echo '<li><time datetime="' . esc_attr( (string) $e['at'] ) . '">' . esc_html( self::when( (string) $e['at'] ) ) . '</time> <strong>' . esc_html( Lafu_Lantern_Carriers::clean( (string) $e['name'] ) ) . '</strong> ' . esc_html( Lafu_Lantern_Carriers::clean( (string) $e['text'] ) ) . '</li>';
				}
				echo '</ol></details>';
			}
			echo '</article>';
		}
		echo '</section>';
	}

	/**
	 * Tracking numbers in customer emails (processing, completed, shipped and others).
	 *
	 * @param WC_Order $order         Order.
	 * @param bool     $sent_to_admin Admin copy.
	 * @param bool     $plain_text    Plain text.
	 * @param WC_Email $email         Email.
	 */
	public static function email_block( $order, $sent_to_admin = false, $plain_text = false, $email = null ) {
		if ( $sent_to_admin || ! $order instanceof WC_Order || ! Lafu_Lantern_Settings::get( 'tracking_customer' ) ) {
			return;
		}
		if ( $email instanceof Lafu_Lantern_Email_Shipped ) {
			return; // The shipped email prints its own list.
		}
		$parcels = self::customer_parcels( $order );
		if ( ! $parcels ) {
			return;
		}
		self::email_list( $parcels, $plain_text );
	}

	/**
	 * The tracking list in an email.
	 *
	 * @param array $parcels    Parcels.
	 * @param bool  $plain_text Plain text.
	 */
	public static function email_list( array $parcels, $plain_text ) {
		if ( $plain_text ) {
			$lines = array( '', _n( 'Tracking number', 'Tracking numbers', count( $parcels ), 'lafu-lantern' ) );
			foreach ( $parcels as $p ) {
				$courier = Lafu_Lantern_Carriers::label( $p );
				$lines[] = trim( $courier . ' ' . $p['number'] ) . ': ' . esc_url_raw( Lafu_Lantern_Settings::tracking_url( (string) $p['number'], '' !== $p['courier'] ? (string) $p['courier'] : (string) $p['carrier'] ) );
			}
			$lines[] = '';
			echo html_entity_decode( wp_strip_all_tags( implode( "\n", $lines ) ), ENT_QUOTES, 'UTF-8' ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- text/plain email body, tags stripped.
			return;
		}
		echo '<h2>' . esc_html( _n( 'Tracking number', 'Tracking numbers', count( $parcels ), 'lafu-lantern' ) ) . '</h2>';
		echo '<ul style="margin:0 0 24px;padding:0;list-style:none;">';
		foreach ( $parcels as $p ) {
			$courier = Lafu_Lantern_Carriers::label( $p );
			echo '<li style="margin:0 0 8px;">' . ( '' !== $courier ? esc_html( $courier ) . ': ' : '' ) . '<a href="' . esc_url( Lafu_Lantern_Settings::tracking_url( (string) $p['number'], '' !== $p['courier'] ? (string) $p['courier'] : (string) $p['carrier'] ) ) . '">' . esc_html( (string) $p['number'] ) . '</a></li>';
		}
		echo '</ul>';
	}

	/**
	 * Register the shipped email.
	 *
	 * @param array $emails Email classes.
	 * @return array
	 */
	public static function email_classes( $emails ) {
		require_once LAFU_LANTERN_DIR . '/includes/class-lafu-lantern-email-shipped.php';
		$emails['Lafu_Lantern_Email_Shipped'] = new Lafu_Lantern_Email_Shipped();
		return $emails;
	}

	/**
	 * Styles for the tracking cards, only where they can show.
	 */
	public static function front_assets() {
		$need = is_account_page() || is_wc_endpoint_url( 'order-received' );
		if ( ! $need ) {
			$post = get_post();
			$need = $post && has_shortcode( (string) $post->post_content, self::SHORTCODE );
		}
		if ( $need ) {
			wp_enqueue_style( 'lafu-lantern-front', plugins_url( 'assets/front.css', LAFU_LANTERN_FILE ), array(), LAFU_LANTERN_VERSION );
		}
	}

	/**
	 * [lafu_lantern_tracking]: order number and billing email in, parcels out. Works for guests.
	 *
	 * @return string
	 */
	public static function shortcode() {
		if ( ! Lafu_Lantern_Settings::get( 'tracking_customer' ) ) {
			return '';
		}
		$number = '';
		$email  = '';
		$error  = '';
		$order  = null;
		// A lookup by order number + email: the nonce, the match and a rate limit protect it.
		if ( isset( $_POST['lafu_lantern_order'] ) ) {
			$nonce = isset( $_POST['lafu_lantern_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['lafu_lantern_nonce'] ) ) : '';
			$valid = wp_verify_nonce( $nonce, self::FORM_ACTION );
			if ( $valid ) {
				$email = isset( $_POST['lafu_lantern_email'] ) ? sanitize_email( wp_unslash( $_POST['lafu_lantern_email'] ) ) : '';
			}
			if ( ! $valid ) {
				$error = __( 'The form expired. Try again.', 'lafu-lantern' );
			} elseif ( ! self::rate_ok( $email ) ) {
				$error = __( 'Too many tries. Wait a minute and try again.', 'lafu-lantern' );
			} else {
				$number = sanitize_text_field( wp_unslash( $_POST['lafu_lantern_order'] ) );
				$order  = self::find_order( $number, $email );
				if ( ! $order ) {
					$error = __( 'No order matches that number and email.', 'lafu-lantern' );
				}
			}
		}
		ob_start();
		echo '<div class="lafu-lantern-trackform">';
		echo '<form method="post" class="lafu-lantern-trackform__form">';
		wp_nonce_field( self::FORM_ACTION, 'lafu_lantern_nonce' );
		echo '<p><label for="lafu-lantern-order">' . esc_html__( 'Order number', 'lafu-lantern' ) . '</label><input type="text" id="lafu-lantern-order" name="lafu_lantern_order" required autocomplete="off" value="' . esc_attr( $number ) . '"></p>';
		echo '<p><label for="lafu-lantern-email">' . esc_html__( 'Email used for the order', 'lafu-lantern' ) . '</label><input type="email" id="lafu-lantern-email" name="lafu_lantern_email" required autocomplete="email" value="' . esc_attr( $email ) . '"></p>';
		echo '<p><button type="submit" class="button wp-element-button">' . esc_html__( 'Track my order', 'lafu-lantern' ) . '</button></p>';
		echo '</form>';
		if ( '' !== $error ) {
			echo '<p class="lafu-lantern-trackform__error" role="alert">' . esc_html( $error ) . '</p>';
		} elseif ( $order ) {
			$parcels = self::customer_parcels( $order );
			if ( $parcels ) {
				self::render_parcels( $parcels );
			} else {
				/* translators: %s: order status */
				echo '<p class="lafu-lantern-trackform__info" role="status">' . esc_html( sprintf( __( 'Your order is %s. The tracking number shows here as soon as the parcel is sent.', 'lafu-lantern' ), wc_get_order_status_name( $order->get_status() ) ) ) . '</p>';
			}
		}
		echo '</div>';
		return (string) ob_get_clean();
	}

	/**
	 * Order by number and billing email (both must match).
	 *
	 * @param string $number Order number as the customer sees it.
	 * @param string $email  Billing email.
	 * @return WC_Order|null
	 */
	private static function find_order( $number, $email ) {
		$number = ltrim( trim( $number ), '#' );
		if ( '' === $number || ! is_email( $email ) ) {
			return null;
		}
		$id    = (int) apply_filters( 'woocommerce_shortcode_order_tracking_order_id', $number ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter for order numbers (sequential-number plugins hook it).
		$order = $id ? wc_get_order( $id ) : null;
		if ( ! $order instanceof WC_Order || (string) $order->get_order_number() !== $number ) {
			return null;
		}
		return strtolower( (string) $order->get_billing_email() ) === strtolower( $email ) ? $order : null;
	}

	/**
	 * At most RATE_PER_MIN lookups a minute per visitor address and per email (behind a proxy many
	 * visitors share one address, so the address bucket is wider).
	 *
	 * @param string $email Typed email.
	 * @return bool
	 */
	private static function rate_ok( $email ) {
		if ( ! is_email( $email ) ) {
			return true; // find_order() refuses it anyway.
		}
		$ip      = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$buckets = array(
			self::RATE_PREFIX . 'ip_' . md5( $ip ) => self::RATE_PER_MIN * 6,
			self::RATE_PREFIX . 'em_' . md5( strtolower( $email ) ) => self::RATE_PER_MIN,
		);
		foreach ( $buckets as $key => $max ) {
			if ( (int) get_transient( $key ) >= $max ) {
				return false;
			}
		}
		foreach ( $buckets as $key => $max ) {
			set_transient( $key, (int) get_transient( $key ) + 1, MINUTE_IN_SECONDS );
		}
		return true;
	}
}
