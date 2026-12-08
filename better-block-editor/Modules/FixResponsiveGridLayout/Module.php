<?php
/**
 * Responsive Group and Post Template grid compatibility fix.
 *
 * @package BetterBlockEditor
 */

namespace BetterBlockEditor\Modules\FixResponsiveGridLayout;

use BetterBlockEditor\Base\ManagableModuleInterface;
use BetterBlockEditor\Base\ModuleBase;
use BetterBlockEditor\Core\BlockUtils;
use BetterBlockEditor\Modules\CustomBreakpoint\Module as CustomBreakpoint;

defined( 'ABSPATH' ) || exit;

/** Correct responsive columns without modifying saved blocks or upstream copies. */
final class Module extends ModuleBase implements ManagableModuleInterface {

	const MODULE_IDENTIFIER = 'fix-responsive-grid-layout';
	const ASSETS_BUILD_PATH = 'editor/blocks/__all__/fix-grid-responsive-layout/';
	const SETTINGS_ORDER    = 101;
	const BLOCK_NAMES       = array( 'core/post-template', 'core/group' );

	/** Matches the wp_get_layout_style() fallback in WordPress's wp-includes/block-supports/layout.php#L1188. */
	const DEFAULT_BLOCK_GAP = '0.5em';

	/** {@inheritDoc} */
	public static function get_title() {
		return __( 'Fix Responsive Grid Layout', 'better-block-editor' );
	}

	/** {@inheritDoc} */
	public static function get_label() {
		return __( 'Fix responsive column counts in Group and Post Template grids.', 'better-block-editor' );
	}

	/** {@inheritDoc} */
	public static function get_description() {
		return __( 'Use the correct column gap in Group and Post Template grids, and prevent legacy Post Template mobile stacking from overriding responsive settings in the editor and on the frontend.', 'better-block-editor' );
	}

	/** {@inheritDoc} */
	public static function is_active() {
		return method_exists( '\WP_Theme_JSON', 'get_viewport_media_queries' );
	}

	/** {@inheritDoc} */
	public function setup_hooks() {
		add_filter( 'render_block', array( $this, 'render' ), 30, 2 );
	}

	/**
	 * Correct responsive columns after core and custom breakpoint styles.
	 *
	 * @param string $content Rendered block.
	 * @param array  $block Parsed block.
	 * @return string
	 */
	public function render( $content, $block ) {
		$block_name = $block['blockName'] ?? '';
		if ( ! in_array( $block_name, self::BLOCK_NAMES, true ) || current_theme_supports( 'disable-layout-styles' ) ) {
			return $content;
		}
		$attributes = $block['attrs'] ?? array();
		// Restore viewport styles hidden from core by CustomBreakpoint so the correction includes custom breakpoints.
		$attributes['style'] = array_replace(
			$attributes['style'] ?? array(),
			$attributes[ CustomBreakpoint::BACKUP_STYLE_KEY ] ?? array()
		);
		if ( ( $attributes['layout']['type'] ?? '' ) !== 'grid' ) {
			return $content;
		}

		$block_type   = \WP_Block_Type_Registry::get_instance()->get_registered( $block_name );
		$styles       = wp_get_global_styles();
		$block_styles = $styles['blocks'][ $block_name ] ?? array();
		$registered   = \WP_Block_Styles_Registry::get_instance()->get_registered_styles_for_block( $block_name );
		$variation    = wp_get_block_style_variation_name_from_registered_style( $attributes['className'] ?? '', $registered );
		$fallback_gap = $block_styles['variations'][ $variation ]['spacing']['blockGap']
			?? $block_styles['spacing']['blockGap']
			?? $styles['spacing']['blockGap']
			?? $block_type->supports['spacing']['blockGap']['__experimentalDefault']
			?? self::DEFAULT_BLOCK_GAP;
		// Use the saved block gap only when core serializes it; otherwise calculate columns with the fallback gap.
		$use_block_gap = null !== wp_get_global_settings( array( 'spacing', 'blockGap' ) )
			&& ! wp_should_skip_block_supports_serialization( $block_type, 'spacing', 'blockGap' );
		$breakpoints   = BlockUtils::get_block_breakpoints( $attributes );
		$queries       = \WP_Theme_JSON::get_viewport_media_queries( $breakpoints );
		// Core's frontend desktop rule can reference an undefined None preset variable, so the desktop correction
		// is emitted as a non-overlapping media query (width > tablet) on the frontend.
		$desktop_query = \WP_Theme_JSON::get_viewport_media_queries( $breakpoints, array( 'include_desktop' => true ) )['@desktop'] ?? null;
		$rules         = self::get_grid_rules( $attributes, $queries, $fallback_gap, $use_block_gap, $desktop_query );
		if ( ! $rules ) {
			return $content;
		}
		$class_name = BlockUtils::get_unique_class_id( $content, $block );
		foreach ( $rules as $rule ) {
			// Without a desktop media query, the base correction cannot be expressed as frontend CSS.
			if ( null === $rule['query'] ) {
				continue;
			}
			// Outrank both core's legacy mobile selector and the doubled custom-breakpoint selector.
			BlockUtils::add_style_for_media_query(
				$rule['query'],
				str_repeat( '.' . $class_name, 4 ),
				array( 'grid-template-columns' => $rule['columns'] )
			);
		}
		return BlockUtils::append_classes( $content, $class_name );
	}

	/**
	 * Resolve a horizontal gap, keeping zero valid and split gaps out of column arithmetic.
	 *
	 * @param mixed  $gap Gap value or axial object.
	 * @param string $fallback Horizontal fallback.
	 * @return string
	 */
	private static function column_gap( $gap, $fallback ) {
		$value = is_array( $gap ) ? ( $gap['left'] ?? $fallback ) : ( $gap ?? $fallback );
		$value = trim( (string) $value );
		$depth = 0;
		// Extract the horizontal gap for grid column calculations: "20px 10px" becomes "10px".
		// Track parentheses so spaces within values such as "calc(1rem + 2px)" do not split the value.
		for ( $index = 0, $length = strlen( $value ); $index < $length; $index++ ) {
			if ( '(' === $value[ $index ] ) {
				++$depth;
			} elseif ( ')' === $value[ $index ] ) {
				--$depth;
			} elseif ( 0 === $depth && ctype_space( $value[ $index ] ) ) {
				$value = trim( substr( $value, $index ) );
				break;
			}
		}
		// Convert WordPress spacing preset tokens to CSS variables for use in column calculations.
		$value = preg_replace( '/^var:preset\|spacing\|(.+)$/', 'var(--wp--preset--spacing--$1)', $value );
		// The synthetic None preset may not have a theme-defined CSS variable.
		if ( in_array( $value, array( '0', 'normal', 'var(--wp--preset--spacing--0)' ), true ) ) {
			return '0px';
		}
		return $value;
	}

	/**
	 * Generate column corrections only for responsive grid settings.
	 *
	 * @param array $attributes Restored attributes.
	 * @param array $queries Non-overlapping viewport queries.
	 * @param mixed $fallback_gap Global gap or block default.
	 * @param bool  $use_block_gap Whether block gap serialization is enabled.
	 * @param mixed $desktop_query Desktop media query for the base correction, or null to emit it without a query (editor).
	 * @return array
	 */
	public static function get_grid_rules( array $attributes, array $queries, $fallback_gap, bool $use_block_gap = true, $desktop_query = null ): array {
		$base_layout = $attributes['layout'] ?? array();
		if ( ( $base_layout['type'] ?? '' ) !== 'grid' ) {
			return array();
		}
		// Theme/global-style filters may supply only a top gap. Prefer left in column_gap(),
		// then use top if available, mirroring core's fallback to an available axis before the default.
		$default_gap = self::column_gap(
			$fallback_gap,
			is_array( $fallback_gap )
			? ( $fallback_gap['top'] ?? self::DEFAULT_BLOCK_GAP )
			: self::DEFAULT_BLOCK_GAP
		);

			// Resolve the desktop horizontal gap inherited by viewports without their own gap override.
		$base_gap = $use_block_gap
			? self::column_gap( $attributes['style']['spacing']['blockGap'] ?? null, $default_gap )
			: $default_gap;

		$rules = array();
		// Core may retain a global desktop gap when a block override uses the synthetic spacing None preset.
		// Emit a desktop rule for that case so desktop and inherited responsive states both use zero.
		$has_desktop_gap_override = array_key_exists( 'blockGap', $attributes['style']['spacing'] ?? array() );
		$has_desktop_correction   = (
			$use_block_gap
			&& $has_desktop_gap_override
			&& '0px' === $base_gap
			&& is_numeric( $base_layout['columnCount'] ?? null )
			&& is_finite( (float) $base_layout['columnCount'] )
			&& ( $base_layout['columnCount'] ?? 0 ) > 0
			&& ! empty( $base_layout['minimumColumnWidth'] )
		);
		if ( $has_desktop_correction ) {
			$placement = empty( $base_layout['autoFit'] ) ? 'auto-fill' : 'auto-fit';
			$count     = $base_layout['columnCount'];
			$width     = $base_layout['minimumColumnWidth'];
			$rules[]   = array(
				'query'   => $desktop_query,
				'columns' => "repeat($placement, minmax(max(min($width, 100%), (100% - (0px * " . ( $count - 1 ) . ")) / $count), 1fr))",
			);
		}
		foreach ( $queries as $state => $query ) {
			// Each viewport inherits directly from desktop, not from another viewport.
			// array_replace() preserves explicit null overrides that reset inherited column settings.
			$viewport_style  = $attributes['style'][ $state ] ?? array();
			$overrides       = $viewport_style['layout'] ?? array();
			$viewport_layout = array_replace( $base_layout, $overrides );
			$count           = $viewport_layout['columnCount'] ?? null;
			$minimun_width   = $viewport_layout['minimumColumnWidth'] ?? null;

			if ( null !== $count && '' !== $count && false !== $count && ( ! is_numeric( $count ) || ! is_finite( (float) $count ) ) ) {
				continue;
			}

			$has_column_override = (bool) array_intersect( array_keys( $overrides ), array( 'columnCount', 'minimumColumnWidth', 'autoFit' ) );
			$has_gap_override    = array_key_exists( 'blockGap', $viewport_style['spacing'] ?? array() );
			// Leave unrelated responsive styles to core. A gap-only change needs recalculation
			// when both count and minimum width are set, because their formula depends on the gap.
			// A frontend desktop media rule does not cover other viewports, even when they inherit desktop.
			if (
				! $has_column_override
				&& ! ( $has_gap_override && $count > 0 && $minimun_width )
				&& ! ( $desktop_query && $has_desktop_correction )
			) {
				continue;
			}
			// Inherit the desktop gap when no viewport gap is set. Within an explicit axial gap,
			// a missing horizontal value uses the global/block default, matching core's gap output.
			$gap = $use_block_gap && isset( $viewport_style['spacing']['blockGap'] )
				? self::column_gap( $viewport_style['spacing']['blockGap'], $default_gap )
				: $base_gap;

			// auto-fit collapses unused tracks; auto-fill keeps their space.
			$placement = empty( $viewport_layout['autoFit'] ) ? 'auto-fill' : 'auto-fit';
			if ( $count > 0 && $minimun_width ) {
				// Subtract the gaps before dividing the available width by the maximum column count.
				// Respect the minimum width too, allowing fewer columns when the container is narrow.
				$columns = "repeat($placement, minmax(max(min($minimun_width, 100%), (100% - ($gap * " . ( $count - 1 ) . ")) / $count), 1fr))";
			} elseif ( $count > 0 ) {
				// Without a minimum width, use the requested count of equal, shrinkable columns.
				$columns = "repeat($count, minmax(0, 1fr))";
			} else {
				// Without a count limit, fit as many columns as possible using core's 12rem default minimum.
				$minimun_width = $minimun_width ? $minimun_width : '12rem';
				$columns       = "repeat($placement, minmax(min($minimun_width, 100%), 1fr))";
			}

			$rules[] = array(
				'query'   => $query,
				'columns' => $columns,
			);
		}

		// Reject CSS delimiters that could escape the generated declaration into other rules.
		return array_values(
			array_filter(
				$rules,
				static function ( $rule ) {
					return 0 === preg_match( '/[;{}]/', $rule['columns'] );
				}
			)
		);
	}
}
