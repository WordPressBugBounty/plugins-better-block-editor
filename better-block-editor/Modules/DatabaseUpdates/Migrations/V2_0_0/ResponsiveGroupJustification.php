<?php
/**
 * Move the responsive content justification of a "Group" (default or constrained layout) core/group.
 *
 * Constrained layouts get it as native responsive layout; default layouts have no native
 * equivalent, so their justification is dropped.
 *
 * @package BetterBlockEditor
 */

namespace BetterBlockEditor\Modules\DatabaseUpdates\Migrations\V2_0_0;

defined( 'ABSPATH' ) || exit;

final class ResponsiveGroupJustification extends ResponsiveBlockMigration {

	const BLOCK_NAMES   = array( 'core/group' );
	const SETTINGS_KEYS = array( 'justification' );

	public function applies_to( array $block ): bool {
		return parent::applies_to( $block )
			&& in_array( $block['attrs']['layout']['type'] ?? null, array( 'default', 'constrained' ), true );
	}

	public function migrate( array $block ): array {
		if ( 'constrained' === $block['attrs']['layout']['type'] ) {
			$justification = self::settings( $block )['justification'];
			// GroupResponsive set both margins to auto for anything but left/right.
			if ( 'left' !== $justification && 'right' !== $justification ) {
				$justification = 'center';
			}

			self::set_for_viewports( $block, 'style', array( 'layout', 'justifyContent' ), $justification );
		}

		self::consume( $block, 'justification' );

		return $block;
	}
}
