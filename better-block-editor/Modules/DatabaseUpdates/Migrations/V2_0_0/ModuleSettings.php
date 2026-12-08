<?php
/**
 * Transfer legacy module enablement settings to their replacements.
 * The legacy modules must be removed before this migration runs: removing their
 * options while they are still registered would restore their enabled defaults.
 *
 * @package BetterBlockEditor
 */

namespace BetterBlockEditor\Modules\DatabaseUpdates\Migrations\V2_0_0;

use BetterBlockEditor\Core\Settings;
use BetterBlockEditor\Modules\DatabaseUpdates\MigrationInterface;

defined( 'ABSPATH' ) || exit;

/** Migrate enablement after all post content has been processed. */
final class ModuleSettings implements MigrationInterface {

	/** Retained to make retries safe even after legacy options have been removed. */
	const SNAPSHOT_OPTION = WPBBE_PLUGIN_ID . '__module-settings-migration-1-9-0';

	/** Legacy identifier => replacement identifier. */
	const MODULES = array(
		'columns-responsive'          => 'columns-stack-on-breakpoint',
		'navigation-responsive'       => 'navigation-overlay-menu-on-breakpoint',
		'block-responsive-visibility' => 'block-visibility',
		'row-responsive'              => 'group-reverse-orientation',
		'buttons-responsive'          => 'buttons-reverse-orientation',
	);

	/**
	 * {@inheritDoc}
	 *
	 * @param mixed $cursor Unused.
	 * @throws \RuntimeException If the settings cannot be migrated.
	 */
	public function run( $cursor ) {
		$snapshot = get_option( self::SNAPSHOT_OPTION, null );
		if ( null === $snapshot ) {
			$states = array();
			foreach ( self::MODULES as $old => $new ) {
				// All five legacy modules defaulted to enabled when no option was saved.
				$states[ $old ] = Settings::is_module_enabled( $old, true ) ? '1' : '0';
			}
			$snapshot = array(
				'states' => $states,
				'done'   => false,
			);
			if ( ! add_option( self::SNAPSHOT_OPTION, $snapshot, '', false ) ) {
				throw new \RuntimeException( esc_html__( 'Could not save legacy module settings for migration.', 'better-block-editor' ) );
			}
		}

		if ( ! is_array( $snapshot ) || ! isset( $snapshot['done'] ) || ! is_bool( $snapshot['done'] ) ) {
			throw new \RuntimeException( esc_html__( 'Invalid legacy module settings migration snapshot.', 'better-block-editor' ) );
		}
		if ( $snapshot['done'] ) {
			return null;
		}
		if ( ! isset( $snapshot['states'] ) || ! is_array( $snapshot['states'] ) ) {
			throw new \RuntimeException( esc_html__( 'Invalid legacy module settings migration snapshot.', 'better-block-editor' ) );
		}

		foreach ( self::MODULES as $old => $new ) {
			if ( ! isset( $snapshot['states'][ $old ] ) || ! in_array( $snapshot['states'][ $old ], array( '0', '1' ), true ) ) {
				throw new \RuntimeException( esc_html__( 'Incomplete legacy module settings migration snapshot.', 'better-block-editor' ) );
			}
			$option = Settings::build_module_enabled_option_name( $new );
			$state  = $snapshot['states'][ $old ];
			if ( ! update_option( $option, $state ) && get_option( $option, null ) !== $state ) {
				/* translators: %s: module identifier */
				throw new \RuntimeException( esc_html( sprintf( __( 'Could not update module setting: %s', 'better-block-editor' ), $new ) ) );
			}
		}

		foreach ( self::MODULES as $old => $new ) {
			$option = Settings::build_module_enabled_option_name( $old );
			if ( ! delete_option( $option ) && null !== get_option( $option, null ) ) {
				/* translators: %s: module identifier */
				throw new \RuntimeException( esc_html( sprintf( __( 'Could not remove legacy module setting: %s', 'better-block-editor' ), $old ) ) );
			}
		}

		$snapshot = array( 'done' => true );
		if ( ! update_option( self::SNAPSHOT_OPTION, $snapshot, false ) && get_option( self::SNAPSHOT_OPTION, null ) !== $snapshot ) {
			throw new \RuntimeException( esc_html__( 'Could not complete legacy module settings migration.', 'better-block-editor' ) );
		}

		return null;
	}
}
