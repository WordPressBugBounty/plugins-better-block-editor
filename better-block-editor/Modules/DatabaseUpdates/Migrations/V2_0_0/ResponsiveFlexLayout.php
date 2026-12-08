<?php
/**
 * Move responsive Row / Stack (flex core/group) settings to native responsive layout.
 *
 * @package BetterBlockEditor
 */

namespace BetterBlockEditor\Modules\DatabaseUpdates\Migrations\V2_0_0;

defined( 'ABSPATH' ) || exit;

final class ResponsiveFlexLayout extends ResponsiveBlockMigration {

	const BLOCK_NAMES   = array( 'core/group' );
	const SETTINGS_KEYS = array( 'orientation', 'justification', 'verticalAlignment' );

	public function applies_to( array $block ): bool {
		return parent::applies_to( $block ) && 'flex' === ( $block['attrs']['layout']['type'] ?? null );
	}

	public function migrate( array $block ): array {
		$settings = self::settings( $block );

		if ( self::is_set( $settings['orientation'] ?? null ) ) {
			self::set_orientation( $block, (string) $settings['orientation'] );
		}
		if ( self::is_set( $settings['justification'] ?? null ) ) {
			self::set_for_viewports( $block, 'style', array( 'layout', 'justifyContent' ), (string) $settings['justification'] );
		}
		if ( self::is_set( $settings['verticalAlignment'] ?? null ) ) {
			self::set_for_viewports( $block, 'style', array( 'layout', 'verticalAlignment' ), (string) $settings['verticalAlignment'] );
		}

		self::consume( $block, ...self::SETTINGS_KEYS );

		return $block;
	}
}
