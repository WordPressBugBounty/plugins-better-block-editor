<?php
/**
 * Move responsive text alignment to native responsive typography.
 *
 * @package BetterBlockEditor
 */

namespace BetterBlockEditor\Modules\DatabaseUpdates\Migrations\V2_0_0;

defined( 'ABSPATH' ) || exit;

final class ResponsiveTextAlign extends ResponsiveBlockMigration {

	const BLOCK_NAMES   = array( 'core/paragraph', 'core/heading', 'core/post-title', 'core/post-excerpt' );
	const SETTINGS_KEYS = array( 'alignment' );

	public function migrate( array $block ): array {
		$alignment = self::settings( $block )['alignment'];

		if ( self::is_set( $alignment ) ) {
			self::set_for_viewports( $block, 'style', array( 'typography', 'textAlign' ), (string) $alignment );
		}
		self::consume( $block, 'alignment' );

		return $block;
	}
}
