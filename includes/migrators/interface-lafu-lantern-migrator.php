<?php
/**
 * Contract for moving products from another dropshipping plugin to LAFU Lantern.
 *
 * @package Lafu_Lantern
 */

defined( 'ABSPATH' ) || exit;

/**
 * A migrator reads another plugin's stored data (never its code) and writes LAFU Lantern's own meta
 * next to it. It never deletes or changes the other plugin's data, so a migration can be undone by
 * deactivating LAFU Lantern and reactivating the other plugin.
 */
interface Lafu_Lantern_Migrator {

	/**
	 * Machine id, e.g. alinext.
	 *
	 * @return string
	 */
	public function id();

	/**
	 * Name shown to the merchant.
	 *
	 * @return string
	 */
	public function label();

	/**
	 * Whether this shop has data from the other plugin.
	 *
	 * @return bool
	 */
	public function detect();

	/**
	 * What a migration would do, without writing anything.
	 *
	 * @return array products, variations, alreadyMigrated, orderItems, settings (list of lines), warnings.
	 */
	public function dry_run();

	/**
	 * Migrate one batch of products (and their variations).
	 *
	 * @param int $offset Offset.
	 * @param int $limit  Batch size.
	 * @return array migrated, skipped, total, next (null when done).
	 */
	public function apply_batch( $offset, $limit );

	/**
	 * Move order history and settings (pricing rules, AliExpress connection), a page at a time.
	 *
	 * @return array lines describing what moved, or array( 'more' => true ) when the next call continues.
	 */
	public function apply_extras();

	/**
	 * Plugin file of the other plugin (for deactivating it), or ''.
	 *
	 * @return string
	 */
	public function plugin_file();
}
