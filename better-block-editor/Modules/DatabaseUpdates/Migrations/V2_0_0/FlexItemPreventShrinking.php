<?php
/**
 * Move the global flex item shrinking flag to native Fixed sizing and responsive Fit settings.
 *
 * @package BetterBlockEditor
 */

namespace BetterBlockEditor\Modules\DatabaseUpdates\Migrations\V2_0_0;

use BetterBlockEditor\Core\BlockUtils;
use BetterBlockEditor\Modules\DatabaseUpdates\BlockMigration;
use BetterBlockEditor\Modules\FlexItemPreventShrinking\Module as PreventShrinkingModule;

defined( 'ABSPATH' ) || exit;

/**
 * Migrate the legacy boolean without changing existing responsive settings.
 */
final class FlexItemPreventShrinking extends BlockMigration {

	const ATTR_NAME = PreventShrinkingModule::ATTRIBUTES;

	/**
	 * Match blocks with the legacy boolean, not the responsive object.
	 *
	 * @param array $block Parsed block.
	 * @return bool Whether the block has a legacy setting.
	 */
	public function applies_to( array $block ): bool {
		return parent::applies_to( $block ) && is_bool( $block['attrs'][ self::ATTR_NAME ] );
	}

	/**
	 * Convert the flag for Desktop and any viewport sizing overrides.
	 *
	 * @param array $block Parsed block with a legacy setting.
	 * @return array Migrated block.
	 */
	public function migrate( array $block ): array {
		$enabled = $block['attrs'][ self::ATTR_NAME ];
		unset( $block['attrs'][ self::ATTR_NAME ] );

		if ( ! $enabled ) {
			return $block;
		}

		$style        = $block['attrs']['style'] ?? array();
		$base_mode    = $style['layout']['selfStretch'] ?? 'fit';
		$fit_settings = array();

		if ( 'fit' === $base_mode ) {
			$fit_settings['enabled'] = true;
		} elseif ( 'fixed' === $base_mode ) {
			$block['attrs']['style']['layout']['selfStretch'] = 'fixedNoShrink';
		}

		foreach ( BlockUtils::VIEWPORT_STATES as $viewport ) {
			$mode = $style[ $viewport ]['layout']['selfStretch'] ?? null;

			// Inherited sizing follows the migrated Desktop mode without a new override.
			if ( 'fixed' === $mode ) {
				$block['attrs']['style'][ $viewport ]['layout']['selfStretch'] = 'fixedNoShrink';
			} elseif ( 'fit' === $mode && 'fit' !== $base_mode ) {
				$fit_settings[ $viewport ] = array( 'enabled' => true );
			}
		}

		if ( $fit_settings ) {
			$block['attrs'][ self::ATTR_NAME ] = $fit_settings;
		}

		return $block;
	}
}
