<?php
/**
 * Order shipped email (plain text).
 *
 * Override by copying to yourtheme/woocommerce/emails/plain/lafu-lantern-shipped.php.
 *
 * @package Lafu_Lantern
 *
 * @var WC_Order $order              Order.
 * @var array    $parcels            Parcels that just shipped.
 * @var string   $email_heading      Heading.
 * @var string   $additional_content Text from the email settings.
 * @var WC_Email $email              Email object.
 */

defined( 'ABSPATH' ) || exit;

$lafu_lantern_text = array(
	'= ' . $email_heading . ' =',
	'',
	/* translators: %s: customer first name */
	sprintf( __( 'Hi %s,', 'lafu-lantern' ), $order->get_billing_first_name() ),
	'',
);
$lafu_lantern_all  = isset( $all_parcels ) ? (array) $all_parcels : array();
$lafu_lantern_more = count( $lafu_lantern_all ) > count( $parcels );
/* translators: %s: order number */
$lafu_lantern_text[] = $lafu_lantern_more ? sprintf( __( 'More of your order %s is on its way. Here is every parcel so far:', 'lafu-lantern' ), $order->get_order_number() ) : sprintf( _n( 'Good news: a parcel of your order %s is on its way.', 'Good news: parcels of your order %s are on their way.', count( $parcels ), 'lafu-lantern' ), $order->get_order_number() );
foreach ( $lafu_lantern_text as $lafu_lantern_line ) {
	echo html_entity_decode( wp_strip_all_tags( (string) $lafu_lantern_line ), ENT_QUOTES, 'UTF-8' ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- text/plain email body, tags stripped.
}

Lafu_Lantern_Tracking::email_list( $lafu_lantern_more ? $lafu_lantern_all : $parcels, true );

do_action( 'woocommerce_email_order_details', $order, false, true, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce email hook every email template must fire.

if ( $additional_content ) {
	echo "\n" . html_entity_decode( wp_strip_all_tags( wptexturize( $additional_content ) ), ENT_QUOTES, 'UTF-8' ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- text/plain email body, tags stripped.
}

echo "\n" . html_entity_decode( wp_strip_all_tags( (string) apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) ), ENT_QUOTES, 'UTF-8' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.Security.EscapeOutput.OutputNotEscaped -- WooCommerce email hook; text/plain email body, tags stripped.
