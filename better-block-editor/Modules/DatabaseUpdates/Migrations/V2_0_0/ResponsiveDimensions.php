<?php
/**
 * Move responsive spacing and dimensions of Group and Cover blocks to native responsive styles.
 *
 * @package BetterBlockEditor
 */

namespace BetterBlockEditor\Modules\DatabaseUpdates\Migrations\V2_0_0;

defined( 'ABSPATH' ) || exit;

final class ResponsiveDimensions extends ResponsiveBlockMigration {

	const BLOCK_NAMES   = array( 'core/group', 'core/cover' );
	const SETTINGS_KEYS = array( 'spacing', 'dimensions' );

	public function migrate( array $block ): array {
		$settings   = self::settings( $block );
		$spacing    = is_array( $settings['spacing'] ?? null ) ? $settings['spacing'] : null;
		$dimensions = is_array( $settings['dimensions'] ?? null ) ? $settings['dimensions'] : null;

		if ( null !== $spacing ) {
			foreach ( array( 'margin', 'padding' ) as $box ) {
				if ( ! array_key_exists( $box, $spacing ) ) {
					continue;
				}
				if ( is_array( $spacing[ $box ] ) ) {
					foreach ( $spacing[ $box ] as $side => $value ) {
						if ( self::is_set( $value ) ) {
							self::set_for_viewports( $block, 'style', array( 'spacing', $box, $side ), $value );
						}
					}
				} elseif ( ! empty( $spacing[ $box ] ) ) {
					self::set_for_viewports( $block, 'style', array( 'spacing', $box ), $spacing[ $box ] );
				}
				unset( $spacing[ $box ] );
			}

			if ( array_key_exists( 'blockGap', $spacing ) ) {
				if ( self::is_set( $spacing['blockGap'] ) ) {
					self::set_for_viewports( $block, 'style', array( 'spacing', 'blockGap' ), $spacing['blockGap'] );
				}
				unset( $spacing['blockGap'] );
			}
		}

		if ( null !== $dimensions ) {
			$keys = 'core/cover' === $block['blockName'] ? array( 'minHeight', 'aspectRatio' ) : array( 'minHeight' );
			foreach ( $keys as $key ) {
				if ( ! array_key_exists( $key, $dimensions ) ) {
					continue;
				}
				if ( self::is_set( $dimensions[ $key ] ) ) {
					self::set_for_viewports( $block, 'style', array( 'dimensions', $key ), (string) $dimensions[ $key ] );
				}
				unset( $dimensions[ $key ] );
			}
		}

		$rests = array(
			'spacing'    => $spacing,
			'dimensions' => $dimensions,
		);
		foreach ( $rests as $group => $rest ) {
			if ( null === $rest ) {
				continue;
			}
			if ( $rest ) {
				$block['attrs'][ self::ATTR_GROUP_NAME ]['settings'][ $group ] = $rest;
			} else {
				self::consume( $block, $group );
			}
		}

		return $block;
	}
}
