<?php
/**
 * Move single-breakpoint visibility (wpbbeVisibility) to per-device visibility (wpbbeResponsiveVisibility).
 *
 * @package BetterBlockEditor
 */

namespace BetterBlockEditor\Modules\DatabaseUpdates\Migrations\V2_0_0;

use BetterBlockEditor\Modules\DatabaseUpdates\BlockMigration;

defined( 'ABSPATH' ) || exit;

final class ResponsiveVisibility extends BlockMigration {

	const ATTR_GROUP_NAME = 'wpbbeVisibility';

	const TARGET_ATTR = 'wpbbeResponsiveVisibility';

	public function applies_to( array $block ): bool {
		// A block saved by the new editor control already has its setting; the legacy one is left as found.
		return parent::applies_to( $block )
			&& ! isset( $block['attrs'][ self::TARGET_ATTR ] )
			&& null !== self::resolve( $block );
	}

	public function migrate( array $block ): array {
		list( $hidden, $device, $width ) = self::resolve( $block );

		$target = array();
		foreach ( $hidden as $viewport ) {
			if ( 'desktop' === $viewport ) {
				$target['visibility'] = 'hidden';
			} else {
				$target[ '@' . $viewport ]['visibility'] = 'hidden';
			}
		}

		if ( $target ) {
			$block['attrs'][ self::TARGET_ATTR ] = $target;
		}

		if ( null !== $width ) {
			if ( ! is_array( $block['attrs']['wpbbeCustomBreakpoint'] ?? null ) ) {
				$block['attrs']['wpbbeCustomBreakpoint'] = array();
			}
			$block['attrs']['wpbbeCustomBreakpoint'][ $device ] = $width;
		}

		unset( $block['attrs'][ self::ATTR_GROUP_NAME ] );

		return $block;
	}

	/**
	 * Devices to hide the block on, the viewport of the breakpoint and the width to keep in wpbbeCustomBreakpoint.
	 *
	 * @return array{0: string[], 1: string|null, 2: string|null}|null Null when the setting can't be moved.
	 */
	private static function resolve( array $block ): ?array {
		$data       = $block['attrs'][ self::ATTR_GROUP_NAME ];
		$breakpoint = $data['breakpoint'] ?? '';
		$visibility = $data['visibility'] ?? '';

		// Legacy blocks stored only a breakpoint, which meant "visible above it".
		if ( in_array( $visibility, array( '', null ), true ) ) {
			$visibility = 'visible';
		}

		if ( 'visible' !== $visibility && 'hidden' !== $visibility ) {
			return null;
		}

		// Visible without a breakpoint is the default: there is nothing to move.
		if ( in_array( $breakpoint, array( '', null ), true ) ) {
			return array( 'hidden' === $visibility ? array( 'desktop', 'tablet', 'mobile' ) : array(), null, null );
		}

		$resolved = ResponsiveBlockMigration::resolve_breakpoint( $breakpoint, $data['breakpointCustomValue'] ?? null );
		if ( null === $resolved || ResponsiveBlockMigration::conflicts_with_custom_width( $block, $resolved ) ) {
			return null;
		}

		list( $device, $width ) = $resolved;

		if ( 'hidden' === $visibility ) {
			$hidden = 'tablet' === $device ? array( 'desktop' ) : array( 'desktop', 'tablet' );
		} else {
			$hidden = 'tablet' === $device ? array( 'tablet', 'mobile' ) : array( 'mobile' );
		}

		return array( $hidden, $device, $width );
	}
}
