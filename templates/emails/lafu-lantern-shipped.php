<?php
/**
 * Order shipped email (HTML).
 *
 * Override by copying to yourtheme/woocommerce/emails/lafu-lantern-shipped.php.
 *
 * @package Lafu_Lantern
 *
 * @var WC_Order $order              Order.
 * @var array    $parcels            Parcels that just shipped.
 * @var array    $all_parcels        Every parcel of the order so far (since 1.5.6).
 * @var string   $email_heading      Heading.
 * @var string   $additional_content Text from the email settings.
 * @var WC_Email $email              Email object.
 */

defined( 'ABSPATH' ) || exit;

do_action( 'woocommerce_email_header', $email_heading, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce email hook every email template must fire.

/* translators: %s: customer first name */
echo '<p>' . esc_html( sprintf( __( 'Hi %s,', 'lafu-lantern' ), $order->get_billing_first_name() ) ) . '</p>';
$lafu_lantern_all = isset( $all_parcels ) ? (array) $all_parcels : array();
if ( count( $lafu_lantern_all ) > count( $parcels ) ) {
	/* translators: %s: order number */
	echo '<p>' . esc_html( sprintf( __( 'More of your order %s is on its way. Here is every parcel so far:', 'lafu-lantern' ), $order->get_order_number() ) ) . '</p>';
	Lafu_Lantern_Tracking::email_list( $lafu_lantern_all, false );
} else {
	/* translators: %s: order number */
	echo '<p>' . esc_html( sprintf( _n( 'Good news: a parcel of your order %s is on its way.', 'Good news: parcels of your order %s are on their way.', count( $parcels ), 'lafu-lantern' ), $order->get_order_number() ) ) . '</p>';
	Lafu_Lantern_Tracking::email_list( $parcels, false );
}

do_action( 'woocommerce_email_order_details', $order, false, false, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce email hook every email template must fire.

if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

do_action( 'woocommerce_email_footer', $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce email hook every email template must fire.
