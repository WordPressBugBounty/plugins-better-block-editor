<?php
/**
 * Custom Breakpoint module.
 *
 * @package BetterBlockEditor
 */

namespace BetterBlockEditor\Modules\CustomBreakpoint;

use BetterBlockEditor\Base\ModuleBase;
use BetterBlockEditor\Core\BlockUtils;
use WP_Block_Styles_Registry;
use WP_Block_Type_Registry;
use WP_HTML_Processor;
use WP_HTML_Tag_Processor;
use WP_Style_Engine_CSS_Declarations;
use WP_Theme_JSON;

defined( 'ABSPATH' ) || exit;

class Module extends ModuleBase {

	const MODULE_IDENTIFIER = 'core-custom-breakpoint';
	const ASSETS_BUILD_PATH = 'editor/blocks/__all__/custom-breakpoint/';

	const IS_CORE_MODULE = true;

	/**
	 * Block attribute holding the block's own widths. Same as ATTRIBUTE in the editor.
	 */
	const ATTRIBUTE = 'wpbbeCustomBreakpoint';

	/**
	 * Key of `attrs` where strip_native_viewport_style() keeps the styles it hides from core, so that
	 * render_replaced_viewport_styles() can render them.
	 */
	const BACKUP_STYLE_KEY = '__wpbbeStyleBackup';

	public static function is_active() {
		// Responsive styles available only on WP 7.1+, on older WP there is nothing to relocate.
		return function_exists( 'wp_render_block_states_support' ) ;
	}

	public function setup_hooks() {
		add_filter( 'render_block_data', array( $this, 'strip_native_viewport_style' ) );
		// Run with a larger priority to run after core styles .
		add_filter( 'render_block', array( $this, 'render_replaced_viewport_styles' ), 20, 2 );
		add_filter( 'render_block', array( $this, 'render_replaced_viewport_layout' ), 20, 2 );
	}

	/**
	 * Determine which style we should replace
	 *
	 * @param mixed $style        The block's `style` attribute.
	 * @param mixed $custom_breakpoint The block's ATTRIBUTE value.
	 *
	 * @return array<string, bool> Key of the ATTRIBUTE value => whether this block takes the state over.
	 */
	private static function get_replaced_devices( $style, $custom_breakpoint ) {
		$style             = is_array( $style ) ? $style : array();
		$custom_breakpoint = is_array( $custom_breakpoint ) ? $custom_breakpoint : array();

		$devices = array();

		foreach ( BlockUtils::VIEWPORT_STATES as $viewport => $style_key ) {
			$devices[ $viewport ] = false;

			if ( ! empty( $style[ $style_key ] ) && is_array( $style[ $style_key ] ) ) {
				$devices[ $viewport ] = ! empty( $custom_breakpoint[ $viewport ] );
			}
		}

		/*
		 * If a block has its own mobile width, its tablet state must also be rendered here, even without a tablet width,
		 * to avoid gaps or overlaps between the mobile breakpoints.
		 */
		$tablet_key = BlockUtils::VIEWPORT_STATES['tablet'];
		if ( ! empty( $custom_breakpoint['mobile'] ) && ! empty( $style[ $tablet_key ] ) && is_array( $style[ $tablet_key ] ) ) {
			$devices['tablet'] = true;
		}

		return $devices;
	}


	/**
	 * The widths the block sets for itself, ready to be put over the site's viewport settings.
	 *
	 * @param mixed $custom_breakpoint The block's ATTRIBUTE value.
	 *
	 * @return array<string, string>
	 */
	private static function get_width_overrides( $custom_breakpoint ) {
		$overrides = array();

		if ( ! is_array( $custom_breakpoint ) ) {
			return $overrides;
		}

		foreach ( array_keys( BlockUtils::VIEWPORT_STATES ) as $key ) {
			if ( ! empty( $custom_breakpoint[ $key ] ) && is_string( $custom_breakpoint[ $key ] ) ) {
				$overrides[ $key ] = $custom_breakpoint[ $key ];
			}
		}

		return $overrides;
	}

	/**
	 * The media queries of the block's states: the site's viewport settings, the widths of the block over them.
	 *
	 * @param array $block The block data including attrs.
	 *
	 * @return array<string, string> Breakpoint ('@tablet', '@mobile') => media query.
	 */
	private static function get_media_queries( $block ) {
		$viewport_settings = wp_get_global_settings( array( 'viewport' ) );

		return WP_Theme_JSON::get_viewport_media_queries(
			array_merge(
				is_array( $viewport_settings ) ? $viewport_settings : array(),
				self::get_width_overrides( $block['attrs'][ self::ATTRIBUTE ] ?? null )
			)
		);
	}

	/**
	 * Hides the native responsive styles from wp core, and keeps them under
	 * BACKUP_STYLE_KEY for render_replaced_viewport_styles().
	 *
	 * @param array $parsed_block The block being rendered.
	 *
	 * @return array
	 */
	public function strip_native_viewport_style( $parsed_block ) {
		$attrs            = $parsed_block['attrs'] ?? array();
		$style            = $attrs['style'] ?? null;
		$replaced_devices = self::get_replaced_devices( $style, $attrs[ self::ATTRIBUTE ] ?? null );
		//check if any of the devices are replaced, if not return the parsed block
		if ( ! array_filter( array_intersect_key( $replaced_devices, BlockUtils::VIEWPORT_STATES ) ) ) {
			return $parsed_block;
		}

		$backup = array();
		foreach ( BlockUtils::VIEWPORT_STATES as $key => $style_key ) {
			if ( empty( $replaced_devices[ $key ] ) ) {
				continue;
			}

			$backup[ $style_key ] = $style[ $style_key ];
			unset( $parsed_block['attrs']['style'][ $style_key ] );
		}

		$parsed_block['attrs'][ self::BACKUP_STYLE_KEY ] = $backup;

		return $parsed_block;
	}

	/**
	 * Renders the styles strip_native_viewport_style() has taken over, at the block's own width(s).
	 * Copied from wp_render_block_states_support() v7.1.1
	 *
	 * @param string $block_content The block's rendered HTML.
	 * @param array  $block         The block data including blockName and attrs.
	 *
	 * @return string Modified block content with injected state styles.
	 */
	public function render_replaced_viewport_styles( $block_content, $block ) {
		if ( empty( $block['blockName'] ) || empty( $block_content ) ) {
			return $block_content;
		}

		/*
		 * Every CSS rule this function can produce is keyed off the block's `style`
		 * attribute. Without it there is nothing to generate, so bail before doing
		 * any of the lookups below — this runs for every block on every request.
		 */

		// Replaced key
		$style = $block['attrs'][ self::BACKUP_STYLE_KEY ] ?? array();
		if ( empty( $style ) || ! is_array( $style ) ) {
			return $block_content;
		}

		$block_name = $block['blockName'];
		$block_type = WP_Block_Type_Registry::get_instance()->get_registered( $block_name );
		if ( ! $block_type ) {
			return $block_content;
		}

		$supported_pseudo_states = WP_Theme_JSON::VALID_BLOCK_PSEUDO_SELECTORS[ $block_name ] ?? array();
		$css_rules               = array();

		// Replaced media query
		$responsive_media_queries = self::get_media_queries( $block );
		foreach ( $supported_pseudo_states as $pseudo_state ) {
			if ( empty( $style[ $pseudo_state ] ) || ! is_array( $style[ $pseudo_state ] ) ) {
				continue;
			}

			$css_rules = array_merge( $css_rules, wp_get_block_state_style_rules( array( $pseudo_state => $style[ $pseudo_state ] ), $block_type ) );
		}

		foreach ( $responsive_media_queries as $breakpoint => $media_query ) {
			if ( empty( $style[ $breakpoint ] ) || ! is_array( $style[ $breakpoint ] ) ) {
				continue;
			}

			$root_state_style = wp_get_root_state_style( $style[ $breakpoint ], array_merge( array( 'elements' ), $supported_pseudo_states ) );

			if ( ! empty( $root_state_style ) ) {
				$css_rules = array_merge( $css_rules, wp_get_block_state_style_rules( array( '' => $root_state_style ), $block_type, $media_query ) );
			}

			if ( ! empty( $style[ $breakpoint ]['elements'] ) && is_array( $style[ $breakpoint ]['elements'] ) ) {
				$element_selectors = wp_get_block_state_element_selectors( wp_get_block_css_selector( $block_type ) );

				foreach ( $style[ $breakpoint ]['elements'] as $element_name => $element_style ) {
					if ( empty( $element_style ) || ! is_array( $element_style ) || empty( $element_selectors[ $element_name ] ) ) {
						continue;
					}

					$element_pseudo_states = WP_Theme_JSON::VALID_ELEMENT_PSEUDO_SELECTORS[ $element_name ] ?? array();
					$root_element_style    = wp_get_root_state_style( $element_style, $element_pseudo_states );

					wp_add_block_state_style_rule( $css_rules, '', $element_selectors[ $element_name ], $root_element_style, $media_query );

					foreach ( $element_pseudo_states as $pseudo_state ) {
						if ( empty( $element_style[ $pseudo_state ] ) || ! is_array( $element_style[ $pseudo_state ] ) ) {
							continue;
						}

						wp_add_block_state_style_rule( $css_rules, $pseudo_state, $element_selectors[ $element_name ], $element_style[ $pseudo_state ], $media_query );
					}
				}
			}

			foreach ( $supported_pseudo_states as $pseudo_state ) {
				if ( empty( $style[ $breakpoint ][ $pseudo_state ] ) || ! is_array( $style[ $breakpoint ][ $pseudo_state ] ) ) {
					continue;
				}

				$css_rules = array_merge( $css_rules, wp_get_block_state_style_rules( array( $pseudo_state => $style[ $breakpoint ][ $pseudo_state ] ), $block_type, $media_query ) );
			}
		}

		if ( empty( $css_rules ) ) {
			return $block_content;
		}

		$unique_class = wp_get_block_state_unique_class( $block_name, $css_rules );

		/*
		 * Register each state's CSS rules with the block-supports style engine store.
		 * The store deduplicates rules by selector — two block instances with identical
		 * state styles share the same hash class and therefore the same selector,
		 * so only one CSS rule is emitted. The store is flushed to the page by
		 * wp_enqueue_stored_styles() rather than injected inline here.
		 *
		 * State declarations need !important to apply reliably over inline styles and
		 * preset utility classes such as .has-accent-3-background-color.
		 *
		 * Layout-driven state styles (responsive layout, blockGap, child layout) are
		 * handled by wp_render_layout_support_flag() so they share a selector with
		 * the base layout and target the correct (inner) wrapper element.
		 */
		$style_rules = array();
		foreach ( $css_rules as $rule ) {
			$declarations                 = $rule['declarations'];
			$important_declaration_values = wp_get_state_declarations_with_background_resets( $declarations );
			$important_declarations       = new WP_Style_Engine_CSS_Declarations();
			foreach ( $important_declaration_values as $property => $value ) {
				$important_declarations->add_declaration(
					$property,
					$value,
					array(
						'important' => true,
					)
				);
			}
			$selector             = wp_build_state_selector( ".$unique_class", $rule['selector'], $rule['state'] );
			$important_style_rule = array(
				'selector'     => $selector,
				'declarations' => $important_declarations,
			);
			if ( ! empty( $rule['rules_group'] ) ) {
				$important_style_rule['rules_group'] = $rule['rules_group'];
			}
			$style_rules[] = $important_style_rule;

			$fallback_declarations = wp_get_state_declarations_with_fallback_border_styles( $declarations );
			foreach ( array_keys( $declarations ) as $property ) {
				unset( $fallback_declarations[ $property ] );
			}

			if ( empty( $fallback_declarations ) ) {
				continue;
			}

			$fallback_style_rule = array(
				'selector'     => $selector,
				'declarations' => $fallback_declarations,
			);
			if ( ! empty( $rule['rules_group'] ) ) {
				$fallback_style_rule['rules_group'] = $rule['rules_group'];
			}
			$style_rules[] = $fallback_style_rule;
		}

		wp_style_engine_get_stylesheet_from_css_rules(
			$style_rules,
			array(
				'context'  => 'block-supports',
				'prettify' => false,
			)
		);

		$processor = new WP_HTML_Tag_Processor( $block_content );
		if ( $processor->next_tag() ) {
			$processor->add_class( $unique_class );
		}

		return $processor->get_updated_html();
	}

	/**
	 * Renders the layout styles of the states strip_native_viewport_style() has taken over, at the block's own
	 * width(s): the layout (column count...) and the block gap of the block itself, and its child layout.
	 *
	 * Copied from wp_render_layout_support_flag() v7.1.1, for the replaced states only.
	 *
	 * @param string $block_content The block's rendered HTML.
	 * @param array  $block         The block data including blockName and attrs.
	 *
	 * @return string Modified block content with injected layout classes.
	 */
	public function render_replaced_viewport_layout( $block_content, $block ) {
		static $global_styles = null;

		$block_type            = WP_Block_Type_Registry::get_instance()->get_registered( $block['blockName'] );
		$block_supports_layout = block_has_support( $block_type, 'layout', false ) || block_has_support( $block_type, '__experimentalLayout', false );

		// Work only with replaced states.
		$replaced_style_attr = $block['attrs'][ self::BACKUP_STYLE_KEY ] ?? array();
		if ( empty( $replaced_style_attr ) || ! is_array( $replaced_style_attr ) ) {
			return $block_content;
		}

		$style_attr = $block['attrs']['style'] ?? array();

		$global_settings = wp_get_global_settings();
		//Replaced media queries
		$responsive_media_queries = self::get_media_queries( $block );
		$child_layout = $style_attr['layout'] ?? null;

		/*
		 * Collect responsive viewport child layout overrides so that a block with
		 * only responsive child layout (no base child layout) is still processed.
		 */
		$viewport_child_layouts = array();
		foreach ( $responsive_media_queries as $breakpoint => $media_query ) {
			//Replace only the states that are replaced by the block's ATTRIBUTE value.
			$viewport_style = $replaced_style_attr[ $breakpoint ] ?? null;
			if ( ! is_array( $viewport_style ) ) {
				continue;
			}
			$viewport_child = wp_get_layout_child_values( $viewport_style['layout'] ?? null );

			if ( ! empty( $viewport_child ) ) {
				$viewport_child_layouts[ $breakpoint ] = array(
					'media_query'  => $media_query,
					'child_layout' => $viewport_child,
				);
			}
		}

		if ( ! $block_supports_layout && ! $child_layout && empty( $viewport_child_layouts ) ) {
			return $block_content;
		}

		$outer_class_names = array();

		// Child layout specific logic.
		//if ( $child_layout || ! empty( $viewport_child_layouts ) ) { !!!REPLACED
		if ( ! empty( $viewport_child_layouts ) ) {
			$base_child_layout = wp_get_layout_child_values( $child_layout );
			$parent_layout = $block['parentLayout'] ?? array();
			/*
			 * Generates a unique class for child block layout styles.
			 *
			 * To ensure consistent class generation across different page renders,
			 * only properties that affect layout styling are used. These properties
			 * come from `$block['attrs']['style']['layout']`, viewport overrides in
			 * `$block['attrs']['style'][$breakpoint]['layout']`, and `$block['parentLayout']`.
			 *
			 * As long as these properties coincide, the generated class will be the same.
			 */
			$container_content_hash_input = array(
				'layout'       => $base_child_layout,
				'parentLayout' => array_intersect_key( $parent_layout, array_flip( array(
						'minimumColumnWidth',
						'columnCount'
					) ) ),
			);

			foreach ( $viewport_child_layouts as $breakpoint => $viewport_data ) {
				$container_content_hash_input[ $breakpoint ] = $viewport_data['child_layout'];
			}

			$container_content_class = wp_unique_id_from_values( $container_content_hash_input, 'wp-container-content-' );

			$child_layout_styles = wp_get_child_layout_style_rules( ".$container_content_class", $base_child_layout, $parent_layout );

			/*
			 * Emit responsive child layout CSS using the same container-content class
			 * so that base and responsive child layout share the exact same selector.
			 */
			foreach ( $viewport_child_layouts as $viewport_data ) {
				$viewport_child_styles = wp_get_child_layout_style_rules( ".$container_content_class", $base_child_layout, $parent_layout, $viewport_data['child_layout'] );

				foreach ( $viewport_child_styles as $index => $rule ) {
					$viewport_child_styles[ $index ]['rules_group'] = $viewport_data['media_query'];
				}

				$child_layout_styles = array_merge( $child_layout_styles, $viewport_child_styles );
			}

			/*
			 * Add to the style engine store to enqueue and render layout styles.
			 * Return styles here just to check if any exist.
			 */
			$child_css = wp_style_engine_get_stylesheet_from_css_rules( $child_layout_styles, array(
					'context'  => 'block-supports',
					'prettify' => false,
				) );

			if ( $child_css ) {
				$outer_class_names[] = $container_content_class;
			}
		}

		// Prep the processor for modifying the block output.
		$processor = new WP_HTML_Tag_Processor( $block_content );

		// Having no tags implies there are no tags onto which to add class names.
		if ( ! $processor->next_tag() ) {
			return $block_content;
		}

		/*
		 * A block may not support layout but still be affected by a parent block's layout.
		 *
		 * In these cases add the appropriate class names and then return early; there's
		 * no need to investigate on this block whether additional layout constraints apply.
		 */
		if ( ! $block_supports_layout && ! empty( $outer_class_names ) ) {
			foreach ( $outer_class_names as $class_name ) {
				$processor->add_class( $class_name );
			}

			return $processor->get_updated_html();
		} elseif ( ! $block_supports_layout ) {
			// Ensure layout classnames are not injected if there is no layout support.
			return $block_content;
		}

		$fallback_layout = $block_type->supports['layout']['default'] ?? array();
		if ( empty( $fallback_layout ) ) {
			$fallback_layout = $block_type->supports['__experimentalLayout']['default'] ?? array();
		}
		$used_layout = $block['attrs']['layout'] ?? $fallback_layout;

		$class_names = array();
		$layout_definitions = wp_get_layout_definitions();

		// Set the correct layout type for blocks using legacy content width.
		if ( isset( $used_layout['inherit'] ) && $used_layout['inherit'] || isset( $used_layout['contentSize'] ) && $used_layout['contentSize'] ) {
			$used_layout['type'] = 'constrained';
		}

		$root_padding_aware_alignments = $global_settings['useRootPaddingAwareAlignments'] ?? false;

		if ( $root_padding_aware_alignments && isset( $used_layout['type'] ) && 'constrained' === $used_layout['type'] ) {
			$class_names[] = 'has-global-padding';
		}

		/*
		 * The following section was added to reintroduce a small set of layout classnames that were
		 * removed in the 5.9 release (https://github.com/WordPress/gutenberg/issues/38719). It is
		 * not intended to provide an extended set of classes to match all block layout attributes
		 * here.
		 */
		if ( ! empty( $block['attrs']['layout']['orientation'] ) ) {
			$class_names[] = 'is-' . sanitize_title( $block['attrs']['layout']['orientation'] );
		}

		if ( ! empty( $block['attrs']['layout']['justifyContent'] ) ) {
			$class_names[] = 'is-content-justification-' . sanitize_title( $block['attrs']['layout']['justifyContent'] );
		}

		if ( ! empty( $block['attrs']['layout']['flexWrap'] ) && 'nowrap' === $block['attrs']['layout']['flexWrap'] ) {
			$class_names[] = 'is-nowrap';
		}

		// Get classname for layout type.
		if ( isset( $used_layout['type'] ) ) {
			$layout_classname = $layout_definitions[ $used_layout['type'] ]['className'] ?? '';
		} else {
			$layout_classname = $layout_definitions['default']['className'] ?? '';
		}

		if ( $layout_classname && is_string( $layout_classname ) ) {
			$class_names[] = sanitize_title( $layout_classname );
		}

		/*
		 * Only generate Layout styles if the theme has not opted-out.
		 * Attribute-based Layout classnames are output in all cases.
		 */
		if ( ! current_theme_supports( 'disable-layout-styles' ) ) {

			$gap_value = wp_sanitize_block_gap_value( $style_attr['spacing']['blockGap'] ?? null );
			$fallback_gap_value = $block_type->supports['spacing']['blockGap']['__experimentalDefault'] ?? '0.5em';
			$block_spacing = $style_attr['spacing'] ?? null;

			/*
			 * If a block's block.json skips serialization for spacing or spacing.blockGap,
			 * don't apply the user-defined value to the styles.
			 */
			$should_skip_gap_serialization = wp_should_skip_block_supports_serialization( $block_type, 'spacing', 'blockGap' );

			$block_gap = $global_settings['spacing']['blockGap'] ?? null;
			$has_block_gap_support = isset( $block_gap );

			// Get default blockGap value from global styles for use in layouts like grid.
			// Check style variation first, then block-specific styles, then fall back to root styles.
			$block_name = $block['blockName'] ?? '';
			if ( null === $global_styles ) {
				$global_styles = wp_get_global_styles();
			}

			// Check if the block has an active style variation with a blockGap value.
			// Only check the registry if the className contains a variation class to avoid unnecessary lookups.
			$variation_block_gap_value = null;
			$block_class_name = is_string( $block['attrs']['className'] ?? null ) ? $block['attrs']['className'] : '';
			if ( $block_class_name && str_contains( $block_class_name, 'is-style-' ) && $block_name ) {
				$styles_registry = WP_Block_Styles_Registry::get_instance();
				$registered_styles = $styles_registry->get_registered_styles_for_block( $block_name );
				$variation_name = wp_get_block_style_variation_name_from_registered_style( $block_class_name, $registered_styles );
				if ( $variation_name ) {
					$variation_block_gap_value = $global_styles['blocks'][ $block_name ]['variations'][ $variation_name ]['spacing']['blockGap'] ?? null;
				}
			}

			$global_block_gap_value = $variation_block_gap_value ?? $global_styles['blocks'][ $block_name ]['spacing']['blockGap'] ?? $global_styles['spacing']['blockGap'] ?? null;

			if ( null !== $global_block_gap_value ) {
				if ( null !== $global_block_gap_value ) {
					$fallback_gap_value = $global_block_gap_value;
				}

				$container_class_hash_input = array(
					$used_layout,
					$has_block_gap_support,
					$gap_value,
					$should_skip_gap_serialization,
					$fallback_gap_value,
					$block_spacing,
				);

				foreach ( array_keys( $responsive_media_queries ) as $breakpoint ) {
					$viewport_style = $replaced_style_attr[ $breakpoint ] ?? null;
					if ( ! is_array( $viewport_style ) ) {
						continue;
					}

					$viewport_container_layout = wp_get_layout_container_values( $viewport_style['layout'] ?? null );
					if ( ! empty( $viewport_container_layout ) ) {
						$container_class_hash_input[] = array(
							'breakpoint' => $breakpoint,
							'layout'     => $viewport_container_layout,
						);
					}

					if ( isset( $viewport_style['spacing']['blockGap'] ) ) {
						$container_class_hash_input[] = array(
							'breakpoint' => $breakpoint,
							'blockGap'   => wp_sanitize_block_gap_value( $viewport_style['spacing']['blockGap'] ),
						);
					}
				}

				/*
				 * Generates a unique ID based on all the data required to obtain the
				 * corresponding layout style. Keeps the CSS class names the same
				 * even for different blocks on different places, as long as they have
				 * the same layout definition. Makes the CSS class names stable across
				 * paginations for features like the enhanced pagination of the Query block.
				 */
				$container_class = wp_unique_id_from_values( $container_class_hash_input, 'wp-container-' . sanitize_title( $block['blockName'] ) . '-is-layout-' );

				$style = wp_get_layout_style( ".$container_class", $used_layout, $has_block_gap_support, $gap_value, $should_skip_gap_serialization, $fallback_gap_value, $block_spacing );

				/*
				 * Emit responsive container layout styles using the same $container_class
				 * selector as the base layout so they target the inner block wrapper.
				 */
				foreach ( $responsive_media_queries as $breakpoint => $media_query ) {
					$viewport_style = $replaced_style_attr[ $breakpoint ] ?? null;
					if ( ! is_array( $viewport_style ) ) {
						continue;
					}

					$viewport_container_layout = wp_get_layout_container_values( $viewport_style['layout'] ?? null );
					$has_viewport_layout = ! empty( $viewport_container_layout );
					$has_viewport_block_gap = isset( $viewport_style['spacing']['blockGap'] );

					if ( ! $has_viewport_layout && ! $has_viewport_block_gap ) {
						continue;
					}

					$viewport_gap_value = $has_viewport_block_gap ? wp_sanitize_block_gap_value( $viewport_style['spacing']['blockGap'] ) : $gap_value;

					$viewport_block_spacing = is_array( $viewport_style['spacing'] ?? null ) ? array_replace( is_array( $block_spacing ) ? $block_spacing : array(), $viewport_style['spacing'] ) : $block_spacing;

					$viewport_styles = wp_get_layout_style( ".$container_class", $used_layout, $has_block_gap_support, $viewport_gap_value, $should_skip_gap_serialization, $fallback_gap_value, $viewport_block_spacing, array(
							'rules_group'            => $media_query,
							'viewport_overrides'     => $viewport_container_layout,
							'has_block_gap_override' => $has_viewport_block_gap,
						) );

					if ( ! empty( $viewport_styles ) && ! in_array( $container_class, $class_names, true ) ) {
						$class_names[] = $container_class;
					}
				}

				// Only add container class and enqueue block support styles if unique styles were generated.
				if ( ! empty( $style ) ) {
					$class_names[] = $container_class;
				}
			}

			// Add combined layout and block classname for global styles to hook onto.
			$split_block_name = explode( '/', $block['blockName'] );
			$full_block_name = 'core' === $split_block_name[0] ? end( $split_block_name ) : implode( '-', $split_block_name );
			$class_names[] = 'wp-block-' . $full_block_name . '-' . $layout_classname;

			// Add classes to the outermost HTML tag if necessary.
			if ( ! empty( $outer_class_names ) ) {
				foreach ( $outer_class_names as $outer_class_name ) {
					$processor->add_class( $outer_class_name );
				}
			}

			/**
			 * Attempts to refer to the inner-block wrapping element by its class attribute.
			 * When examining a block's inner content, if a block has inner blocks, then
			 * the first content item will likely be a text (HTML) chunk immediately
			 * preceding the inner blocks. The last HTML tag in that chunk would then be
			 * an opening tag for an element that wraps the inner blocks.
			 * There's no reliable way to associate this wrapper in $block_content because
			 * it may have changed during the rendering pipeline (as inner contents is
			 * provided before rendering) and through previous filters. In many cases,
			 * however, the `class` attribute will be a good-enough identifier, so this
			 * code finds the last tag in that chunk and stores the `class` attribute
			 * so that it can be used later when working through the rendered block output
			 * to identify the wrapping element and add the remaining class names to it.
			 * It's also possible that no inner block wrapper even exists. If that's the
			 * case this code could apply the class names to an invalid element.
			 * Example:
			 *     $block['innerBlocks']  = array( $list_item );
			 *     $block['innerContent'] = array( '<ul class="list-wrapper is-unordered">', null, '</ul>' );
			 *     // After rendering, the initial contents may have been modified by other renderers or filters.
			 *     $block_content = <<<HTML
			 *         <figure>
			 *             <ul class="annotated-list list-wrapper is-unordered">
			 *                 <li>Code</li>
			 *             </ul><figcaption>It's a list!</figcaption>
			 *         </figure>
			 *     HTML;
			 * Although it is possible that the original block-wrapper classes are changed in $block_content
			 * from how they appear in $block['innerContent'], it's likely that the original class attributes
			 * are still present in the wrapper as they are in this example. Frequently, additional classes
			 * will also be present; rarely should classes be removed.
			 * @todo Find a better way to match the first inner block. If it's possible to identify where the
			 *       first inner block starts, then it will be possible to find the last tag before it starts
			 *       and then that tag, if an opening tag, can be solidly identified as a wrapping element.
			 *       Can some unique value or class or ID be added to the inner blocks when they process
			 *       so that they can be extracted here safely without guessing? Can the block rendering function
			 *       return information about where the rendered inner blocks start?
			 * @var string|null
			 */
			$inner_block_wrapper_classes = null;
			$first_chunk = $block['innerContent'][0] ?? null;
			if ( is_string( $first_chunk ) && count( $block['innerContent'] ) > 1 ) {
				$first_chunk_processor = new WP_HTML_Tag_Processor( $first_chunk );
				/*
				 * Use a stack to track open elements as tags are visited. Void elements
				 * (those without a matching closing tag) are excluded so they don't
				 * accumulate on the stack. At the end of the chunk, every element still
				 * on the stack is unclosed — meaning its closing tag lives in a later
				 * innerContent entry alongside the inner blocks, which makes it the
				 * inner-block container. Elements that open and close within this chunk
				 * are siblings that precede the inner blocks and should be ignored.
				 * The last unclosed element with a class attribute is the best candidate
				 * for the inner-block wrapper.
				 */
				$tag_stack = array();
				while ( $first_chunk_processor->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
					if ( $first_chunk_processor->is_tag_closer() ) {
						array_pop( $tag_stack );
					} elseif ( ! WP_HTML_Processor::is_void( $first_chunk_processor->get_tag() ) ) {
						$tag_stack[] = $first_chunk_processor->get_attribute( 'class' );
					}
				}
				foreach ( array_reverse( $tag_stack ) as $class_attribute ) {
					if ( is_string( $class_attribute ) && ! empty( $class_attribute ) ) {
						$inner_block_wrapper_classes = $class_attribute;
						break;
					}
				}
			}

			/*
			 * If necessary, advance to what is likely to be an inner block wrapper tag.
			 *
			 * This advances until it finds the first tag containing the original class
			 * attribute from above. If none is found it will scan to the end of the block
			 * and fail to add any class names.
			 *
			 * If there is no block wrapper it won't advance at all, in which case the
			 * class names will be added to the first and outermost tag of the block.
			 * For cases where this outermost tag is the only tag surrounding inner
			 * blocks then the outer wrapper and inner wrapper are the same.
			 */
			do {
				if ( ! $inner_block_wrapper_classes ) {
					break;
				}

				$class_attribute = $processor->get_attribute( 'class' );
				if ( is_string( $class_attribute ) && str_contains( $class_attribute, $inner_block_wrapper_classes ) ) {
					break;
				}
			} while ( $processor->next_tag() );

			// Add the remaining class names.
			foreach ( $class_names as $class_name ) {
				$processor->add_class( $class_name );
			}

			return $processor->get_updated_html();
		}
	}
}
