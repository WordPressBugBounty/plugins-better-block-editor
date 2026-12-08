<?php
/**
 * Drop wpbbeOverlayMenu that holds no breakpoint: NavigationOverlayMenuOnBreakpoint has nothing to move from it.
 *
 * Runs after it. Without a breakpoint both modules collapse the menu at Mobile, so nothing is lost.
 *
 * @package BetterBlockEditor
 */

namespace BetterBlockEditor\Modules\DatabaseUpdates\Migrations\V2_0_0;

use BetterBlockEditor\Modules\DatabaseUpdates\BlockMigration;

defined( 'ABSPATH' ) || exit;

final class NavigationOverlayMenuCleanup extends BlockMigration {

	const BLOCK_NAMES     = array( 'core/navigation' );
	const ATTR_GROUP_NAME = 'wpbbeOverlayMenu';

	public function applies_to( array $block ): bool {
		return parent::applies_to( $block ) && ! isset( $block['attrs'][ self::ATTR_GROUP_NAME ]['breakpoint'] );
	}

	public function migrate( array $block ): array {
		unset( $block['attrs'][ self::ATTR_GROUP_NAME ] );

		return $block;
	}
}
