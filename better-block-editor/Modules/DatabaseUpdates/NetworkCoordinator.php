<?php
/**
 * Starts the pending updates of every site of a network, a few sites at a time.
 *
 * Sites already start their own updates on their own page loads; the coordinator
 * covers sites nobody visits. It is driven by the main site (network admin page
 * loads, its cron), so it only runs when BBE runs there. The only network-wide data
 * it keeps is which sites it has seen finish, which it is running and how often it
 * dispatched them; queue contents never leave a site.
 *
 * Sites finish concurrently, so the bookkeeping is changed only under a network
 * lock, held just for the bookkeeping: sites are dispatched after it is released.
 * A request that can't get it in time leaves it alone: running slots expire and
 * a site whose outcome got lost is simply dispatched again.
 *
 * @package BetterBlockEditor
 */

namespace BetterBlockEditor\Modules\DatabaseUpdates;

defined( 'ABSPATH' ) || exit;

final class NetworkCoordinator {

	/**
	 * Filter for how many sites may run updates at once.
	 */
	const CONCURRENCY_FILTER = 'wpbbe_database_updates_network_concurrency';

	const DEFAULT_CONCURRENCY = 4;

	/**
	 * Seconds without progress after which a site frees its slot.
	 */
	const RUNNING_TTL = 15 * MINUTE_IN_SECONDS;

	/**
	 * Minimum seconds between scans triggered by network admin page loads.
	 */
	const SCAN_THROTTLE = MINUTE_IN_SECONDS;

	const STATE_OPTION = WPBBE_PLUGIN_ID . '__db-update-network';

	/**
	 * Lock row in the main site's options table: OptionLock needs an options-shaped table.
	 */
	const LOCK_OPTION = WPBBE_PLUGIN_ID . '__db-update-network-lock';

	const LOCK_TTL = MINUTE_IN_SECONDS;

	/**
	 * Seconds to wait for the network lock before giving up.
	 */
	const LOCK_WAIT = 5;

	/**
	 * Seconds a finished site waits for the network lock: a lost report keeps its slot
	 * taken until it expires, and the background request has nothing else to do.
	 */
	const REPORT_LOCK_WAIT = 30;

	const THROTTLE_TRANSIENT = WPBBE_PLUGIN_ID . '__db-update-network-scan';

	const SITES_PAGE = 100;

	/**
	 * Dispatches of a site that never reported back before it is left to its own traffic.
	 */
	const MAX_ATTEMPTS = 3;

	/**
	 * Cron hook that scans the network in a fresh request, i.e. with freshly updated plugin code.
	 */
	const KICK_HOOK = 'wpbbe_database_updates_network_kick';

	/**
	 * Network admin action that gives sites that never reported back new attempts.
	 */
	const RETRY_ACTION = 'wpbbe_database_updates_network_retry';

	/** @var BackgroundRunner */
	private $runner;

	/** @var string */
	private $generation;

	/**
	 * @param BackgroundRunner $runner
	 * @param string           $generation Network-wide scan generation: the bookkeeping starts
	 *                                     over when it changes, i.e. when a release brings new
	 *                                     migrations. Must be the same on every site.
	 */
	public function __construct( BackgroundRunner $runner, string $generation ) {
		$this->runner     = $runner;
		$this->generation = $generation;
	}

	public function setup_hooks(): void {
		add_action( 'admin_init', array( $this, 'maybe_kick' ) );
		add_action( BackgroundRunner::FINISHED_ACTION, array( $this, 'site_finished' ) );
		add_action( BackgroundRunner::PROGRESSED_ACTION, array( $this, 'site_progressed' ) );
		add_action( 'upgrader_process_complete', array( $this, 'schedule_kick' ), 10, 2 );
		add_action( self::KICK_HOOK, array( $this, 'kick' ) );
		add_action( 'network_admin_notices', array( $this, 'render_notice' ) );
		add_action( 'network_admin_edit_' . self::RETRY_ACTION, array( $this, 'handle_retry' ) );
	}

	/**
	 * After BBE itself was updated, scan the network once the new code is loaded.
	 *
	 * @param \WP_Upgrader $upgrader
	 * @param array        $options
	 */
	public function schedule_kick( $upgrader, $options ): void {
		$plugins = array_merge( (array) ( $options['plugins'] ?? array() ), (array) ( $options['plugin'] ?? array() ) );

		if ( 'plugin' === ( $options['type'] ?? '' ) && in_array( WPBBE_BASE, $plugins, true ) ) {
			wp_schedule_single_event( time(), self::KICK_HOOK );
		}
	}

	public function maybe_kick(): void {
		if ( ! is_network_admin() || get_site_transient( self::THROTTLE_TRANSIENT ) ) {
			return;
		}
		set_site_transient( self::THROTTLE_TRANSIENT, 1, self::SCAN_THROTTLE );

		$this->kick();
	}

	/**
	 * Record the current site's outcome and hand its slot to the next pending site.
	 *
	 * @param string $result Updater::DONE or Updater::FAILED.
	 */
	public function site_finished( $result ): void {
		$site_id = get_current_blog_id();

		$this->change_state(
			function ( array &$state ) use ( $site_id, $result ) {
				unset( $state['running'][ $site_id ] );
				$state['sites'][ $site_id ] = Updater::FAILED === $result ? 'failed' : 'done';

				return $this->fill_slots( $state );
			},
			self::REPORT_LOCK_WAIT
		);
	}

	/**
	 * Keep the slot of a dispatched site while it makes progress, however long its updates take.
	 */
	public function site_progressed(): void {
		$site_id = get_current_blog_id();

		$this->change_state(
			function ( array &$state ) use ( $site_id ) {
				if ( isset( $state['attempts'][ $site_id ] ) && ! isset( $state['sites'][ $site_id ] ) ) {
					$state['running'][ $site_id ] = time() + self::RUNNING_TTL;
				}

				return array();
			}
		);
	}

	public function kick(): void {
		$this->change_state(
			function ( array &$state ) {
				return $this->fill_slots( $state );
			}
		);
	}

	/**
	 * @return array{total: int, done: int, running: int, failed: int, unreachable: int, pending: int}
	 */
	public function summary(): array {
		$state = $this->state();
		$total = (int) get_sites( array_merge( $this->site_query(), array( 'count' => true ) ) );

		// Count only sites still on the network, like the total.
		$listed   = array_flip( $this->listed( array_keys( $state['sites'] + $state['running'] ) ) );
		$outcomes = array_count_values( array_intersect_key( $state['sites'], $listed ) );
		$counts   = array(
			'total'       => $total,
			'done'        => $outcomes['done'] ?? 0,
			'running'     => count( array_intersect_key( $state['running'], $listed ) ),
			'failed'      => $outcomes['failed'] ?? 0,
			'unreachable' => count( $this->unreachable_site_ids( $state ) ),
		);

		$counts['pending'] = max( 0, $total - $counts['done'] - $counts['running'] - $counts['failed'] - $counts['unreachable'] );

		return $counts;
	}

	public function render_notice(): void {
		if ( ! current_user_can( 'manage_network_options' ) ) {
			return;
		}

		$summary = $this->summary();
		if ( 0 === $summary['running'] + $summary['pending'] + $summary['failed'] + $summary['unreachable'] ) {
			return;
		}

		$message = esc_html(
			sprintf(
				/* translators: 1: sites done, 2: sites running, 3: sites pending, 4: sites failed */
				__( 'Better Block Editor content updates across the network: %1$d done, %2$d running, %3$d pending, %4$d failed.', 'better-block-editor' ),
				$summary['done'],
				$summary['running'],
				$summary['pending'],
				$summary['failed']
			)
		);

		if ( $summary['unreachable'] ) {
			$retry_url = wp_nonce_url( network_admin_url( 'edit.php?action=' . self::RETRY_ACTION ), self::RETRY_ACTION );
			$message  .= ' ' . esc_html(
				sprintf(
					/* translators: %d: number of sites */
					_n( '%d site never reported back.', '%d sites never reported back.', $summary['unreachable'], 'better-block-editor' ),
					$summary['unreachable']
				)
			) . ' <a href="' . esc_url( $retry_url ) . '">' . esc_html__( 'Try again', 'better-block-editor' ) . '</a>';
		}

		Notices::render( $summary['failed'] || $summary['unreachable'] ? 'warning' : 'info', $message );
	}

	public function handle_retry(): void {
		if ( ! current_user_can( 'manage_network_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'better-block-editor' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::RETRY_ACTION );

		$this->change_state(
			function ( array &$state ) {
				foreach ( $this->unreachable_site_ids( $state ) as $site_id ) {
					$state['attempts'][ $site_id ] = 0;
				}

				return $this->fill_slots( $state );
			}
		);

		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : network_admin_url() );
		exit;
	}

	/**
	 * Change the bookkeeping under the network lock, then dispatch the sites that got
	 * a slot and make sure a follow-up scan is due.
	 *
	 * @param callable $change    Receives the state by reference; returns the IDs of the sites to dispatch.
	 * @param int      $lock_wait Seconds to wait for the network lock.
	 */
	private function change_state( callable $change, int $lock_wait = self::LOCK_WAIT ): void {
		global $wpdb;

		if ( ! $this->main_site_runs_bbe() ) {
			return;
		}

		$lock = new OptionLock( self::LOCK_OPTION, self::LOCK_TTL, $wpdb->get_blog_prefix( get_main_site_id() ) . 'options' );
		if ( ! $lock->acquire( $lock_wait ) ) {
			return;
		}

		try {
			// Another request may have changed it since this one cached it.
			wp_cache_delete( get_current_network_id() . ':' . self::STATE_OPTION, 'site-options' );

			$state    = $this->state();
			$site_ids = $change( $state );

			// A long scan can outlast the lock; then another request owns the state.
			if ( ! $lock->refresh() ) {
				return;
			}
			$this->save_state( $state );
		} finally {
			$lock->release();
		}

		// Outside the lock: finishing sites must not wait for these requests to report.
		foreach ( $site_ids as $site_id ) {
			switch_to_blog( $site_id );
			$this->runner->start();
			restore_current_blog();
		}

		$this->schedule_follow_up( $state );
	}

	/**
	 * Give free slots to unfinished sites: first those not dispatched yet in this
	 * generation, then those whose slot expired without a report, so unreachable
	 * sites can't starve the rest. Each site decides in its own request whether it has
	 * pending updates: a switched-to site keeps this request's plugins, so lists
	 * registered only by the site's own plugins are invisible here.
	 *
	 * @return int[] The sites to dispatch.
	 */
	private function fill_slots( array &$state ): array {
		$dispatch = array();
		$slots    = $this->concurrency() - count( $state['running'] );

		// New sites get higher IDs, so a cursor finds every site not scanned yet in one pass.
		while ( $slots > 0 ) {
			$site_ids = $this->site_ids_after( $state['cursor'] );
			if ( ! $site_ids ) {
				break;
			}

			foreach ( $site_ids as $site_id ) {
				if ( $slots <= 0 ) {
					break 2;
				}
				$state['cursor'] = $site_id;

				// Finished on its own traffic before the scan got here.
				if ( ! isset( $state['sites'][ $site_id ] ) && $this->take_slot( $site_id, $state ) ) {
					$dispatch[] = $site_id;
					--$slots;
				}
			}
		}

		foreach ( $this->retry_site_ids( $state ) as $site_id ) {
			if ( $slots <= 0 ) {
				break;
			}
			if ( $this->take_slot( $site_id, $state ) ) {
				$dispatch[] = $site_id;
				--$slots;
			}
		}

		return $dispatch;
	}

	/**
	 * Book a slot and an attempt for a site about to be dispatched.
	 *
	 * @return bool False for a site that doesn't run BBE: it has nothing to update.
	 */
	private function take_slot( int $site_id, array &$state ): bool {
		if ( ! $this->is_plugin_active_on( $site_id ) ) {
			$state['sites'][ $site_id ] = 'done';

			return false;
		}

		$state['running'][ $site_id ]  = time() + self::RUNNING_TTL;
		$state['attempts'][ $site_id ] = ( $state['attempts'][ $site_id ] ?? 0 ) + 1;

		return true;
	}

	/**
	 * Sites dispatched before that never reported back and may be tried again, fewest attempts first.
	 *
	 * @return int[]
	 */
	private function retry_site_ids( array $state ): array {
		$attempts = array_filter(
			$this->unreported_attempts( $state ),
			function ( $count ) {
				return $count < self::MAX_ATTEMPTS;
			}
		);
		asort( $attempts );

		return $this->listed( array_keys( $attempts ) );
	}

	/**
	 * Sites that used up their attempts without ever reporting back.
	 *
	 * @return int[]
	 */
	private function unreachable_site_ids( array $state ): array {
		$attempts = array_filter(
			$this->unreported_attempts( $state ),
			function ( $count ) {
				return $count >= self::MAX_ATTEMPTS;
			}
		);

		return $this->listed( array_keys( $attempts ) );
	}

	/**
	 * @return array<int, int> Attempts of dispatched sites that are neither finished nor running.
	 */
	private function unreported_attempts( array $state ): array {
		return array_diff_key( $state['attempts'], $state['sites'], $state['running'] );
	}

	/**
	 * Keep, in order, the sites not deleted, archived or marked spam since.
	 *
	 * @param int[] $site_ids
	 *
	 * @return int[]
	 */
	private function listed( array $site_ids ): array {
		if ( ! $site_ids ) {
			return array();
		}

		$listed = get_sites(
			array_merge(
				$this->site_query(),
				array(
					'fields'   => 'ids',
					'site__in' => $site_ids,
					'number'   => count( $site_ids ),
				)
			)
		);

		return array_values( array_intersect( $site_ids, array_map( 'intval', $listed ) ) );
	}

	/**
	 * While sites run, scan again once their slots could have expired, so a site whose
	 * loopback never reported back is dispatched again. Scheduled on the main site,
	 * whose cron runs on its own traffic, unlike that of an unvisited site.
	 */
	private function schedule_follow_up( array $state ): void {
		if ( ! $state['running'] ) {
			return;
		}

		switch_to_blog( get_main_site_id() );
		if ( ! wp_next_scheduled( self::KICK_HOOK ) ) {
			wp_schedule_single_event( time() + self::RUNNING_TTL + MINUTE_IN_SECONDS, self::KICK_HOOK );
		}
		restore_current_blog();
	}

	/**
	 * Network admin and the follow-up scans run on the main site, so without BBE there nothing would drive the coordinator.
	 */
	private function main_site_runs_bbe(): bool {
		return $this->is_plugin_active_on( get_main_site_id() );
	}

	private function is_plugin_active_on( int $site_id ): bool {
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		return is_plugin_active_for_network( WPBBE_BASE )
			|| in_array( WPBBE_BASE, (array) get_blog_option( $site_id, 'active_plugins', array() ), true );
	}

	/**
	 * Network bookkeeping of the current generation, pruned of expired running slots.
	 *
	 * @return array{generation: string, cursor: int, sites: array<int, string>, running: array<int, int>, attempts: array<int, int>}
	 */
	private function state(): array {
		$state = get_site_option( self::STATE_OPTION );

		if ( ! is_array( $state ) || ( $state['generation'] ?? null ) !== $this->generation ) {
			return array(
				'generation' => $this->generation,
				'cursor'     => 0,
				'sites'      => array(),
				'running'    => array(),
				'attempts'   => array(),
			);
		}

		$state['running'] = array_filter(
			(array) $state['running'],
			function ( $expires ) {
				return $expires > time();
			}
		);

		return $state;
	}

	private function save_state( array $state ): void {
		update_site_option( self::STATE_OPTION, $state );
	}

	private function concurrency(): int {
		return max( 1, (int) apply_filters( self::CONCURRENCY_FILTER, self::DEFAULT_CONCURRENCY ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- prefixed name in the constant.
	}

	/**
	 * The next page of the network's sites, by ID. Queried directly: get_sites() can only page by offset,
	 * which shifts when sites are added or removed.
	 *
	 * @return int[]
	 */
	private function site_ids_after( int $cursor ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read once per page of a scan.
		$site_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT blog_id FROM {$wpdb->blogs}
				WHERE site_id = %d AND archived = 0 AND spam = 0 AND deleted = 0 AND blog_id > %d
				ORDER BY blog_id ASC LIMIT %d",
				get_current_network_id(),
				$cursor,
				self::SITES_PAGE
			)
		);

		return array_map( 'intval', $site_ids );
	}

	private function site_query(): array {
		return array(
			'network_id' => get_current_network_id(),
			'archived'   => 0,
			'spam'       => 0,
			'deleted'    => 0,
		);
	}
}
