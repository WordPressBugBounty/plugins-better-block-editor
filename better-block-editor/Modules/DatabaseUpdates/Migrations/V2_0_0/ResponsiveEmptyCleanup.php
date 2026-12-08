<?php
/**
 * Drop wpbbeResponsive groups with no remaining settings after the feature migrations.
 *
 * Also drop groups with an empty or unresolved custom breakpoint, or empty settings unless an unmigrated breakpoint can affect stacking.
 * Groups without settings can contain obsolete top-level feature values.
 *
 * @package BetterBlockEditor
 */

namespace BetterBlockEditor\Modules\DatabaseUpdates\Migrations\V2_0_0;

use BetterBlockEditor\Modules\DatabaseUpdates\BlockMigration;

defined( 'ABSPATH' ) || exit;

/**
 * Remove leftover responsive groups that no longer carry settings.
 */
final class ResponsiveEmptyCleanup extends BlockMigration {

	const ATTR_GROUP_NAME = 'wpbbeResponsive';

	/**
	 * Check whether the legacy group can be removed.
	 *
	 * @param array $block Parsed block.
	 * @return bool Whether to remove the group.
	 */
	public function applies_to( array $block ): bool {
		if ( ! parent::applies_to( $block ) ) {
			return false;
		}

		$group        = $block['attrs'][ self::ATTR_GROUP_NAME ];
		$has_settings = array_key_exists( 'settings', $group );
		$settings     = $group['settings'] ?? array();
		$breakpoint   = $group['breakpoint'] ?? null;
		$custom_width = $group['breakpointCustomValue'] ?? null;
		unset( $group['breakpoint'], $group['breakpointCustomValue'], $group['settings'] );

		$settings_empty = is_array( $settings )
			&& ! array_filter(
				$settings,
				static function ( $value ) {
					return ! in_array( $value, array( null, '', array(), false ), true );
				}
			);

		if ( '' === $breakpoint || ( 'custom' === $breakpoint && null === ResponsiveBlockMigration::resolve_breakpoint( $breakpoint, $custom_width ) ) ) {
			return true;
		}

		if ( $has_settings && $group && ! $settings_empty ) {
			return false;
		}

		if ( 'core/columns' === $block['blockName'] ) {
			// A breakpoint alone controls stacking until the replacement setting exists.
			if ( $settings_empty ) {
				return isset( $block['attrs'][ ColumnsStackOnBreakpoint::TARGET_ATTR ] );
			}
			return ! $has_settings
				&& isset( $block['attrs'][ ColumnsStackOnBreakpoint::TARGET_ATTR ] );
		}

		if ( 'core/post-template' === $block['blockName']
			&& ! empty( $block['attrs']['wpbbeCustomBreakpoint'] )
			&& ResponsivePostTemplate::is_grid( $block )
		) {
			// The Post Template feature leaves a stacking breakpoint in place if its custom width conflicts.
			$resolved = ResponsiveBlockMigration::resolve_breakpoint( $breakpoint, $custom_width );
			if ( null !== $resolved && ResponsiveBlockMigration::conflicts_with_custom_width( $block, $resolved ) ) {
				return false;
			}
		}

		return $settings_empty;
	}

	/**
	 * Remove the legacy responsive group.
	 *
	 * @param array $block Parsed block.
	 * @return array Migrated block.
	 */
	public function migrate( array $block ): array {
		unset( $block['attrs'][ self::ATTR_GROUP_NAME ] );

		return $block;
	}
}
