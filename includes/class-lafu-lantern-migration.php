<?php
/**
 * Registry of migrators from other dropshipping plugins.
 *
 * @package Lafu_Lantern
 */

defined( 'ABSPATH' ) || exit;

/**
 * Lists the migrators, runs dry runs and batches. Other code can add a migrator with the
 * `lafu_lantern_migrators` filter (an array of Lafu_Lantern_Migrator objects).
 */
class Lafu_Lantern_Migration {

	const BATCH = 100;

	/**
	 * All migrators.
	 *
	 * @return Lafu_Lantern_Migrator[]
	 */
	public static function all() {
		$list = array(
			new Lafu_Lantern_Migrator_AliNext(),
			new Lafu_Lantern_Migrator_AliDropship(),
		);
		/**
		 * Add migrators from more plugins.
		 *
		 * @param Lafu_Lantern_Migrator[] $list Migrators.
		 */
		$list = apply_filters( 'lafu_lantern_migrators', $list );
		$out  = array();
		foreach ( (array) $list as $m ) {
			if ( $m instanceof Lafu_Lantern_Migrator ) {
				$out[ $m->id() ] = $m;
			}
		}
		return $out;
	}

	/**
	 * One migrator by id.
	 *
	 * @param string $id Id.
	 * @return Lafu_Lantern_Migrator|null
	 */
	public static function get( $id ) {
		$all = self::all();
		return isset( $all[ $id ] ) ? $all[ $id ] : null;
	}

	/**
	 * Migrators that found data on this shop.
	 *
	 * @return Lafu_Lantern_Migrator[]
	 */
	public static function detected() {
		return array_filter(
			self::all(),
			static function ( $m ) {
				return $m->detect();
			}
		);
	}

	/**
	 * Record a finished migration. Lantern never deactivates the other plugin: the shop owner does
	 * that on the Plugins screen, where WordPress checks their rights (network-wide plugins included).
	 *
	 * @param string $id Migrator id.
	 * @return bool Whether the other plugin is still active.
	 */
	public static function finish( $id ) {
		$m = self::get( $id );
		if ( ! $m ) {
			return false;
		}
		update_option( 'lafu_lantern_migrated_from', $id, false );
		$file = $m->plugin_file();
		if ( '' === $file ) {
			return false;
		}
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		return is_plugin_active( $file );
	}
}
