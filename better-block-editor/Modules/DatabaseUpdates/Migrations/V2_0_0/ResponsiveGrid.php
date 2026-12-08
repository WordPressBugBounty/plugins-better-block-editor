<?php
/**
 * Move responsive grid columns of the Grid (core/group) block to native responsive layout.
 *
 * @package BetterBlockEditor
 */

namespace BetterBlockEditor\Modules\DatabaseUpdates\Migrations\V2_0_0;

defined( 'ABSPATH' ) || exit;

final class ResponsiveGrid extends ResponsiveBlockMigration {

	const BLOCK_NAMES   = array( 'core/group' );
	const SETTINGS_KEYS = array( 'maxColumns', 'minColumnWidth', 'stack' );

	public function applies_to( array $block ): bool {
		return parent::applies_to( $block ) && 'grid' === ( $block['attrs']['layout']['type'] ?? null );
	}

	public function migrate( array $block ): array {
		$settings = self::settings( $block );

		if ( array_key_exists( 'maxColumns', $settings ) ) {
			$max_columns = $settings['maxColumns'];
			if ( ! self::is_set( $max_columns ) ) {
				$max_columns = null;
			} elseif ( is_numeric( $max_columns ) ) {
				$max_columns = (int) $max_columns;
			}
			self::set_for_viewports( $block, 'style', array( 'layout', 'columnCount' ), $max_columns );
		}

		if ( self::is_set( $settings['minColumnWidth'] ?? null ) ) {
			self::set_for_viewports( $block, 'style', array( 'layout', 'minimumColumnWidth' ), (string) $settings['minColumnWidth'] );
		}

		// Same condition as GridResponsive: "stack" only applies when no column setting is given.
		if ( ! empty( $settings['stack'] ) && null === ( $settings['maxColumns'] ?? null ) && null === ( $settings['minColumnWidth'] ?? null ) ) {
			self::set_for_viewports( $block, 'style', array( 'layout', 'columnCount' ), 1 );
		}

		self::consume( $block, ...self::SETTINGS_KEYS );

		return $block;
	}
}
