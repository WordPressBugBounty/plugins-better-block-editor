<?php
/**
 * Base for moving one feature of the wpbbeResponsive settings to native responsive styles.
 *
 * @package BetterBlockEditor
 */

namespace BetterBlockEditor\Modules\DatabaseUpdates\Migrations\V2_0_0;

use BetterBlockEditor\Core\Settings;
use BetterBlockEditor\Modules\DatabaseUpdates\BlockMigration;

defined( 'ABSPATH' ) || exit;

abstract class ResponsiveBlockMigration extends BlockMigration {

	const ATTR_GROUP_NAME = 'wpbbeResponsive';

	/**
	 * Settings keys the migration handles; empty matches any settings.
	 *
	 * @var string[]
	 */
	const SETTINGS_KEYS = array();

	/**
	 * WordPress core viewport widths, used when BBE settings lack one.
	 */
	const DEFAULT_VIEWPORT = array(
		'mobile' => '480px',
		'tablet' => '782px',
	);

	const ORIENTATIONS = array(
		'column'         => 'vertical',
		'column-reverse' => 'vertical',
		'row'            => 'horizontal',
		'row-reverse'    => 'horizontal',
	);

	public function applies_to( array $block ): bool {
		if ( ! parent::applies_to( $block ) ) {
			return false;
		}

		$responsive = $block['attrs'][ self::ATTR_GROUP_NAME ];
		$breakpoint = self::breakpoint_of( $block );
		$settings   = $responsive['settings'] ?? array();
		// Legacy renderers applied a breakpoint without a "settings" wrapper too (e.g. Post Template stack).
		if ( ! is_array( $settings ) || null === $breakpoint || self::conflicts_with_custom_width( $block, $breakpoint ) ) {
			return false;
		}

		return ! static::SETTINGS_KEYS
			|| array_intersect_key( $settings, array_flip( static::SETTINGS_KEYS ) );
	}

	/**
	 * Whether the block already has its own, different width for the viewport the breakpoint maps to.
	 *
	 * @param array $resolved As returned by resolve_breakpoint().
	 */
	public static function conflicts_with_custom_width( array $block, array $resolved ): bool {
		list( $device, $width ) = $resolved;
		$existing               = $block['attrs']['wpbbeCustomBreakpoint'][ $device ] ?? null;

		return null !== $width && ! empty( $existing ) && $existing !== $width;
	}

	/**
	 * Native viewport a BBE breakpoint maps to, and the width to keep in wpbbeCustomBreakpoint.
	 *
	 * @param mixed $breakpoint   'mobile', 'tablet', 'custom' or the key of a user-defined breakpoint.
	 * @param mixed $custom_value Width of a 'custom' breakpoint.
	 *
	 * @return array{0: string, 1: string|null}|null Null when the breakpoint can't be resolved.
	 */
	public static function resolve_breakpoint( $breakpoint, $custom_value = null ): ?array {
		if ( ! is_string( $breakpoint ) || '' === $breakpoint ) {
			return null;
		}

		if ( 'mobile' === $breakpoint || 'tablet' === $breakpoint ) {
			return array( $breakpoint, null );
		}

		if ( 'custom' === $breakpoint ) {
			$width = $custom_value;
		} else {
			$user_breakpoint = Settings::get_user_defined_breakpoints()[ $breakpoint ] ?? null;
			$width           = isset( $user_breakpoint['value'], $user_breakpoint['unit'] )
				? $user_breakpoint['value'] . $user_breakpoint['unit']
				: null;
		}

		if ( ! is_string( $width ) || '' === trim( $width ) ) {
			return null;
		}

		$width = trim( $width );

		return array( self::closest_viewport( $width ), $width );
	}

	/**
	 * Closest native viewport at or below $width, else the closest one above it.
	 */
	private static function closest_viewport( string $width ): string {
		$px       = self::to_px( $width );
		$below    = array();
		$distance = array();

		foreach ( array_merge( self::DEFAULT_VIEWPORT, Settings::get_viewport_settings() ) as $device => $device_width ) {
			$device_px           = self::to_px( (string) $device_width );
			$distance[ $device ] = abs( $px - $device_px );
			if ( $device_px <= $px ) {
				$below[ $device ] = $px - $device_px;
			}
		}

		$candidates = $below ? $below : $distance;
		asort( $candidates );

		return (string) array_key_first( $candidates );
	}

	private static function to_px( string $size ): float {
		if ( preg_match( '/^(-?[\d.]+)\s*r?em$/i', trim( $size ), $matches ) ) {
			return (float) $matches[1] * 16;
		}

		return (float) trim( $size );
	}

	private static function breakpoint_of( array $block ): ?array {
		$responsive = $block['attrs'][ self::ATTR_GROUP_NAME ];

		return self::resolve_breakpoint( $responsive['breakpoint'] ?? null, $responsive['breakpointCustomValue'] ?? null );
	}

	protected static function settings( array $block ): array {
		return $block['attrs'][ self::ATTR_GROUP_NAME ]['settings'] ?? array();
	}

	protected static function is_set( $value ): bool {
		return null !== $value && '' !== $value;
	}

	/**
	 * Remove settings that were migrated (or carried nothing to migrate).
	 */
	protected static function consume( array &$block, string ...$keys ): void {
		foreach ( $keys as $key ) {
			unset( $block['attrs'][ self::ATTR_GROUP_NAME ]['settings'][ $key ] );
		}
	}

	/**
	 * Set attrs[$attr]['@<viewport>'][...$path] for every viewport the breakpoint covers.
	 *
	 * Legacy settings applied below the breakpoint, so tablet settings also go to mobile.
	 */
	protected static function set_for_viewports( array &$block, string $attr, array $path, $value ): void {
		list( $device, $width ) = self::breakpoint_of( $block );

		foreach ( 'tablet' === $device ? array( 'tablet', 'mobile' ) : array( 'mobile' ) as $viewport ) {
			$node = &$block['attrs'];
			foreach ( array_merge( array( $attr, '@' . $viewport ), $path ) as $key ) {
				if ( ! is_array( $node ) ) {
					$node = array();
				}
				$node = &$node[ $key ];
			}
			$node = $value;
			unset( $node );
		}

		if ( null !== $width ) {
			if ( ! is_array( $block['attrs']['wpbbeCustomBreakpoint'] ?? null ) ) {
				$block['attrs']['wpbbeCustomBreakpoint'] = array();
			}
			$block['attrs']['wpbbeCustomBreakpoint'][ $device ] = $width;
		}
	}

	/**
	 * Reverse orientations have no native equivalent; BBE keeps them in wpbbeLayout.
	 */
	protected static function set_orientation( array &$block, string $orientation ): void {
		self::set_for_viewports( $block, 'style', array( 'layout', 'orientation' ), self::ORIENTATIONS[ $orientation ] ?? $orientation );

		if ( 'row-reverse' === $orientation || 'column-reverse' === $orientation ) {
			self::set_for_viewports( $block, 'wpbbeLayout', array( 'orientation' ), $orientation );
		}
	}
}
