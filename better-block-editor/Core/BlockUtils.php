<?php
/**
 * Utility class to assist with block-related logic.
 *
 * @package BetterBlockEditor
 */

namespace BetterBlockEditor\Core;

use BetterBlockEditor\Modules\StyleEngine\Module as StyleEngineModule;
use WP_Block_Supports;
use WP_HTML_Tag_Processor;

defined( 'ABSPATH' ) || exit;

class BlockUtils {

	const BLOCK_UNIQUE_CLASSNAME_PREFIX = 'wpbbe-';

	/**
	 * Stands for the selector of the block wrapper
	 */
	const WRAPPER_SELECTOR = '{{WRAPPER}}';

	/**
	 * The devices that have a breakpoint of their own (Desktop is the one above them): device => its key in `style`
	 * and in the responsive attributes. Same pairs as VIEWPORT_STATES in the constants.js of the editor.
	 */
	const VIEWPORT_STATES = array(
		'tablet' => '@tablet',
		'mobile' => '@mobile',
	);

	/**
	 * The name of the Mobile breakpoint used in responsive settings. We need it  sometimes to
	 * update wp core block settings (e.g., overlay menu breakpoint).
	 */
	const BREAKPOINT_MOBILE = 'mobile';

	/**
	 * Generates a unique class name for a block based on its attributes.
	 *
	 * @param array $block The $block->parsed_block, full block, including name and attributes.
	 * @return string A unique class name for the block.
	 */
	static function create_unique_class_id( array $block = array() ): string {
		if ( ! empty( $block ) ) {
			return self::BLOCK_UNIQUE_CLASSNAME_PREFIX . substr( md5( serialize( $block ) ), 0, 8 );
		}
		return wp_unique_prefixed_id( self::BLOCK_UNIQUE_CLASSNAME_PREFIX );
	}

	/**
	 * Retrieves a unique class name from the block content or generates one if not found.
	 *
	 * @param string $block_content The block content.
	 * @param array  $block         The $block->parsed_block, full block, including name and attributes.
	 * @return string A unique class name for the block.
	 */
	static function get_unique_class_id( $block_content, array $block = array() ): string {
		$prefix = self::BLOCK_UNIQUE_CLASSNAME_PREFIX;

		$tags = new WP_HTML_Tag_Processor( $block_content );
		if ( $tags->next_tag() ) {
			foreach ( ( $tags->class_list() ?? array() ) as $class_name ) {
				$prefix_fine = $prefix === substr( $class_name, 0, strlen( $prefix ) );
				$sufix_fine  = preg_match( '/^[a-z0-9]+$/i', substr( $class_name, strlen( $prefix ) ) );
				if ( $prefix_fine && $sufix_fine ) {
					return $class_name;
				}
			}
		}

		return self::create_unique_class_id( $block );
	}

	/**
	 * Appends classes to first tag of block content.
	 *
	 * @param string       $block_content The block content.
	 * @param array|string $content_classes The classes to add.
	 *
	 * @return string The modified block content.
	 */
	static function append_classes( $block_content, $content_classes ) {
		$tag = self::get_tag_to_modify( $block_content );
		if ( empty( $content_classes ) || ! $tag ) {
			return $block_content;
		}

		foreach ( (array) $content_classes as $class_name ) {
			$tag->add_class( $class_name );
		}

		return $tag->get_updated_html();
	}

	static function remove_classes( $block_content, $content_classes ) {
		$tag = self::get_tag_to_modify( $block_content );
		if ( empty( $content_classes ) || ! $tag ) {
			return $block_content;
		}

		foreach ( $content_classes as $class_name ) {
			$tag->remove_class( $class_name );
		}

		return $tag->get_updated_html();
	}

	static function get_tag_to_modify( $block_content ) {
		$p = new WP_HTML_Tag_Processor( $block_content );
		while ( $p->next_tag() ) {
			$tag_name = $p->get_tag();
			if ( $tag_name !== 'STYLE' && $tag_name !== 'SCRIPT' ) {
				return $p;
			}
		}

		return null;
	}

	/**
	 * Sets an attribute on the first tag in the given block content.
	 *
	 * @param string $block_content The HTML content of the block.
	 * @param string $attribute     The attribute name to set.
	 * @param string $value         The value to set for the attribute.
	 *
	 * @return string The modified block content with the updated attribute.
	 */
	static function set_attribute( $block_content, $attribute, $value ) {
		$tag = self::get_tag_to_modify( $block_content );
		if ( ! $tag ) {
			return $block_content;
		}

		$tag->set_attribute( $attribute, $value );

		return $tag->get_updated_html();
	}

	/**
	 * Appends inline CSS styles to the first tag in the given block content.
	 *
	 * @param string $block_content   The HTML content of the block.
	 * @param array  $css_style_rules An associative array of CSS property-value pairs to be added.
	 *
	 * @return string The modified block content with appended inline styles.
	 */
	static function append_inline_styles( $block_content, $css_style_rules ) {
		$tag = self::get_tag_to_modify( $block_content );
		if ( empty( $css_style_rules ) || ! $tag ) {
			return $block_content;
		}

		foreach ( $css_style_rules as $property => $value ) {
			$tag->set_attribute( 'style', $tag->get_attribute( 'style' ) . '; ' . $property . ': ' . $value . ';' );
		}

		return $tag->get_updated_html();
	}

	static function append_inline_css_variables( $block_content, $css_variables ) {
		$tag = self::get_tag_to_modify( $block_content );
		if ( empty( $css_variables ) || ! $tag ) {
			return $block_content;
		}

		$var_string = '';
		foreach ( $css_variables as $name => $value ) {
			$var_string .= $name . ':' . $value . ';';
		}

		$tag->set_attribute( 'style', $tag->get_attribute( 'style' ) . '; ' . $var_string );

		return $tag->get_updated_html();
	}

	static function add_styles_from_css_rules( $css_rules ) {
		if ( ! empty( $css_rules ) ) {
			/*
			 * Add to the style engine store to enqueue and render layout styles.
			 * Return compiled layout styles to retain backwards compatibility.
			 * Since https://github.com/WordPress/gutenberg/pull/42452,
			 * wp_enqueue_block_support_styles is no longer called in this block supports file.
			 */
			return StyleEngineModule::get_stylesheet_from_css_rules(
				StyleEngineModule::preprocess_css_rules( $css_rules ),
				array(
					'context'  => 'core',
					'prettify' => false,
				)
			);
		}

		return '';
	}

	/**
	 * Adds CSS style declarations for a specific media query and selector.
	 * Just a useful wrapper for self::add_styles_from_css_rules().
	 *
	 * @param string $media_query   The media query condition (e.g., '@media screen and (width <= 500px)').
	 * @param string $selector      The CSS selector to which the declarations will apply.
	 * @param array  $css_rules     An associative array of CSS properties and their values.
	 * @return void
	 */
	static function add_style_for_media_query( $media_query, $selector, $css_rules ) {

		if ( empty( $css_rules ) ) {
			return;
		}

		return self::add_styles_from_css_rules(
			array(
				array(
					'selector'     => $media_query,
					'declarations' => array(
						array(
							'selector'     => $selector,
							'declarations' => $css_rules,
						),
					),
				),
			)
		);
	}

	/**
	 * Retrieves the block breakpoints, including any custom breakpoints defined in the block attributes.
	 *
	 * @param array $attributes The block attributes.
	 * @return array The breakpoints array.
	 */
	static function get_block_breakpoints( $attributes ) {
		$breakpoints = wp_get_global_settings( array( 'viewport' ) );

		// Check if custom breakpoints are defined in the attributes.
		if ( ( $attributes['wpbbeCustomBreakpoint'] ?? array() ) ) {
			foreach ( $attributes['wpbbeCustomBreakpoint'] as $key => $value ) {
				// Use custom breakpoint if provided, otherwise fallback to existing breakpoint.
				$breakpoints[ $key ] = $value ? $value : $breakpoints[ $key ];
			}
		}

		return $breakpoints;
	}

	/**
	 * Adds responsive CSS styles to stylesheet for different breakpoints (desktop, tablet, mobile).
	 * We increase the specificity of the selectors for tablet and mobile breakpoints as otherwise css optimizators
	 * might change order and override the intended styles.
	 *
	 * @param string   $selector The CSS selector to which the declarations will apply.
	 * @param array    $attributes The full block attributes object.
	 * @param array    $attributesGroup The block attributesGroup group to be passed to the CSS rules builder.
	 * @param callable $css_rules_builder Callable that accept part of the block attributes (section related to this feature)
	 *                  and returns CSS rules  as an associative array of property => value pairs.
	 * @param bool     $use_desktop_media_query Create separate media query for desktop (width > tablet). Desktop css rules
	 *                 are applied to tablet and mobile breakpoints only when tablet and mobile settings are not provided.
	 *                 The purpose is to  and to be able to ignore desktop-specific styles in other breakpoints.
	 * @return void
	 */
	static function add_responsive_styles(
		$selector,
		$attributes,
		$attributesGroup,
		$css_rules_builder,
		$use_desktop_media_query = false
	) {
		// early return if no attributes are provided
		if ( empty( $attributesGroup ) ) {
			return;
		}

		$breakpoints = self::get_block_breakpoints( $attributes );

		// Check if custom breakpoints are defined in the attributes.
		if ( ( $attributes['wpbbeCustomBreakpoint'] ?? array() ) ) {
			foreach ( $attributes['wpbbeCustomBreakpoint'] as $key => $value ) {
				// Use custom breakpoint if provided, otherwise fallback to existing breakpoint.
				$breakpoints[ $key ] = $value ? $value : $breakpoints[ $key ];
			}
		}

		/** @disregard P1119  (mute false positive intelephense warning) */
		$media_queries = \WP_Theme_JSON::get_viewport_media_queries(
			$breakpoints,
			array( 'include_desktop' => true )
		);

		$desktop_settings = $attributesGroup;
		unset( $desktop_settings['@tablet'], $desktop_settings['@mobile'] );

		if ( $use_desktop_media_query ) {
			$tablet_settings = $attributesGroup['@tablet'] ?? $desktop_settings;
			$mobile_settings = $attributesGroup['@mobile'] ?? $desktop_settings;
			// desktop
			if ( ! empty( $desktop_settings ) && ( $media_queries['@desktop'] ?? false ) ) {
				self::add_style_for_media_query(
					$media_queries['@desktop'],
					$selector,
					$css_rules_builder( $desktop_settings )
				);
			}
		} else {
			$tablet_settings = $attributesGroup['@tablet'] ?? array();
			$mobile_settings = $attributesGroup['@mobile'] ?? array();

			// desktop
			if ( ! empty( $desktop_settings ) && ( $media_queries['@desktop'] ?? false ) ) {
				self::add_styles_from_css_rules(
					array(
						array(
							'selector'     => $selector,
							'declarations' => $css_rules_builder( $desktop_settings ),
						),
					)
				);
			}
		}

		// tablet
		if ( ! empty( $tablet_settings ) && ( $media_queries['@tablet'] ?? false ) ) {
			self::add_style_for_media_query(
				$media_queries['@tablet'],
				'body ' . $selector,
				$css_rules_builder( $tablet_settings )
			);
		}

		// mobile
		if ( ! empty( $mobile_settings ) && ( $media_queries['@mobile'] ?? false ) ) {
			self::add_style_for_media_query(
				$media_queries['@mobile'],
				'html body ' . $selector,
				$css_rules_builder( $mobile_settings )
			);
		}
	}

	/**
	 * Creates a CSS rules builder for add_responsive_styles(): a callable that turns the "attribute key => value"
	 * pairs it gets into CSS declarations, by a settings schema.
	 *
	 * @param array $options Settings schema of one selector: attribute key => array( 'var', 'type', 'attr', ... ).
	 *
	 * @return callable Callable( array $attributes ): array, CSS property => value pairs.
	 */
	public static function create_css_rules_builder( array $options ) {
		return static function ( array $attributes ) use ( $options ) {
			return self::generate_css_variables( $options, self::normalize_attributes_for_css( $options, $attributes ) );
		};
	}

	/**
	 * Adds the responsive styles of the options described by a settings table
	 *
	 * @param array  $settings      Selector => options.
	 * @param string $root_selector The selector of the block wrapper.
	 * @param array  $attributes    The block attributes.
	 *
	 * @return void
	 */
	public static function add_responsive_styles_by_settings( array $settings, $root_selector, array $attributes ) {
		foreach ( self::VIEWPORT_STATES as $breakpoint ) {
			if ( empty( $attributes[ $breakpoint ] ) || ! is_array( $attributes[ $breakpoint ] ) ) {
				unset( $attributes[ $breakpoint ] );
			}
		}

		foreach ( $settings as $selector => $options ) {
			self::add_responsive_styles(
				str_replace( self::WRAPPER_SELECTOR, $root_selector, $selector ),
				$attributes,
				$attributes,
				self::create_css_rules_builder( $options )
			);
		}
	}

	/**
	 * Returns the corresponding CSS flexbox horizontal alignment value based on the given attribute value.
	 *
	 * Maps alignment attribute to their respective CSS flexbox alignment values.
	 * If $reverse_orientation is true, 'left' and 'right' are swapped.
	 *
	 * @param string $attribute_value      The alignment attribute value ('left', 'right', 'center', 'stretch', 'space-between').
	 * @param bool   $reverse_orientation  Whether to reverse the alignment for orientation.
	 *
	 * @return string|null The CSS flexbox alignment value, or null if the attribute value is not recognized.
	 */
	static function get_horizontal_alignment_by_attribute( $attribute_value, $reverse_orientation = false ) {
		// Used with the default, horizontal(row) flex orientation.
		$horizontal_alignment_map = array(
			'left'          => 'flex-start',
			'right'         => 'flex-end',
			'center'        => 'center',
			'stretch'       => 'stretch',
			'space-between' => 'space-between',
		);

		$horizontal_alignment_reverse_map = array_merge(
			$horizontal_alignment_map,
			array(
				'left'  => 'flex-end',
				'right' => 'flex-start',
			)
		);

		return $reverse_orientation
			? $horizontal_alignment_reverse_map[ $attribute_value ]
			: $horizontal_alignment_map[ $attribute_value ];
	}


	/**
	 * Generates an array of wrapper classes for a block.
	 *
	 * @param array $base_classes Initial classes to include.
	 * @return array Final array of wrapper classes.
	 */
	static function append_block_wrapper_classes( array $base_classes ) {
		$wrapper_classes = $base_classes;

		$block_supports = WP_Block_Supports::get_instance();

		if ( method_exists( $block_supports, 'apply_block_supports' ) ) {
			$wrapper_attributes = $block_supports->apply_block_supports();

			if ( isset( $wrapper_attributes['class'] ) && ! empty( $wrapper_attributes['class'] ) ) {
				$wrapper_classes[] = $wrapper_attributes['class'];
			}
		}

		return $wrapper_classes;
	}

	/**
	 * Generate CSS variables based on the settings and attributes.
	 *
	 * @param array $settings The settings to generate CSS variables for.
	 * @param array $attributes The block attributes.
	 * @param array $prefix     Prefix for variable name.
	 *
	 * @return array An associative array of CSS variable definitions.
	 */
	static function generate_css_variables( $settings, $attributes, $prefix = '' ) {
		$vars = array();

		foreach ( $settings as $key => $config ) {
			// Simple direct mapping
			if ( is_string( $config ) ) {
				if ( isset( $attributes[ $key ] ) && $attributes[ $key ] !== '' ) {
					$vars[ $prefix . $config ] = $attributes[ $key ];
				}
				continue;
			}
			// Mapping with 'var' key
			if ( isset( $config['var'] ) && isset( $attributes[ $key ] ) ) {
				$important                        = ! empty( $config['important'] ) ? ' !important' : '';
				$vars[ $prefix . $config['var'] ] = $attributes[ $key ] . $important;
			}
		}
		return $vars;
	}

	/**
	 * Normalize block attributes into CSS-ready values based on a settings schema.
	 *
	 * This function reads attribute values (including nested ones via dot notation),
	 * converts them according to their configured type (e.g. color, spacing, number,
	 * justify, border), and returns a flat array suitable for CSS variable generation.
	 *
	 * The same settings schema is intended to be shared between PHP and JS.
	 *
	 * @param array $settings   Map of attribute keys to normalization configuration.
	 *                          Each item may contain:
	 *                          - 'attr'   (string)  Path to attribute using dot notation.
	 *                          - 'var'    (string)  CSS variable name.
	 *                          - 'type'   (string)  Normalization type (color, spacing, number, justify, border, etc.).
	 *                          - 'unit'   (string)  Optional unit for numeric values.
	 *                          - 'reverse'(bool)    Optional flag for justify alignment.
	 * @param array $attributes Raw block attributes.
	 *
	 * @return array Flat array of normalized CSS values keyed by setting key (and
	 *               additional keys for composite types like border).
	 */
	public static function normalize_attributes_for_css(
		array $settings,
		array $attributes
	): array {
		$result = array();

		foreach ( $settings as $key => $config ) {
			$attr_path = $config['attr'] ?? $key;
			$value     = self::get_attr_by_path( $attributes, $attr_path );

			if ( $value === null ) {
				continue;
			}
			switch ( $config['type'] ) {
				case 'color':
					$value = ColorUtils::color_attribute_to_css( $value );
					break;
				case 'spacing':
					$value = (string) $value;
					break;
				case 'justify':
					$value = self::get_horizontal_alignment_by_attribute(
						$value,
						$config['reverse'] ?? false
					);
					break;
				case 'number':
					$value = isset( $config['unit'] )
						? $value . $config['unit']
						: (string) $value;
					break;
				case 'border':
					// Mutates border array in place
					ColorUtils::patch_border_colors( $attributes, $key );

					$border         = $attributes[ $key ];
					$result[ $key ] = $border;

					foreach ( $border as $border_key => $border_value ) {
						if ( $border_value !== null ) {
							$result[ "{$key}-{$border_key}" ] = $border_value;
						}
					}
					break;
				default:
					$value = (string) $value;
			}
			$result[ $key ] = $value;
		}

		return $result;
	}

	/**
	 * Retrieve a nested attribute value using dot notation.
	 *
	 * @param array  $attributes
	 * @param string $path
	 *
	 * @return array|mixed|null
	 */
	private static function get_attr_by_path( array $attributes, string $path ) {
		$parts = explode( '.', $path );
		$value = $attributes;

		foreach ( $parts as $part ) {
			if ( ! is_array( $value ) || ! array_key_exists( $part, $value ) ) {
				return null;
			}
			$value = $value[ $part ];
		}

		return $value;
	}

	/**
	 * Convert a preset string (e.g., 'var:preset|color|primary')
	 * to a CSS variable format (e.g., 'var(--wp--preset--color--primary)').
	 *
	 * @param string $preset_string The preset string to convert.
	 * @return string The converted CSS variable string.
	 */
	public static function css_preset_to_css_variable( string $preset_string ): string {
		return preg_replace( '/var:preset\|(.+)\|([a-z0-9-]+)/', 'var(--wp--preset--$1--$2)', $preset_string );
	}

	/**
	 * Convert a camelCase string to kebab-case.
	 * Useful for converting JS style definitions to CSS property names.
	 *
	 * @param string $string The camelCase string.
	 * @return string The kebab-case string.
	 */
	public static function camel_case_to_kebab_case( string $string ): string {
		// Replace non-alphanumeric characters with -
		$string = preg_replace( '/[^a-z0-9]+/i', '-', $string );

		// Replace camelCase transitions
		$string = preg_replace( '/([a-z\d])([A-Z])/', '$1-$2', $string );

		return strtolower( trim( $string, '-' ) );
	}
}
