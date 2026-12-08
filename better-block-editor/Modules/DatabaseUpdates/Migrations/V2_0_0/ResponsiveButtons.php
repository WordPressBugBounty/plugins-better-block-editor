<?php
/**
 * Move responsive Buttons layout settings to native responsive layout.
 *
 * @package BetterBlockEditor
 */

namespace BetterBlockEditor\Modules\DatabaseUpdates\Migrations\V2_0_0;

defined( 'ABSPATH' ) || exit;

final class ResponsiveButtons extends ResponsiveBlockMigration {

	const BLOCK_NAMES   = array( 'core/buttons' );
	const SETTINGS_KEYS = array( 'orientation', 'justification' );

	public function migrate( array $block ): array {
		$settings = self::settings( $block );

		if ( self::is_set( $settings['orientation'] ?? null ) ) {
			self::set_orientation( $block, (string) $settings['orientation'] );
		}
		if ( self::is_set( $settings['justification'] ?? null ) ) {
			self::set_for_viewports( $block, 'style', array( 'layout', 'justifyContent' ), (string) $settings['justification'] );
		}

		self::consume( $block, ...self::SETTINGS_KEYS );

		return $block;
	}
}
