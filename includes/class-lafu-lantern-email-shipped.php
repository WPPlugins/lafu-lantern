<?php
/**
 * "Your order is on its way" email with the tracking numbers.
 *
 * @package Lafu_Lantern
 */

defined( 'ABSPATH' ) || exit;

/**
 * A normal WooCommerce email (WooCommerce > Settings > Emails), sent to the customer when an
 * AliExpress parcel of their order gets a tracking number. Turned off there, or under LAFU
 * Lantern > Settings > Tracking.
 */
class Lafu_Lantern_Email_Shipped extends WC_Email {

	/**
	 * Parcels that just shipped.
	 *
	 * @var array
	 */
	public $parcels = array();

	/**
	 * Every parcel of the order with a tracking number, the new ones included.
	 *
	 * @var array
	 */
	public $all_parcels = array();

	/**
	 * Set up the email.
	 */
	public function __construct() {
		$this->id             = 'lafu_lantern_shipped';
		$this->customer_email = true;
		$this->title          = __( 'Order shipped (LAFU Lantern)', 'lafu-lantern' );
		$this->description    = __( 'Sent to the customer when a parcel from AliExpress gets its tracking number.', 'lafu-lantern' );
		$this->template_base  = LAFU_LANTERN_DIR . '/templates/';
		$this->template_html  = 'emails/lafu-lantern-shipped.php';
		$this->template_plain = 'emails/plain/lafu-lantern-shipped.php';
		$this->placeholders   = array(
			'{order_number}' => '',
			'{order_date}'   => '',
		);
		add_action( 'lafu_lantern_parcel_shipped', array( $this, 'trigger' ), 10, 2 );
		parent::__construct();
	}

	/**
	 * Default subject.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( 'Your {site_title} order {order_number} is on its way', 'lafu-lantern' );
	}

	/**
	 * Default heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return __( 'Your order is on its way', 'lafu-lantern' );
	}

	/**
	 * Default text under the tracking list.
	 *
	 * @return string
	 */
	public function get_default_additional_content() {
		return __( 'The tracking page may need a day before it shows the first scan.', 'lafu-lantern' );
	}

	/**
	 * Send it.
	 *
	 * @param int   $order_id Order id.
	 * @param array $parcels  Parcels that just shipped.
	 */
	public function trigger( $order_id, $parcels = array() ) {
		$this->setup_locale();
		$order = wc_get_order( $order_id );
		if ( $order instanceof WC_Order ) {
			$this->object                         = $order;
			$this->recipient                      = $order->get_billing_email();
			$this->parcels                        = (array) $parcels;
			$this->all_parcels                    = Lafu_Lantern_Tracking::customer_parcels( $order );
			$this->placeholders['{order_number}'] = $order->get_order_number();
			$created                              = $order->get_date_created();
			$this->placeholders['{order_date}']   = $created ? wc_format_datetime( $created ) : '';
		}
		if ( $this->is_enabled() && $this->get_recipient() && $this->parcels ) {
			$this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
		}
		$this->restore_locale();
	}

	/**
	 * HTML body.
	 *
	 * @return string
	 */
	public function get_content_html() {
		return wc_get_template_html(
			$this->template_html,
			array(
				'order'              => $this->object,
				'parcels'            => $this->parcels,
				'all_parcels'        => $this->all_parcels,
				'email_heading'      => $this->get_heading(),
				'additional_content' => $this->get_additional_content(),
				'sent_to_admin'      => false,
				'plain_text'         => false,
				'email'              => $this,
			),
			'',
			$this->template_base
		);
	}

	/**
	 * Plain body.
	 *
	 * @return string
	 */
	public function get_content_plain() {
		return wc_get_template_html(
			$this->template_plain,
			array(
				'order'              => $this->object,
				'parcels'            => $this->parcels,
				'all_parcels'        => $this->all_parcels,
				'email_heading'      => $this->get_heading(),
				'additional_content' => $this->get_additional_content(),
				'sent_to_admin'      => false,
				'plain_text'         => true,
				'email'              => $this,
			),
			'',
			$this->template_base
		);
	}
}
