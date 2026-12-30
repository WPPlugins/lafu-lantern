<?php
/**
 * Import all: every product of a search, a collection or a list of AliExpress products (a store's,
 * collected by the browser extension or pasted) imported in the background, one at a time.
 *
 * Safe pacing: a short Action Scheduler step (max ~40 s) imports a few products with a pause between
 * them, then schedules the next step, so no request runs long and nothing times out. "Busy" or rate
 * answers wait a minute and retry the same product; the plan's quota pauses the job until the next
 * day. One job runs per shop; the next one waits in the queue. Products come in as drafts unless the
 * job says otherwise, and products already in the shop are skipped.
 *
 * @package Lafu_Lantern
 */

defined( 'ABSPATH' ) || exit;

/**
 * Background "Import all".
 */
class Lafu_Lantern_Bulk {

	const OPTION   = 'lafu_lantern_bulk';
	const HOOK     = 'lafu_lantern_bulk_step';
	const GROUP    = 'lafu-lantern';
	const PAGE     = 50;  // Products per search/collection page while collecting.
	const MAX      = 2000; // Products per job.
	const STEP_SEC = 40;   // Longest step.
	const GAP_US   = 2200000; // Pause between products (2.2 s: ~2 calls each stays under 60 a minute).
	const LOCK     = 'lafu_lantern_bulk_lock';
	const DRIVE    = 20; // Step length when the open import page drives the job.

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'step' ) );
	}

	/**
	 * Stores the shop already sells from (from imported products), for the Stores tab: id, name, url,
	 * products. Cached an hour.
	 *
	 * @return array
	 */
	public static function known_stores() {
		$cached = get_transient( 'lafu_lantern_known_stores' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		global $wpdb;
		// One grouped read (a row per store, not per product), capped and cached above.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- grouped and capped, cached above.
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT meta_value AS v, COUNT(*) AS n FROM {$wpdb->postmeta} WHERE meta_key = %s GROUP BY meta_value ORDER BY n DESC LIMIT %d", '_lantern_store', 500 ) );
		$stores = array();
		foreach ( (array) $rows as $row ) {
			$s = maybe_unserialize( (string) $row->v );
			if ( ! is_array( $s ) || empty( $s['id'] ) ) {
				continue;
			}
			$id = preg_replace( '/\D/', '', (string) $s['id'] );
			if ( '' === $id ) {
				continue;
			}
			if ( ! isset( $stores[ $id ] ) ) {
				$stores[ $id ] = array(
					'id'       => $id,
					'name'     => isset( $s['name'] ) ? sanitize_text_field( (string) $s['name'] ) : '',
					'url'      => 'https://www.aliexpress.com/store/' . $id,
					'products' => 0,
				);
			}
			$stores[ $id ]['products'] += (int) $row->n;
		}
		uasort(
			$stores,
			static function ( $a, $b ) {
				return $b['products'] <=> $a['products'];
			}
		);
		$stores = array_values( $stores );
		set_transient( 'lafu_lantern_known_stores', $stores, HOUR_IN_SECONDS );
		return $stores;
	}

	/**
	 * Keep a store's product ids (from the browser extension) for the Stores tab.
	 *
	 * @param array $in storeId, storeName, ids.
	 * @return array ok, url, count.
	 */
	public static function stash_store( array $in ) {
		$ids = array();
		foreach ( array_slice( (array) ( isset( $in['ids'] ) ? $in['ids'] : array() ), 0, self::MAX ) as $id ) {
			$id = preg_replace( '/\D/', '', (string) $id );
			if ( strlen( $id ) >= 6 && strlen( $id ) <= 20 ) {
				$ids[ $id ] = true;
			}
		}
		if ( ! $ids ) {
			return Lafu_Lantern_Api::error( 'bad_request', __( 'No products found on this store page.', 'lafu-lantern' ) );
		}
		$token = wp_generate_password( 16, false );
		set_transient(
			'lafu_lantern_store_' . $token,
			array(
				'user'  => get_current_user_id(),
				'store' => array(
					'id'   => preg_replace( '/\D/', '', (string) ( isset( $in['storeId'] ) ? $in['storeId'] : '' ) ),
					'name' => sanitize_text_field( (string) ( isset( $in['storeName'] ) ? $in['storeName'] : '' ) ),
				),
				'ids'   => array_map( 'strval', array_keys( $ids ) ),
			),
			30 * MINUTE_IN_SECONDS
		);
		return array(
			'ok'    => true,
			'count' => count( $ids ),
			'url'   => add_query_arg(
				array(
					'page'  => 'lafu-lantern',
					'view'  => 'find',
					'tab'   => 'stores',
					'batch' => $token,
				),
				admin_url( 'admin.php' )
			),
		);
	}

	/**
	 * Take a stashed store list back (for the user who sent it).
	 *
	 * @param string $token Token.
	 * @return array ok, store, ids.
	 */
	public static function take_store( $token ) {
		$key  = 'lafu_lantern_store_' . preg_replace( '/[^A-Za-z0-9]/', '', (string) $token );
		$data = get_transient( $key );
		if ( ! is_array( $data ) || get_current_user_id() !== (int) $data['user'] ) {
			return Lafu_Lantern_Api::error( 'not_found', __( 'That store list has expired. Send it again from the browser extension.', 'lafu-lantern' ) );
		}
		return array(
			'ok'    => true,
			'store' => $data['store'],
			'ids'   => $data['ids'],
		);
	}

	/**
	 * Current job and the queue.
	 *
	 * @return array job (or null), queue.
	 */
	public static function state() {
		$s = get_option( self::OPTION, array() );
		$s = is_array( $s ) ? $s : array();
		return array(
			'job'   => isset( $s['job'] ) && is_array( $s['job'] ) ? $s['job'] : null,
			'queue' => isset( $s['queue'] ) && is_array( $s['queue'] ) ? array_values( $s['queue'] ) : array(),
		);
	}

	/**
	 * Save state.
	 *
	 * @param array|null $job   Job.
	 * @param array      $queue Queue.
	 */
	private static function save( $job, array $queue ) {
		update_option(
			self::OPTION,
			array(
				'job'   => $job,
				'queue' => array_values( $queue ),
			),
			false
		);
	}

	/**
	 * Normalise a job source from the request.
	 *
	 * @param array $in source (search|feed|ids), keyword, categoryId, sort, feed, ids, status, label.
	 * @return array|WP_Error
	 */
	public static function source( array $in ) {
		$type = isset( $in['source'] ) ? sanitize_key( (string) $in['source'] ) : '';
		$job  = array(
			'source' => $type,
			'status' => isset( $in['status'] ) && 'publish' === $in['status'] ? 'publish' : 'draft',
			'label'  => isset( $in['label'] ) ? sanitize_text_field( (string) $in['label'] ) : '',
		);
		if ( 'search' === $type ) {
			$job['keyword']    = isset( $in['keyword'] ) ? sanitize_text_field( (string) $in['keyword'] ) : '';
			$job['categoryId'] = isset( $in['categoryId'] ) ? preg_replace( '/\D/', '', (string) $in['categoryId'] ) : '';
			$job['sort']       = isset( $in['sort'] ) ? sanitize_key( (string) $in['sort'] ) : '';
			if ( '' === $job['keyword'] && '' === $job['categoryId'] ) {
				return new WP_Error( 'bad_request', __( 'Search for something first.', 'lafu-lantern' ) );
			}
		} elseif ( 'feed' === $type ) {
			$job['feed'] = isset( $in['feed'] ) ? sanitize_text_field( (string) $in['feed'] ) : '';
			if ( '' === $job['feed'] ) {
				return new WP_Error( 'bad_request', __( 'Pick a collection first.', 'lafu-lantern' ) );
			}
		} elseif ( 'ids' === $type ) {
			$ids = array();
			foreach ( (array) ( isset( $in['ids'] ) ? $in['ids'] : array() ) as $raw ) {
				$id = Lafu_Lantern_Rest::ae_id( (string) $raw );
				if ( '' !== $id ) {
					$ids[ $id ] = true;
				}
			}
			$job['ids'] = array_slice( array_keys( $ids ), 0, self::MAX );
			$job['ids'] = array_map( 'strval', $job['ids'] );
			if ( ! $job['ids'] ) {
				return new WP_Error( 'bad_request', __( 'No AliExpress products found in that list.', 'lafu-lantern' ) );
			}
			if ( isset( $in['store'] ) && is_array( $in['store'] ) ) {
				$job['store'] = array(
					'id'   => preg_replace( '/\D/', '', (string) ( isset( $in['store']['id'] ) ? $in['store']['id'] : '' ) ),
					'name' => sanitize_text_field( (string) ( isset( $in['store']['name'] ) ? $in['store']['name'] : '' ) ),
				);
			}
		} else {
			return new WP_Error( 'bad_request', __( 'Unknown import source.', 'lafu-lantern' ) );
		}
		return $job;
	}

	/**
	 * One page of a search or collection.
	 *
	 * @param array $job  Job.
	 * @param int   $page Page.
	 * @return array Service answer (items, total).
	 */
	private static function page( array $job, $page ) {
		$s    = Lafu_Lantern_Pricing::settings();
		$base = array(
			'page'     => max( 1, (int) $page ),
			'pageSize' => self::PAGE,
			'country'  => $s['ship_to'],
			'currency' => get_woocommerce_currency(),
			'lang'     => Lafu_Lantern_Importer::lang(),
		);
		if ( 'feed' === $job['source'] ) {
			return Lafu_Lantern_Api::call( 'feed', $base + array( 'feed' => $job['feed'] ) );
		}
		return Lafu_Lantern_Api::call(
			'search',
			$base + array(
				'keyword'    => $job['keyword'],
				'categoryId' => $job['categoryId'],
				'sort'       => $job['sort'],
			)
		);
	}

	/**
	 * What an import would do, before it starts: products found, already in the shop, API calls.
	 *
	 * @param array $job Normalised source.
	 * @return array
	 */
	public static function preview( array $job ) {
		if ( 'ids' === $job['source'] ) {
			$found = count( $job['ids'] );
			$have  = 0;
			foreach ( $job['ids'] as $id ) {
				$have += Lafu_Lantern_Importer::find( $id ) ? 1 : 0;
			}
		} else {
			$first = self::page( $job, 1 );
			if ( empty( $first['ok'] ) ) {
				return $first;
			}
			$found = min( self::MAX, max( count( (array) $first['items'] ), (int) ( isset( $first['total'] ) ? $first['total'] : 0 ) ) );
			$seen  = 0;
			$have  = 0;
			foreach ( (array) $first['items'] as $item ) {
				++$seen;
				$have += Lafu_Lantern_Importer::find( (string) $item['id'] ) ? 1 : 0;
			}
			$have = $seen ? (int) round( $have / $seen * $found ) : 0;
		}
		$new   = max( 0, $found - $have );
		$pages = 'ids' === $job['source'] ? 0 : (int) ceil( $found / self::PAGE );
		$calls = $pages + 2 * $new; // Product + shipping per new product.
		$usage = Lafu_Lantern_Api::call( 'usage', array(), false );
		$left  = ! empty( $usage['ok'] ) && isset( $usage['remainingToday'] ) ? (int) $usage['remainingToday'] : null;
		return array(
			'ok'       => true,
			'found'    => $found,
			'existing' => $have,
			'new'      => $new,
			'calls'    => $calls,
			'left'     => $left,
			'minutes'  => (int) ceil( $new * ( self::GAP_US / 1000000 + 1.5 ) / 60 ),
			'days'     => null !== $left && $left > 0 ? (int) ceil( $calls / max( 1, $left ) ) : null,
		);
	}

	/**
	 * Start (or queue) a job.
	 *
	 * @param array $job Normalised source.
	 * @return array ok, job, queued.
	 */
	public static function start( array $job ) {
		$state = self::state();
		$job  += array(
			'id'      => wp_generate_password( 10, false ),
			'state'   => 'collecting',
			'page'    => 0,
			'total'   => 'ids' === $job['source'] ? count( $job['ids'] ) : 0,
			'todo'    => 'ids' === $job['source'] ? $job['ids'] : array(),
			'done'    => 0,
			'skipped' => 0,
			'failed'  => 0,
			'created' => array(),
			'errors'  => array(),
			'started' => time(),
			'wait'    => 0,
			'by'      => get_current_user_id(),
		);
		if ( 'ids' === $job['source'] ) {
			$job['state'] = 'importing';
			unset( $job['ids'] );
		}
		if ( $state['job'] && ! in_array( $state['job']['state'], array( 'done', 'cancelled' ), true ) ) {
			$state['queue'][] = $job;
			self::save( $state['job'], $state['queue'] );
			return array(
				'ok'     => true,
				'queued' => count( $state['queue'] ),
				'job'    => self::public_job( $job ),
			);
		}
		self::save( $job, $state['queue'] );
		self::schedule( 1 );
		return array(
			'ok'     => true,
			'queued' => 0,
			'job'    => self::public_job( $job ),
		);
	}

	/**
	 * Pause, resume or cancel the running job.
	 *
	 * @param string $what pause|resume|cancel.
	 * @return array
	 */
	public static function control( $what ) {
		$state = self::state();
		$job   = $state['job'];
		if ( ! $job ) {
			return Lafu_Lantern_Api::error( 'not_found', __( 'No import is running.', 'lafu-lantern' ) );
		}
		if ( 'cancel' === $what ) {
			$job['state'] = 'cancelled';
			self::save( $job, $state['queue'] );
			self::next_job();
		} elseif ( 'pause' === $what && ! in_array( $job['state'], array( 'done', 'cancelled' ), true ) ) {
			$job['resume'] = $job['state'];
			$job['state']  = 'paused';
			self::save( $job, $state['queue'] );
		} elseif ( 'resume' === $what && in_array( $job['state'], array( 'paused', 'quota' ), true ) ) {
			$job['state'] = ! empty( $job['resume'] ) ? $job['resume'] : ( $job['todo'] ? 'importing' : 'collecting' );
			$job['wait']  = 0;
			self::save( $job, $state['queue'] );
			self::schedule( 1 );
		}
		return array( 'ok' => true ) + self::status();
	}

	/**
	 * Status for the page (job without the long id list).
	 *
	 * @return array
	 */
	public static function status() {
		$state = self::state();
		return array(
			'job'   => $state['job'] ? self::public_job( $state['job'] ) : null,
			'queue' => array_map( array( __CLASS__, 'public_job' ), $state['queue'] ),
		);
	}

	/**
	 * A job as the page sees it.
	 *
	 * @param array $job Job.
	 * @return array
	 */
	public static function public_job( array $job ) {
		$label = '' !== $job['label'] ? $job['label'] : ( 'search' === $job['source'] ? $job['keyword'] : ( 'feed' === $job['source'] ? $job['feed'] : '' ) );
		return array(
			'id'      => (string) $job['id'],
			'source'  => (string) $job['source'],
			'label'   => (string) $label,
			'state'   => (string) $job['state'],
			'total'   => (int) $job['total'],
			'left'    => count( (array) $job['todo'] ),
			'done'    => (int) $job['done'],
			'skipped' => (int) $job['skipped'],
			'failed'  => (int) $job['failed'],
			'errors'  => array_slice( (array) $job['errors'], -5 ),
			'wait'    => (int) $job['wait'],
			'status'  => (string) $job['status'],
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
	 * Move the next queued job in, if any.
	 */
	private static function next_job() {
		$state = self::state();
		if ( ! $state['queue'] ) {
			return;
		}
		$next = array_shift( $state['queue'] );
		self::save( $next, $state['queue'] );
		self::schedule( 5 );
	}

	/**
	 * Take the step lock so the timed job and the open import page never run a step at the same time.
	 * A lock older than a step plus a minute is stale (a step that died) and is taken over.
	 *
	 * @return bool
	 */
	private static function lock() {
		$now = time();
		if ( add_option( self::LOCK, $now, '', false ) ) {
			return true;
		}
		$held = (int) get_option( self::LOCK, 0 );
		if ( $held < $now - ( self::STEP_SEC + 60 ) ) {
			update_option( self::LOCK, $now, false );
			return true;
		}
		return false;
	}

	/**
	 * Called by the import page while it shows progress: when the next step is due and none is
	 * running, run it now instead of waiting for the site's timed jobs (which may run only every
	 * few minutes). Waits the job asked for (quota, errors) are kept.
	 */
	public static function drive() {
		$job = self::state()['job'];
		if ( ! $job || ! in_array( $job['state'], array( 'collecting', 'importing' ), true ) || ! function_exists( 'as_next_scheduled_action' ) ) {
			return;
		}
		$next = as_next_scheduled_action( self::HOOK, array(), self::GROUP );
		if ( true === $next || ( is_int( $next ) && $next > time() ) ) {
			return; // Running now, or waiting on purpose.
		}
		ignore_user_abort( true );
		self::step( self::DRIVE );
	}

	/**
	 * One step: collect a page or import a few products, then schedule the next step.
	 *
	 * @param int $budget Longest run in seconds.
	 */
	public static function step( $budget = 0 ) {
		$budget = $budget > 0 ? min( (int) $budget, self::STEP_SEC ) : self::STEP_SEC;
		if ( ! self::lock() ) {
			return;
		}
		try {
			self::run_step( $budget );
		} finally {
			delete_option( self::LOCK );
		}
	}

	/**
	 * The step itself.
	 *
	 * @param int $budget Seconds.
	 */
	private static function run_step( $budget ) {
		$state = self::state();
		$job   = $state['job'];
		if ( ! $job || ! in_array( $job['state'], array( 'collecting', 'importing' ), true ) ) {
			return;
		}
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( self::STEP_SEC + 30 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- background step, bounded below.
		}
		$until = microtime( true ) + $budget;
		$delay = 3;
		while ( microtime( true ) < $until ) {
			$fresh = self::state()['job'];
			if ( ! $fresh || $fresh['id'] !== $job['id'] || ! in_array( $fresh['state'], array( 'collecting', 'importing' ), true ) ) {
				return; // Paused or cancelled meanwhile.
			}
			if ( 'collecting' === $job['state'] ) {
				$answer = self::page( $job, $job['page'] + 1 );
				if ( empty( $answer['ok'] ) ) {
					$delay = self::on_error( $job, $answer, '' );
					break;
				}
				++$job['page'];
				$job['total'] = min( self::MAX, max( $job['total'], (int) ( isset( $answer['total'] ) ? $answer['total'] : 0 ) ) );
				$items        = (array) $answer['items'];
				foreach ( $items as $item ) {
					$id = (string) $item['id'];
					if ( '' !== $id && ! in_array( $id, $job['todo'], true ) && count( $job['todo'] ) + $job['done'] + $job['skipped'] + $job['failed'] < self::MAX ) {
						$job['todo'][] = $id;
					}
				}
				if ( count( $items ) < self::PAGE || $job['page'] * self::PAGE >= $job['total'] || $job['page'] >= (int) ceil( self::MAX / self::PAGE ) ) {
					$job['state'] = 'importing';
					$job['total'] = count( $job['todo'] ) + $job['done'] + $job['skipped'] + $job['failed'];
				}
				usleep( 1100000 );
				continue;
			}
			if ( ! $job['todo'] ) {
				$job['state'] = 'done';
				break;
			}
			$id = (string) $job['todo'][0];
			if ( Lafu_Lantern_Importer::existing( $id ) ) {
				array_shift( $job['todo'] );
				++$job['skipped'];
				continue;
			}
			$result = Lafu_Lantern_Importer::import( $id, array( 'status' => $job['status'] ) );
			if ( ! empty( $result['ok'] ) ) {
				array_shift( $job['todo'] );
				++$job['done'];
				$job['wait'] = 0;
				if ( count( $job['created'] ) < 500 ) {
					$job['created'][] = (int) $result['productId'];
				}
			} else {
				$delay = self::on_error( $job, $result, $id );
				if ( $delay > 0 ) {
					break;
				}
			}
			self::save( $job, self::state()['queue'] );
			usleep( self::GAP_US );
		}
		$queue = self::state()['queue'];
		self::save( $job, $queue );
		if ( 'done' === $job['state'] ) {
			/* translators: 1: imported, 2: already in the shop, 3: failed */
			Lafu_Lantern_Sync::log( 0, sprintf( __( 'Import all finished: %1$d imported, %2$d already in the shop, %3$d failed.', 'lafu-lantern' ), $job['done'], $job['skipped'], $job['failed'] ) );
			self::next_job();
			return;
		}
		if ( in_array( $job['state'], array( 'collecting', 'importing' ), true ) ) {
			self::schedule( $delay );
		} elseif ( 'quota' === $job['state'] ) {
			self::schedule( max( 600, strtotime( 'tomorrow 00:10 UTC' ) - time() ) );
		}
	}

	/**
	 * Handle a failed call. Returns the wait before the next step (0 = carry on with the next product).
	 *
	 * @param array  $job    Job (changed in place).
	 * @param array  $answer Service answer.
	 * @param string $id     Product id ('' while collecting).
	 * @return int Seconds.
	 */
	private static function on_error( array &$job, array $answer, $id ) {
		$code = isset( $answer['error'] ) ? (string) $answer['error'] : '';
		if ( 'quota' === $code ) {
			$job['state'] = 'quota';
			return 0;
		}
		if ( in_array( $code, array( 'unavailable', 'busy', 'rate_limited', 'rate', 'limit', 'ae_limit' ), true ) ) {
			$job['wait'] = min( 600, max( 60, (int) $job['wait'] * 2 ) );
			return $job['wait'];
		}
		if ( in_array( $code, array( 'licence', 'ae_token' ), true ) ) {
			$job['resume']   = $job['state'];
			$job['state']    = 'paused';
			$job['errors'][] = isset( $answer['message'] ) ? (string) $answer['message'] : $code;
			return 0;
		}
		if ( '' === $id ) {
			$job['state']    = 'importing'; // A page that fails: import what was collected.
			$job['errors'][] = isset( $answer['message'] ) ? (string) $answer['message'] : $code;
			return 3;
		}
		array_shift( $job['todo'] );
		++$job['failed'];
		$job['errors'][] = $id . ': ' . ( isset( $answer['message'] ) ? (string) $answer['message'] : $code );
		$job['errors']   = array_slice( $job['errors'], -50 );
		return 0;
	}
}
