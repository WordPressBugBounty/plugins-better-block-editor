<?php
/**
 * Runs the current site's pending updates in background slices.
 *
 * Pending work arms a per-site WP-cron event, which every cron runner (wp-cron.php
 * or `wp cron event run`) picks up; that is the guarantee. On web requests a
 * non-blocking loopback to the site's own admin-ajax also runs a slice right away
 * and dispatches the next one while work remains.
 *
 * All state lives in the site's own options, so the sites of a network run
 * independently of each other.
 *
 * @package BetterBlockEditor
 */

namespace BetterBlockEditor\Modules\DatabaseUpdates;

defined( 'ABSPATH' ) || exit;

final class BackgroundRunner {

	const AJAX_ACTION = 'wpbbe_database_updates';

	const CRON_HOOK = 'wpbbe_database_updates_cron';

	const CRON_SCHEDULE = 'wpbbe_database_updates_interval';

	/**
	 * How far out web requests schedule the cron run, as loopbacks normally do the
	 * work; where they are broken, each run is a whole slice of progress.
	 */
	const CRON_INTERVAL = 5 * MINUTE_IN_SECONDS;

	/**
	 * Fires after a slice ends with the run finished, successfully or not.
	 *
	 * @param string $result Updater::DONE or Updater::FAILED.
	 */
	const FINISHED_ACTION = 'wpbbe_database_updates_finished';

	/**
	 * Fires after a slice made progress and the run goes on in another slice.
	 */
	const PROGRESSED_ACTION = 'wpbbe_database_updates_progressed';

	/**
	 * Seconds of work per slice; well below common max_execution_time limits.
	 */
	const TIME_BUDGET = 20;

	/**
	 * Minimum seconds between dispatches triggered by ordinary page loads.
	 */
	const DISPATCH_THROTTLE = 60;

	const TOKEN_OPTION = WPBBE_PLUGIN_ID . '__db-update-token';

	const THROTTLE_TRANSIENT = WPBBE_PLUGIN_ID . '__db-update-dispatched';

	/**
	 * Set when a background run finished pending work; read once by consume_completed().
	 */
	private const COMPLETED_OPTION = WPBBE_PLUGIN_ID . '__db-update-completed';

	public function setup_hooks(): void {
		add_action( 'wp_ajax_' . self::AJAX_ACTION, array( $this, 'handle_request' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX_ACTION, array( $this, 'handle_request' ) );
		add_action( self::CRON_HOOK, array( $this, 'run_slice' ) );
		add_filter( 'cron_schedules', array( $this, 'add_cron_schedule' ) );

		// Core's fatal error check runs in maintenance mode and may roll the update back.
		$is_fatal_error_check = defined( 'WP_SANDBOX_SCRAPING' ) && WP_SANDBOX_SCRAPING;
		if ( ! wp_doing_ajax() && ! $is_fatal_error_check ) {
			add_action( 'init', array( $this, 'maybe_start' ), 20 );
		}
	}

	/**
	 * Start the current site's pending updates: through cron in cron and WP-CLI
	 * requests, with a throttled loopback in the others.
	 */
	public function maybe_start(): void {
		$updater = Updater::from_registry();

		if ( ! $updater->is_pending() || $updater->has_failed() ) {
			wp_clear_scheduled_hook( self::CRON_HOOK );
			return;
		}

		if ( wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			// Cron runners read due events after `init`, so this pass runs the slice.
			// `wp cron event run` is not flagged as cron yet, so any WP-CLI command counts;
			// a loopback from those would race `wp bbe db-update run` for the lock.
			$this->arm_cron( 0 );
			return;
		}

		if ( get_transient( self::THROTTLE_TRANSIENT ) ) {
			return;
		}
		set_transient( self::THROTTLE_TRANSIENT, 1, self::DISPATCH_THROTTLE );

		$this->start();
	}

	/**
	 * Dispatch a slice for the current site (also when switched to it) and arm the cron fallback.
	 */
	public function start(): void {
		$this->arm_cron( self::CRON_INTERVAL );

		wp_remote_post(
			admin_url( 'admin-ajax.php' ),
			array(
				'blocking'  => false,
				'timeout'   => 0.01,
				'body'      => array(
					'action' => self::AJAX_ACTION,
					'token'  => $this->token(),
				),
				/** This filter is documented in wp-includes/class-wp-http-streams.php */
				'sslverify' => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter.
			)
		);
	}

	public function handle_request(): void {
		// The token, not a nonce, authenticates the loopback: it must work without
		// cookies, e.g. when the network coordinator starts a site on another domain.
		$token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! hash_equals( $this->token(), $token ) ) {
			wp_die( '', '', array( 'response' => 403 ) );
		}

		ignore_user_abort( true );
		$this->run_slice();
		wp_die();
	}

	public function run_slice(): void {
		wp_raise_memory_limit( 'admin' );

		$updater  = Updater::from_registry();
		$had_work = $updater->is_pending();
		$result   = $updater->run( self::TIME_BUDGET );

		if ( Updater::PAUSED === $result ) {
			$this->start();
			do_action( self::PROGRESSED_ACTION ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- prefixed name in the constant.
			return;
		}

		if ( Updater::LOCKED === $result ) {
			return;
		}

		wp_clear_scheduled_hook( self::CRON_HOOK );

		if ( Updater::DONE === $result && $had_work ) {
			update_option( self::COMPLETED_OPTION, '1' );
		}

		do_action( self::FINISHED_ACTION, $result ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- prefixed name in the constant.
	}

	/**
	 * Make sure the cron event runs a slice within $delay seconds, and every interval after.
	 *
	 * @param int $delay Seconds from now.
	 */
	private function arm_cron( int $delay ): void {
		$first_run = time() + $delay;
		$next_run  = wp_next_scheduled( self::CRON_HOOK );

		if ( $next_run && $next_run <= $first_run ) {
			return;
		}

		wp_clear_scheduled_hook( self::CRON_HOOK );
		wp_schedule_event( $first_run, self::CRON_SCHEDULE, self::CRON_HOOK );
	}

	/**
	 * Whether a background run finished pending work since the last call.
	 */
	public function consume_completed(): bool {
		// Autoloaded, also while unset, so admin page loads don't query for it.
		$completed = get_option( self::COMPLETED_OPTION, null );
		if ( null === $completed ) {
			add_option( self::COMPLETED_OPTION, '0' );
		}
		if ( '1' !== $completed ) {
			return false;
		}
		update_option( self::COMPLETED_OPTION, '0' );

		return true;
	}

	/**
	 * @param array $schedules
	 *
	 * @return array
	 */
	public function add_cron_schedule( $schedules ) {
		$schedules[ self::CRON_SCHEDULE ] = array(
			'interval' => self::CRON_INTERVAL,
			'display'  => __( 'Every 15 minutes (Better Block Editor database updates)', 'better-block-editor' ),
		);

		return $schedules;
	}

	private function token(): string {
		$token = get_option( self::TOKEN_OPTION );

		if ( ! $token ) {
			$token = wp_generate_password( 32, false );
			update_option( self::TOKEN_OPTION, $token, false );
		}

		return $token;
	}
}
