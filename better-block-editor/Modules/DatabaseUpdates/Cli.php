<?php
/**
 * WP-CLI commands for database updates.
 *
 * Run them for several sites at once from the shell, e.g.
 * `wp site list --field=url | xargs -P 4 -I{} wp --url={} bbe db-update run`.
 *
 * @package BetterBlockEditor
 */

namespace BetterBlockEditor\Modules\DatabaseUpdates;

use WP_CLI;

defined( 'ABSPATH' ) || exit;

final class Cli {

	/**
	 * Run all pending database updates for the site, without a time limit.
	 *
	 * ## OPTIONS
	 *
	 * [--retry]
	 * : Clear a recorded failure first and retry the failed migration.
	 *
	 * @param array $args
	 * @param array $assoc_args
	 */
	public function run( $args, $assoc_args ) {
		$updater = Updater::from_registry();

		if ( WP_CLI\Utils\get_flag_value( $assoc_args, 'retry', false ) ) {
			$updater->retry();
		}

		// Without a time budget a run pauses only when memory runs low; each pass still
		// completes a step, so free the in-memory object cache and go on.
		do {
			$result = $updater->run();
			if ( wp_cache_supports( 'flush_runtime' ) ) {
				wp_cache_flush_runtime();
			}
		} while ( Updater::PAUSED === $result );

		if ( Updater::LOCKED === $result ) {
			WP_CLI::error( __( 'Another database update is running on this site. Try again later.', 'better-block-editor' ) );
		}

		if ( Updater::FAILED === $result ) {
			$this->status( array(), array() );
			WP_CLI::error( __( 'Database update failed. Fix the cause, then run again with --retry.', 'better-block-editor' ) );
		}

		WP_CLI::success( __( 'Database is up to date.', 'better-block-editor' ) );
	}

	/**
	 * Show stored and target versions, progress and the last error of each migration list.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - yaml
	 * ---
	 *
	 * @param array $args
	 * @param array $assoc_args
	 */
	public function status( $args, $assoc_args ) {
		$rows = array();
		foreach ( Updater::from_registry()->status() as $list_id => $status ) {
			$progress = $status['progress'];
			$rows[]   = array(
				'list'           => $list_id,
				'stored_version' => $status['stored_version'],
				'target_version' => $status['target_version'],
				/* translators: 1: version, 2: migration number within the version */
				'progress'       => $progress ? sprintf( __( '%1$s, migration #%2$d', 'better-block-editor' ), $progress['version'], $progress['index'] + 1 ) : '',
				'error'          => $status['error'] ? sprintf( '%s: %s', $status['error']['version'], $status['error']['message'] ) : '',
			);
		}

		WP_CLI\Utils\format_items(
			$assoc_args['format'] ?? 'table',
			$rows,
			array( 'list', 'stored_version', 'target_version', 'progress', 'error' )
		);
	}
}
