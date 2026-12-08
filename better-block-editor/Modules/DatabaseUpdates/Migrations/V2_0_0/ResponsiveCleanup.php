<?php
/**
 * Drop wpbbeResponsive once the feature migrations have moved all of its settings.
 *
 * Runs after them. Settings no migration could move are kept, so their data is never lost.
 *
 * @package BetterBlockEditor
 */

namespace BetterBlockEditor\Modules\DatabaseUpdates\Migrations\V2_0_0;

defined( 'ABSPATH' ) || exit;

final class ResponsiveCleanup extends ResponsiveBlockMigration {

	const BLOCK_NAMES = array(
		'core/paragraph',
		'core/heading',
		'core/post-title',
		'core/post-excerpt',
		'core/group',
		'core/buttons',
		'core/cover',
		'core/post-template',
	);

	public function applies_to( array $block ): bool {
		// Outside grid view the post template stack setting wasn't migrated: it only applies to grids.
		// Keys stored beside "settings" were never read by any renderer; leave such data as found.
		return parent::applies_to( $block )
			&& ( 'core/post-template' !== $block['blockName'] || ResponsivePostTemplate::is_grid( $block ) )
			&& ! array_diff_key( $block['attrs'][ self::ATTR_GROUP_NAME ], array_flip( array( 'breakpoint', 'breakpointCustomValue', 'settings' ) ) );
	}

	public function migrate( array $block ): array {
		// Unset toggles and empty values render nothing, so nothing is lost by dropping them.
		$settings = array_filter(
			self::settings( $block ),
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
}
