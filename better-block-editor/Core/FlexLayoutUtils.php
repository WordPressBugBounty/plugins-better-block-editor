<?php
/**
 * Shared native and reverse flex layout mapping utilities for WordPress Gutenberg blocks.
 *
 * This class serves as the server-side counterpart to the JavaScript flex layout utilities
 * (`src/utils/flex-layout.js` and `src/hooks/use-flex-layout-css.js`). It is invoked during block
 * rendering (via the `render_block` filter) to generate scoped frontend and editor CSS rules
 * for `core/group` and `core/buttons` blocks configured with `flex` layout.
 *
 * Key Responsibilities:
 * 1. Native Responsive Flex Compatibility:
 *    Gutenberg allows responsive flex layout configuration (`style.@tablet.layout`, `style.@mobile.layout`),
 *    but core styles can lack `flex-wrap` isolation, have conflicting desktop rules, or fail to apply
 *    due to specificity collisions. This class generates scoped CSS with `!important` to ensure
 *    responsive flex settings render reliably.
 * 2. Reverse Orientation Support:
 *    Extends Gutenberg's horizontal/vertical flex layouts with `row-reverse` and `column-reverse`
 *    via `wpbbeLayout`, supporting both desktop and per-breakpoint overrides.
 * 3. Physical Alignment Preservation:
 *    Translates user-facing physical alignment controls ("left", "right", "top", "bottom") into
 *    the correct CSS flexbox properties (`justify-content`, `align-items`) across horizontal,
 *    vertical, and reversed flex axes.
 * 4. Responsive Cascading Isolation:
 *    Guarantees that `@mobile` viewports inherit exclusively from desktop and never inherit
 *    overrides from `@tablet`, conforming to Gutenberg's independent viewport design model.
 * 5. Parent-Child Flex-Basis Resets:
 *    Detects when a parent container flips orientation between horizontal and vertical across
 *    breakpoints, resetting child flex-basis while excluding explicit custom sizing configured
 *    on child blocks via negated media queries (`and (not (...))`).
 * 6. Specificity Ladder:
 *    To ensure consistent cascade precedence regardless of filter execution order:
 *    - Native responsive rules use a 3x repeated class selector (`.wpbbe-block-X.wpbbe-block-X.wpbbe-block-X`).
 *    - Reverse desktop rules use a 4x repeated class selector (`.wpbbe-block-X.wpbbe-block-X.wpbbe-block-X.wpbbe-block-X`).
 *    - Reverse breakpoint rules use a 5x repeated class selector (`.wpbbe-block-X.wpbbe-block-X.wpbbe-block-X.wpbbe-block-X.wpbbe-block-X`).
 *
 * @package BetterBlockEditor
 */

namespace BetterBlockEditor\Core;

use BetterBlockEditor\Modules\CustomBreakpoint\Module as CustomBreakpoint;

defined( 'ABSPATH' ) || exit;

/**
 * Layout resolution and CSS generation shared by the compatibility fix and the reverse feature.
 */
final class FlexLayoutUtils {

	/**
	 * Supported flex container blocks.
	 *
	 * @var string[]
	 */
	const SUPPORTED_FLEX_BLOCKS = array( 'core/group', 'core/buttons' );

	/**
	 * Restore responsive styles relocated by the CustomBreakpoint module.
	 *
	 * When the CustomBreakpoint module is active, it temporarily relocates responsive viewport
	 * styles (e.g. `@tablet`, `@mobile`) under `CustomBreakpoint::BACKUP_STYLE_KEY` before core
	 * render filters run. This prevents Gutenberg core from outputting default media queries that
	 * clash with custom breakpoint widths.
	 *
	 * This method merges the stashed styles back into the block's `style` attribute array so that
	 * our custom flex resolution logic has access to the full responsive layout configuration.
	 *
	 * @param array $attributes Block attributes.
	 * @return array Attributes array with responsive styles restored.
	 */
	public static function restore_attributes( array $attributes ): array {
		// CustomBreakpoint temporarily moves native styles before the render filters run.
		$attributes['style'] = array_replace(
			$attributes['style'] ?? array(),
			$attributes[ CustomBreakpoint::BACKUP_STYLE_KEY ] ?? array()
		);

		return $attributes;
	}

	/**
	 * Get native, non-overlapping viewport media query ranges factoring in per-block custom widths.
	 *
	 * Queries `\WP_Theme_JSON::get_viewport_media_queries()` using global viewport settings from
	 * `theme.json` merged with any block-level custom breakpoints defined in `wpbbeCustomBreakpoint`.
	 * Produces non-overlapping range queries (e.g. `@media (480px < width <= 782px)`).
	 *
	 * @param array $attributes Block attributes containing optional custom breakpoint definitions.
	 * @return array Associative array of viewport states ('@tablet', '@mobile') to CSS media query strings.
	 */
	public static function media_queries( array $attributes ): array {
		if ( ! method_exists( '\WP_Theme_JSON', 'get_viewport_media_queries' ) ) {
			return array();
		}

		return \WP_Theme_JSON::get_viewport_media_queries(
			array_replace(
				wp_get_global_settings( array( 'viewport' ) ),
				array_filter( $attributes['wpbbeCustomBreakpoint'] ?? array() )
			)
		);
	}

	/**
	 * Test whether a flex direction operates along a vertical main axis.
	 *
	 * In vertical orientations (`column` and `column-reverse`), the main axis runs vertically:
	 * - `align-items` controls horizontal alignment (cross axis).
	 * - `justify-content` controls vertical alignment (main axis).
	 *
	 * In horizontal orientations (`row` and `row-reverse`), the main axis runs horizontally:
	 * - `justify-content` controls horizontal alignment (main axis).
	 * - `align-items` controls vertical alignment (cross axis).
	 *
	 * @param string $direction CSS flex-direction value.
	 * @return bool True if direction is 'column' or 'column-reverse', false otherwise.
	 */
	public static function is_vertical( string $direction ): bool {
		return in_array( $direction, array( 'column', 'column-reverse' ), true );
	}

	/**
	 * Check whether any viewport defines a plugin orientation override.
	 *
	 * Checks `wpbbeLayout` at root (desktop) and responsive viewports (`@tablet`, `@mobile`)
	 * for any recognized flex direction (`row`, `column`, `row-reverse`, `column-reverse`).
	 *
	 * @param array $attributes Block attributes.
	 * @return bool True if any viewport defines an orientation override, false otherwise.
	 */
	public static function has_orientation_override( array $attributes ): bool {
		$settings = $attributes['wpbbeLayout'] ?? array();
		foreach ( array( $settings, $settings['@tablet'] ?? array(), $settings['@mobile'] ?? array() ) as $state ) {
			if ( in_array( $state['orientation'] ?? null, array( 'row', 'column', 'row-reverse', 'column-reverse' ), true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Detect native container-level flex overrides for a viewport, excluding child-only settings.
	 *
	 * Checks whether the given viewport state defines container flex properties:
	 * - `orientation`: Direction of items ('horizontal' | 'vertical').
	 * - `justifyContent`: Main-axis or cross-axis distribution ('left', 'center', 'right', 'space-between', etc.).
	 * - `verticalAlignment`: Cross-axis or main-axis alignment ('top', 'center', 'bottom', 'stretch', etc.).
	 * - `flexWrap`: Wrapping behavior ('wrap' | 'nowrap').
	 *
	 * Intentionally ignores child sizing properties (`selfStretch`, `flexSize`) to avoid generating
	 * container CSS when only child sizing was modified.
	 *
	 * @param array  $attributes Block attributes.
	 * @param string $state Viewport state key (e.g. '@tablet', '@mobile').
	 * @return bool True if container-level flex layout overrides exist for the state.
	 */
	public static function has_responsive_layout( array $attributes, string $state ): bool {
		$layout = $attributes['style'][ $state ]['layout'] ?? array();
		foreach ( array( 'orientation', 'justifyContent', 'verticalAlignment', 'flexWrap' ) as $key ) {
			if ( isset( $layout[ $key ] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Resolve effective layout settings for a viewport against desktop, applying reverse overrides if requested.
	 *
	 * Implements the cascading hierarchy:
	 * 1. Base desktop settings from `attributes['layout']`.
	 * 2. Viewport overrides from `attributes['style'][$breakpoint]['layout']`.
	 * 3. Crucially, `@mobile` does not inherit from `@tablet`; each responsive state inherits
	 *    independently from desktop.
	 * 4. Default direction is 'column' if `orientation === 'vertical'`, otherwise 'row'.
	 * 5. When `$reverse` is true:
	 *    - Explicit `wpbbeLayout[$breakpoint]['orientation']` takes highest priority.
	 *    - If no explicit breakpoint override exists, inherited desktop `wpbbeLayout['orientation']`
	 *      is used, UNLESS the native layout explicitly defined an orientation override for this
	 *      breakpoint (which cancels inherited desktop reversal on this viewport).
	 *
	 * @param array       $attributes Block attributes.
	 * @param string|null $breakpoint Viewport state key ('@tablet', '@mobile'), or null for desktop.
	 * @param bool        $reverse Whether to resolve plugin orientation overrides (e.g. reverse directions).
	 * @return array Resolved layout settings array including computed 'direction' key.
	 */
	public static function resolve( array $attributes, ?string $breakpoint = null, bool $reverse = false ): array {
		// Independent viewport overrides: mobile never inherits tablet.
		$overrides = $breakpoint ? ( $attributes['style'][ $breakpoint ]['layout'] ?? array() ) : array();
		$layout    = array_replace( $attributes['layout'] ?? array(), $overrides );
		$direction = ( $layout['orientation'] ?? 'horizontal' ) === 'vertical' ? 'column' : 'row';
		if ( $reverse ) {
			$explicit  = $breakpoint ? ( $attributes['wpbbeLayout'][ $breakpoint ]['orientation'] ?? null ) : ( $attributes['wpbbeLayout']['orientation'] ?? null );
			$inherited = $attributes['wpbbeLayout']['orientation'] ?? null;
			$valid     = array( 'row', 'column', 'row-reverse', 'column-reverse' );
			if ( in_array( $explicit, $valid, true ) ) {
				$direction = $explicit;
			} elseif ( ! isset( $overrides['orientation'] ) && in_array( $inherited, $valid, true ) ) {
				// Inherit desktop reversal only if this viewport did not explicitly override native orientation.
				$direction = $inherited;
			}
		}
		$layout['direction'] = $direction;

		return $layout;
	}

	/**
	 * Map physical alignment controls onto the active flex axes into CSS declarations.
	 *
	 * Translates user-facing physical alignment controls to CSS flexbox declarations:
	 * 1. Main vs Cross Axis Mapping:
	 *    - Horizontal directions ('row', 'row-reverse'):
	 *      `justifyContent` -> `justify-content` (main axis).
	 *      `verticalAlignment` -> `align-items` (cross axis).
	 *    - Vertical directions ('column', 'column-reverse'):
	 *      `justifyContent` -> `align-items` (cross axis).
	 *      `verticalAlignment` -> `justify-content` (main axis).
	 * 2. Physical Alignment Inversion for Reverse Directions:
	 *    - In 'row-reverse', items flow right-to-left. To keep physical "left" aligned to the left edge,
	 *      `justify-content: flex-end` is required. Physical "right" maps to `flex-start`.
	 *    - In 'column-reverse', items flow bottom-to-top. To keep physical "top" aligned to the top edge,
	 *      `justify-content: flex-end` is required. Physical "bottom" maps to `flex-start`.
	 * 3. Wrap Isolation:
	 *    - When `$include_wrap` is true, explicitly emits `flex-wrap: nowrap` or `wrap`. This prevents
	 *      desktop column/nowrap rules from leaking down into responsive viewports.
	 *
	 * @param array $layout Resolved layout array containing 'direction', 'justifyContent', 'verticalAlignment', 'flexWrap'.
	 * @param bool  $include_wrap Whether to include the 'flex-wrap' declaration.
	 * @return array Associative array of CSS property names to CSS declaration values.
	 */
	public static function declarations( array $layout, bool $include_wrap = true ): array {
		$direction = $layout['direction'];
		$vertical  = self::is_vertical( $direction );
		// Keep physical left/right and top/bottom controls meaningful on a reversed main axis.
		$horizontal_map = array(
			'left'          => $direction === 'row-reverse' ? 'flex-end' : 'flex-start',
			'right'         => $direction === 'row-reverse' ? 'flex-start' : 'flex-end',
			'center'        => 'center',
			'stretch'       => $vertical ? 'stretch' : 'flex-start',
			'space-between' => $vertical ? 'flex-start' : 'space-between',
		);
		$vertical_map   = array(
			'top'           => $direction === 'column-reverse' ? 'flex-end' : 'flex-start',
			'bottom'        => $direction === 'column-reverse' ? 'flex-start' : 'flex-end',
			'center'        => 'center',
			'stretch'       => $vertical ? 'flex-start' : 'stretch',
			'space-between' => $vertical ? 'space-between' : 'center',
		);
		$rules          = array(
			'flex-direction'                              => $direction,
			$vertical ? 'align-items' : 'justify-content' => $horizontal_map[ $layout['justifyContent'] ?? '' ] ?? $horizontal_map['left'],
			$vertical ? 'justify-content' : 'align-items' => $vertical_map[ $layout['verticalAlignment'] ?? '' ] ?? ( $vertical ? $vertical_map['top'] : 'center' ),
		);
		if ( $include_wrap ) {
			// Native CSS can omit defaults, leaving desktop column/nowrap active at smaller sizes.
			$rules['flex-wrap'] = ( $layout['flexWrap'] ?? 'wrap' ) === 'nowrap' ? 'nowrap' : 'wrap';
		}

		return $rules;
	}

	/**
	 * Enqueue native compatibility or reverse layout CSS rules and mark the block wrapper element.
	 *
	 * Hooked into block rendering (`render_block` filter):
	 * 1. Restores attributes relocated by CustomBreakpoint.
	 * 2. Confirms block is a supported flex container with `flex` layout type.
	 * 3. In reverse mode, exits early if no orientation overrides exist.
	 * 4. Resolves non-overlapping media queries, filtering to states with responsive overrides
	 *    (for native mode) or retaining all states (for reverse mode).
	 * 5. Generates a unique class ID for the block.
	 * 6. Employs a strict class-repetition specificity ladder:
	 *    - Native workaround: 3x class repetition (`.class.class.class`).
	 *    - Reverse desktop: 4x class repetition (`.class.class.class.class`).
	 *    - Reverse breakpoint: 5x class repetition (`.class.class.class.class.class`).
	 * 7. Enqueues declarations via `BlockUtils::add_styles_from_css_rules` and `BlockUtils::add_style_for_media_query`.
	 * 8. Injects the unique class name into the block's wrapper HTML.
	 *
	 * @param string $content Rendered block HTML content.
	 * @param array  $block Parsed block data array.
	 * @param bool   $reverse Generate reverse rules instead of native compatibility rules.
	 * @return string Modified block HTML markup.
	 */
	public static function render( string $content, array $block, bool $reverse = false ): string {
		$attributes = self::restore_attributes( $block['attrs'] ?? array() );
		$is_flex    = ( $attributes['layout']['type'] ?? '' ) === 'flex' || ( $block['blockName'] ?? '' ) === 'core/buttons';
		if ( ! in_array( $block['blockName'] ?? '', self::SUPPORTED_FLEX_BLOCKS, true ) || ! $is_flex ) {
			return $content;
		}
		if ( $reverse && ! self::has_orientation_override( $attributes ) ) {
			return $content;
		}
		$queries = self::media_queries( $attributes );
		if ( ! $reverse ) {
			$queries = array_filter(
				$queries,
				static function ( $state ) use ( $attributes ) {
					return self::has_responsive_layout( $attributes, $state );
				},
				ARRAY_FILTER_USE_KEY
			);
		}
		$class_id = BlockUtils::get_unique_class_id( $content, $block );
		// Reverse wins independently of filter order, but uses the same underlying mapping.
		// Native rules use 3x class repetition; Reverse desktop uses 4x; Reverse breakpoint uses 5x.
		$selector = str_repeat( '.' . $class_id, $reverse ? 4 : 3 );
		if ( $reverse ) {
			BlockUtils::add_styles_from_css_rules(
				array(
					array(
						'selector'     => $selector,
						'declarations' => self::important( self::declarations( self::resolve( $attributes, null, true ), false ) ),
					),
				)
			);
		}
		foreach ( $queries as $state => $query ) {
			BlockUtils::add_style_for_media_query(
				$query,
				// Shared media groups can precede desktop rules in the style store.
				$reverse ? $selector . '.' . $class_id : $selector,
				self::important( self::declarations( self::resolve( $attributes, $state, $reverse ), ! $reverse ) )
			);
		}

		return ( $reverse || $queries ) ? BlockUtils::append_classes( $content, $class_id ) : $content;
	}

	/**
	 * Append `!important` to every CSS declaration value in a declarations map.
	 *
	 * Overrides native Gutenberg inline or global styles which may use high specificity or `!important`.
	 *
	 * @param array $rules Associative array of CSS properties to values.
	 * @return array CSS declarations with '!important' appended to each value.
	 */
	private static function important( array $rules ): array {
		return array_map(
			static function ( $value ) {
				return $value . ' !important';
			},
			$rules
		);
	}

	/**
	 * Detect whether inherited child flex-basis would incorrectly apply to the wrong axis at a breakpoint.
	 *
	 * If a parent container switches between horizontal ('row', 'row-reverse') and vertical
	 * ('column', 'column-reverse') flex directions, any child elements that received a fixed
	 * width / flex-basis for the horizontal main axis would improperly restrict height in a vertical
	 * layout (or vice versa).
	 *
	 * @param array  $parent_attributes Parent block attributes.
	 * @param string $state Viewport state key (e.g. '@tablet', '@mobile').
	 * @param bool   $reverse Whether to consider plugin orientation overrides (reverse directions).
	 * @return bool True if parent's flex orientation flips between horizontal and vertical.
	 */
	public static function needs_child_basis_reset( array $parent_attributes, string $state, bool $reverse = true ): bool {
		$desktop_direction    = self::resolve( $parent_attributes, null, $reverse )['direction'];
		$breakpoint_direction = self::resolve( $parent_attributes, $state, $reverse )['direction'];

		return self::is_vertical( $desktop_direction ) !== self::is_vertical( $breakpoint_direction );
	}

	/**
	 * Modify a parent media query to exclude ranges where a child block defines explicit responsive sizing.
	 *
	 * When the parent flex container switches axes and triggers a child basis reset, child blocks that
	 * specify their own responsive sizing (`selfStretch` or `flexSize`) at their own custom breakpoints
	 * must not be overridden.
	 *
	 * This method appends `and (not (...))` clauses to the parent's media query targeting the child's
	 * actual media queries, ensuring the parent reset only applies outside of the child's configured ranges.
	 *
	 * @param string $query Parent media query string.
	 * @param array  $child_queries Associative array of child viewport states to media query strings.
	 * @param array  $attributes Child block attributes.
	 * @return string Modified media query string with child ranges negated where appropriate.
	 */
	public static function child_reset_query( string $query, array $child_queries, array $attributes ): string {
		foreach ( $child_queries as $state => $child_query ) {
			$layout = $attributes['style'][ $state ]['layout'] ?? array();
			if ( isset( $layout['selfStretch'] ) || isset( $layout['flexSize'] ) ) {
				// Respect explicit child sizing at the child's own custom widths, not the parent's.
				$query .= ' and (not (' . preg_replace( '/^@media\s+/', '', $child_query ) . '))';
			}
		}

		return $query;
	}
}
