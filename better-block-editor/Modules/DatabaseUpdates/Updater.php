<?php
/**
 * Runs pending migrations of every registered migration list on the current site.
 *
 * @package BetterBlockEditor
 */

namespace BetterBlockEditor\Modules\DatabaseUpdates;

defined( 'ABSPATH' ) || exit;

final class Updater {

	/**
	 * Filter that receives and returns the MigrationList[] to run, in order.
	 */
	const LISTS_FILTER = 'wpbbe_database_updates_migration_lists';

	/** Every pending migration has run. */
	const DONE = 'done';

	/** The time or memory budget ran out; pending work remains. */
	const PAUSED = 'paused';

	/** A migration threw; nothing runs again until retry(). */
	const FAILED = 'failed';

	/** Another run holds this site's lock, or took it over from this run. */
	const LOCKED = 'locked';

	/**
	 * Seconds without progress after which a lock left by a crashed run is ignored.
	 */
	const LOCK_TTL = 600;

	const LOCK_OPTION = WPBBE_PLUGIN_ID . '__db-update-lock';

	/**
	 * Requests that may die (fatal error, timeout) during the same step before the site fails.
	 */
	const MAX_STEP_ATTEMPTS = 3;

	/** @var MigrationList[] */
	private $lists;

	/** @var OptionLock|null This run's lock on the site. */
	private $lock;

	/**
	 * @param MigrationList[] $lists
	 */
	public function __construct( array $lists ) {
		$this->lists = $lists;
	}

	public static function from_registry(): self {
		return new self( (array) apply_filters( self::LISTS_FILTER, array() ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- prefixed name in the constant.
	}

	/**
	 * Whether any list on the current site is below its target version.
	 */
	public function is_pending(): bool {
		foreach ( $this->lists as $migration_list ) {
			if ( $migration_list->versions_after( $this->stored_version( $migration_list ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Run pending migrations, resuming any work an earlier run left unfinished.
	 *
	 * @param float $time_budget Seconds to keep working before pausing; 0 runs until done.
	 *
	 * @return string One of the status constants.
	 */
	public function run( float $time_budget = 0.0 ): string {
		global $wpdb;

		$this->lock = new OptionLock( self::LOCK_OPTION, self::LOCK_TTL, $wpdb->options );
		if ( ! $this->lock->acquire() ) {
			return self::LOCKED;
		}

		try {
			// The previous holder may have changed the state since this request read it.
			$this->forget_cached_state();
			if ( $this->has_failed() ) {
				return self::FAILED;
			}

			return $this->run_locked( $time_budget );
		} finally {
			$this->lock->release();
		}
	}

	private function run_locked( float $time_budget ): string {
		$deadline   = $time_budget > 0 ? microtime( true ) + $time_budget : null;
		$steps_done = 0;

		foreach ( $this->lists as $migration_list ) {
			foreach ( $migration_list->versions_after( $this->stored_version( $migration_list ) ) as $version ) {
				$migrations = $migration_list->migrations( $version );
				$count      = count( $migrations );
				$progress   = $this->progress( $migration_list, $version );

				while ( $progress['index'] < $count ) {
					if ( $steps_done > 0 && $this->budget_exhausted( $deadline ) ) {
						return self::PAUSED;
					}

					// A fatal error or timeout can't be caught: count attempts so a step
					// that keeps killing its request fails the site instead of looping.
					if ( $progress['attempts'] >= self::MAX_STEP_ATTEMPTS ) {
						/* translators: %d: number of attempts */
						$this->record_error( $migration_list, $version, sprintf( __( 'The update stopped unexpectedly %d times at the same step; see the PHP error log.', 'better-block-editor' ), $progress['attempts'] ) );

						return self::FAILED;
					}
					++$progress['attempts'];
					update_option( $this->progress_option( $migration_list ), $progress, false );

					$error = null;
					try {
						$cursor = $migrations[ $progress['index'] ]->run( $progress['cursor'] );
					} catch ( \Throwable $e ) {
						$error = $e;
					}
					++$steps_done;

					// Another run took the lock over as stale: it owns the progress from now on.
					if ( ! $this->lock->refresh() ) {
						return self::LOCKED;
					}

					if ( $error ) {
						$this->record_error( $migration_list, $version, $error->getMessage() );

						return self::FAILED;
					}

					if ( null === $cursor ) {
						++$progress['index'];
					}
					$progress['cursor']   = $cursor;
					$progress['attempts'] = 0;
					update_option( $this->progress_option( $migration_list ), $progress, false );
				}

				update_option( $this->version_option( $migration_list ), $version );
				delete_option( $this->progress_option( $migration_list ) );
			}
		}

		return self::DONE;
	}

	/**
	 * @return array<string, string> Target version of each list, keyed by list id.
	 */
	public function target_versions(): array {
		$targets = array();
		foreach ( $this->lists as $migration_list ) {
			$targets[ $migration_list->id() ] = $migration_list->target_version();
		}

		return $targets;
	}

	public function has_failed(): bool {
		foreach ( $this->lists as $migration_list ) {
			if ( $this->error( $migration_list ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Clear recorded failures so the next run retries the failed migration.
	 */
	public function retry(): void {
		foreach ( $this->lists as $migration_list ) {
			delete_option( $this->error_option( $migration_list ) );

			$progress = get_option( $this->progress_option( $migration_list ), null );
			if ( is_array( $progress ) ) {
				$progress['attempts'] = 0;
				update_option( $this->progress_option( $migration_list ), $progress, false );
			}
		}
	}

	/**
	 * @return array<string, array{stored_version: string, target_version: string, progress: array|null, error: array{version: string, message: string}|null}>
	 */
	public function status(): array {
		$status = array();
		foreach ( $this->lists as $migration_list ) {
			$status[ $migration_list->id() ] = array(
				'stored_version' => $this->stored_version( $migration_list ),
				'target_version' => $migration_list->target_version(),
				'progress'       => get_option( $this->progress_option( $migration_list ), null ),
				'error'          => $this->error( $migration_list ),
			);
		}

		return $status;
	}

	/**
	 * The list's stored version, recorded on first sight. An unversioned site may hold
	 * data from before the list existed (sites on default settings store no options to
	 * tell), so it starts at the list's preexisting version and runs every migration
	 * above it; migrations are idempotent, so on a fresh site they find nothing to do.
	 */
	private function stored_version( MigrationList $migration_list ): string {
		global $wpdb;

		$option  = $this->version_option( $migration_list );
		$version = get_option( $option, null );

		if ( null === $version ) {
			// Insert only (add_option() upserts): this runs without the lock, and another
			// request may have stored a version, even finished updates, since this one looked.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->query(
				$wpdb->prepare(
					"INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'auto')",
					$option,
					$migration_list->preexisting_version() ?? $migration_list->target_version()
				)
			);
			$this->forget_cached_state();
			$version = get_option( $option );
		}

		return (string) $version;
	}

	/**
	 * Where the list's unfinished version stands: which migration runs next and its cursor.
	 *
	 * @return array{version: string, index: int, cursor: mixed, attempts: int}
	 */
	private function progress( MigrationList $migration_list, string $version ): array {
		$progress = get_option( $this->progress_option( $migration_list ), null );

		if ( ! is_array( $progress ) || ( $progress['version'] ?? null ) !== $version ) {
			return array(
				'version'  => $version,
				'index'    => 0,
				'cursor'   => null,
				'attempts' => 0,
			);
		}

		return $progress + array( 'attempts' => 0 );
	}

	private function record_error( MigrationList $migration_list, string $version, string $message ): void {
		$error = array(
			'version' => $version,
			'message' => $message,
		);
		update_option( $this->error_option( $migration_list ), $error, false );
	}

	private function budget_exhausted( ?float $deadline ): bool {
		if ( null !== $deadline && microtime( true ) >= $deadline ) {
			return true;
		}

		$memory_limit = wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );

		return $memory_limit > 0 && memory_get_usage( true ) >= $memory_limit * 0.9;
	}

	/**
	 * Drop this request's cached copies of the update state, so the next reads hit the database
	 * (or a shared object cache, which every write goes through).
	 */
	private function forget_cached_state(): void {
		foreach ( $this->lists as $migration_list ) {
			wp_cache_delete( $this->version_option( $migration_list ), 'options' );
			wp_cache_delete( $this->progress_option( $migration_list ), 'options' );
			wp_cache_delete( $this->error_option( $migration_list ), 'options' );
		}
		// The stored version is autoloaded; missing options are remembered here.
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	}

	private function version_option( MigrationList $migration_list ): string {
		return $migration_list->id() . '__db-version';
	}

	private function error( MigrationList $migration_list ): ?array {
		$error = get_option( $this->error_option( $migration_list ), null );

		return is_array( $error ) ? $error : null;
	}

	private function error_option( MigrationList $migration_list ): string {
		return $migration_list->id() . '__db-update-error';
	}

	private function progress_option( MigrationList $migration_list ): string {
		return $migration_list->id() . '__db-update-progress';
	}
}
