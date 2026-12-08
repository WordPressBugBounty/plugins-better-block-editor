<?php
/**
 * Move the responsive "stack on" of the Post Template grid to native responsive layout.
 *
 * @package BetterBlockEditor
 */

namespace BetterBlockEditor\Modules\DatabaseUpdates\Migrations\V2_0_0;

defined( 'ABSPATH' ) || exit;

final class ResponsivePostTemplate extends ResponsiveBlockMigration {

	const BLOCK_NAMES = array( 'core/post-template' );

	public function applies_to( array $block ): bool {
		return parent::applies_to( $block ) && self::is_grid( $block );
	}

	public static function is_grid( array $block ): bool {
		return 'grid' === ( $block['attrs']['layout']['type'] ?? null );
	}

	public function migrate( array $block ): array {
		// A breakpoint alone means "stack": PostTemplateResponsive renders one column below it.
		self::set_for_viewports( $block, 'style', array( 'layout', 'columnCount' ), 1 );

		$gap = self::settings( $block )['gap'] ?? null;
		if ( self::is_set( $gap ) ) {
			self::set_for_viewports( $block, 'style', array( 'spacing', 'blockGap' ), (string) $gap );
		}
		self::consume( $block, 'gap' );

		return $block;
	}
}
