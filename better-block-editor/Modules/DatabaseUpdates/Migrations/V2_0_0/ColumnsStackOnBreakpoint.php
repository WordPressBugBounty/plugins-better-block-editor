<?php
/**
 * Move the Columns "stack on" breakpoint from wpbbeResponsive (ColumnsResponsive)
 * to wpbbeStackOnBreakpoint (ColumnsStackOnBreakpoint).
 *
 * @package BetterBlockEditor
 */

namespace BetterBlockEditor\Modules\DatabaseUpdates\Migrations\V2_0_0;

use BetterBlockEditor\Modules\DatabaseUpdates\BlockMigration;

defined( 'ABSPATH' ) || exit;

final class ColumnsStackOnBreakpoint extends BlockMigration {

	const BLOCK_NAMES     = array( 'core/columns' );
	const ATTR_GROUP_NAME = 'wpbbeResponsive';

	const TARGET_ATTR = 'wpbbeStackOnBreakpoint';

	public function applies_to( array $block ): bool {
		// A block saved by the new editor control already has its setting; the legacy one is left as found.
		return parent::applies_to( $block )
			&& ! isset( $block['attrs'][ self::TARGET_ATTR ] )
			&& null !== self::resolve( $block );
	}

	public function migrate( array $block ): array {
		list( $device, $width ) = self::resolve( $block );

		$responsive = $block['attrs'][ self::ATTR_GROUP_NAME ];
		$settings   = is_array( $responsive['settings'] ?? null ) ? $responsive['settings'] : array();

		$block['attrs'][ self::TARGET_ATTR ] = array(
			'breakpoint'   => $device,
			'reverseOrder' => ! empty( $settings['reverseOrder'] ),
		);

		if ( null !== $width ) {
			if ( ! is_array( $block['attrs']['wpbbeCustomBreakpoint'] ?? null ) ) {
				$block['attrs']['wpbbeCustomBreakpoint'] = array();
			}
			$block['attrs']['wpbbeCustomBreakpoint'][ $device ] = $width;
		}

		unset( $settings['reverseOrder'] );
		$settings = array_filter(
			$settings,
			static function ( $value ) {
				return ! in_array( $value, array( null, '', array(), false ), true );
			}
		);

		if ( $settings ) {
			$block['attrs'][ self::ATTR_GROUP_NAME ]['settings'] = $settings;
		} else {
			unset( $block['attrs'][ self::ATTR_GROUP_NAME ] );
		}

		return $block;
	}

	/**
	 * Stack breakpoint ('' = never) and the width to keep in wpbbeCustomBreakpoint; null when it can't be moved.
	 *
	 * @return array{0: string, 1: string|null}|null
	 */
	private static function resolve( array $block ): ?array {
		$responsive = $block['attrs'][ self::ATTR_GROUP_NAME ];
		$breakpoint = $responsive['breakpoint'] ?? '';
		$custom     = $responsive['breakpointCustomValue'] ?? '';

		// ColumnsResponsive never stacked these: its switch width fell back to 0px.
		if ( in_array( $breakpoint, array( '', null ), true ) || ( 'custom' === $breakpoint && ( ! is_string( $custom ) || '' === trim( $custom ) ) ) ) {
			return array( '', null );
		}

		$resolved = ResponsiveBlockMigration::resolve_breakpoint( $breakpoint, $custom );
		if ( null === $resolved || ResponsiveBlockMigration::conflicts_with_custom_width( $block, $resolved ) ) {
			return null;
		}

		return $resolved;
	}
}
