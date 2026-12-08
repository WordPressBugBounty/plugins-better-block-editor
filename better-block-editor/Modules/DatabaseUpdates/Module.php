<?php
/**
 * Database Updates Module: keeps the data BBE stores in line with the running plugin version.
 *
 * @package BetterBlockEditor
 */

namespace BetterBlockEditor\Modules\DatabaseUpdates;

use BetterBlockEditor\Base\ModuleBase;
use BetterBlockEditor\Modules\DatabaseUpdates\Migrations\V2_0_0\ColumnsStackOnBreakpoint;
use BetterBlockEditor\Modules\DatabaseUpdates\Migrations\V2_0_0\FlexItemPreventShrinking;
use BetterBlockEditor\Modules\DatabaseUpdates\Migrations\V2_0_0\ModuleSettings;
use BetterBlockEditor\Modules\DatabaseUpdates\Migrations\V2_0_0\NavigationOverlayMenuCleanup;
use BetterBlockEditor\Modules\DatabaseUpdates\Migrations\V2_0_0\NavigationOverlayMenuOnBreakpoint;
use BetterBlockEditor\Modules\DatabaseUpdates\Migrations\V2_0_0\ResponsiveButtons;
use BetterBlockEditor\Modules\DatabaseUpdates\Migrations\V2_0_0\ResponsiveCleanup;
use BetterBlockEditor\Modules\DatabaseUpdates\Migrations\V2_0_0\ResponsiveDimensions;
use BetterBlockEditor\Modules\DatabaseUpdates\Migrations\V2_0_0\ResponsiveEmptyCleanup;
use BetterBlockEditor\Modules\DatabaseUpdates\Migrations\V2_0_0\ResponsiveFlexLayout;
use BetterBlockEditor\Modules\DatabaseUpdates\Migrations\V2_0_0\ResponsiveGrid;
use BetterBlockEditor\Modules\DatabaseUpdates\Migrations\V2_0_0\ResponsiveGroupJustification;
use BetterBlockEditor\Modules\DatabaseUpdates\Migrations\V2_0_0\ResponsivePostTemplate;
use BetterBlockEditor\Modules\DatabaseUpdates\Migrations\V2_0_0\ResponsiveTextAlign;
use BetterBlockEditor\Modules\DatabaseUpdates\Migrations\V2_0_0\ResponsiveVisibility;

defined( 'ABSPATH' ) || exit;

class Module extends ModuleBase {

	const MODULE_IDENTIFIER = 'core-database-updates';

	const IS_CORE_MODULE = true;

	/**
	 * Last release without database updates: a site with no stored database
	 * version may hold data from it, so every migration above it runs once.
	 */
	const PREEXISTING_VERSION = '1.8.1';

	public function setup_hooks() {
		// Priority 0: BBE's own list runs before any list added by extensions.
		add_filter( Updater::LISTS_FILTER, array( $this, 'register_migration_list' ), 0 );

		/** @disregard P1011 WP_CLI is defined by WP-CLI. */
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			/** @disregard P1009 WP_CLI is provided by WP-CLI. */
			\WP_CLI::add_command( 'bbe db-update', Cli::class );
		}

		// Updates run only from WP-CLI (`wp bbe db-update run`): no background runs, notices or network scans.
		/** @disregard P1011 WPBBE_DB_UPDATES_MANUAL is optionally defined in wp-config.php. */
		if ( defined( 'WPBBE_DB_UPDATES_MANUAL' ) && WPBBE_DB_UPDATES_MANUAL ) {
			return;
		}

		$runner = new BackgroundRunner();
		$runner->setup_hooks();

		( new Notices( $runner ) )->setup_hooks();

		if ( is_multisite() ) {
			( new NetworkCoordinator( $runner, self::migration_list()->target_version() ) )->setup_hooks();
		}
	}

	/**
	 * @param MigrationList[] $lists
	 *
	 * @return MigrationList[]
	 */
	public function register_migration_list( $lists ) {
		array_unshift( $lists, self::migration_list() );

		return $lists;
	}

	private static function migration_list(): MigrationList {
		return new MigrationList(
			WPBBE_PLUGIN_ID,
			array(
				'2.0.0' => array(
					new PostContentMigration(
						array(
							new ResponsiveTextAlign(),
							new ResponsiveGrid(),
							new ResponsiveFlexLayout(),
							new FlexItemPreventShrinking(),
							new ResponsiveGroupJustification(),
							new ResponsiveButtons(),
							new ResponsivePostTemplate(),
							new ResponsiveDimensions(),
							new ResponsiveCleanup(),
							new ColumnsStackOnBreakpoint(),
							new ResponsiveEmptyCleanup(),
							new ResponsiveVisibility(),
							new NavigationOverlayMenuOnBreakpoint(),
							new NavigationOverlayMenuCleanup(),
						)
					),
					new ModuleSettings(),
				),
			),
			self::PREEXISTING_VERSION
		);
	}
}
