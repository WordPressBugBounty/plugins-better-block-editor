<?php
/**
 * Move the Navigation overlay breakpoint from wpbbeOverlayMenu (NavigationResponsive)
 * to wpbbeOverlayMenuOnBreakpoint (NavigationOverlayMenuOnBreakpoint).
 *
 * @package BetterBlockEditor
 */

namespace BetterBlockEditor\Modules\DatabaseUpdates\Migrations\V2_0_0;

use BetterBlockEditor\Modules\DatabaseUpdates\BlockMigration;

defined( 'ABSPATH' ) || exit;

final class NavigationOverlayMenuOnBreakpoint extends BlockMigration {

	const BLOCK_NAMES     = array( 'core/navigation' );
	const ATTR_GROUP_NAME = 'wpbbeOverlayMenu';

	const TARGET_ATTR = 'wpbbeOverlayMenuOnBreakpoint';

	public function applies_to( array $block ): bool {
		return parent::applies_to( $block ) && null !== self::resolve( $block );
	}

	public function migrate( array $block ): array {
		// Settings already in the new format (saved by the new editor control or set by hand) win over the legacy one.
		if ( ! isset( $block['attrs'][ self::TARGET_ATTR ] ) ) {
			list( $device, $width ) = self::resolve( $block );

			$block['attrs'][ self::TARGET_ATTR ] = array( 'breakpoint' => $device );

			if ( null !== $width && empty( $block['attrs']['wpbbeCustomBreakpoint'][ $device ] ) ) {
				if ( ! is_array( $block['attrs']['wpbbeCustomBreakpoint'] ?? null ) ) {
					$block['attrs']['wpbbeCustomBreakpoint'] = array();
				}
				$block['attrs']['wpbbeCustomBreakpoint'][ $device ] = $width;
			}
		}

		unset( $block['attrs'][ self::ATTR_GROUP_NAME ] );

		return $block;
	}

	/**
	 * Overlay breakpoint and the width for wpbbeCustomBreakpoint; null when there is nothing to move
	 * (see NavigationOverlayMenuCleanup).
	 *
	 * @return array{0: string, 1: string|null}|null
	 */
	private static function resolve( array $block ): ?array {
		$data = $block['attrs'][ self::ATTR_GROUP_NAME ];

		if ( ! isset( $data['breakpoint'] ) ) {
			return null;
		}

		// Unparsable breakpoint: fall back to the new module's default.
		return ResponsiveBlockMigration::resolve_breakpoint( $data['breakpoint'], $data['breakpointCustomValue'] ?? null )
			?? array( 'mobile', null );
	}
}
