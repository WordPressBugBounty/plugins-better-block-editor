<?php
/**
 * Renders the SVG icon block.
 *
 * @package BetterBlockEditor
 */

namespace BetterBlockEditor\Modules\InlineSVG;

use BetterBlockEditor\Core\BlockUtils;
use BetterBlockEditor\Modules\StyleEngine\Module as StyleEngineModule;

defined( 'ABSPATH' ) || exit;

class InlineSVGRenderer {
	/**
	 * Renders the SVG icon block.
	 *
	 * @param array  $attributes The block attributes.
	 * @param array  $custom_classes Custom classes to be added to the block.
	 * @param string $fallback_content Fallback SVG content.
	 * @param string $class_id Optional wrapper class id.
	 *
	 * @return string The rendered SVG icon block.
	 */
	public function render( $attributes, $custom_classes = array(), $fallback_content = '', $class_id = '' ) {
		if ( empty( $fallback_content ) ) {
			$image_id = $attributes['imageID'] ?? 0;

			if ( 'image/svg+xml' !== get_post_mime_type( $image_id ) ) {
				return '';
			}
			$image    = get_attached_file( $image_id );
			$contents = file_get_contents( $image );
		} else {
			$contents = $fallback_content;
		}
		if ( empty( $contents ) ) {
			return '';
		}

		$href          = $attributes['href'] ?? '';
		$aria_label    = $attributes['ariaLabel'] ?? '';
		$is_button     = in_array( 'nsArrow', $custom_classes, true );
		$is_decorative = ! $is_button && empty( $href ) && empty( $aria_label );

		$contents = $this->prepare_svg_accessibility( $contents, $is_decorative );

		if ( empty( $class_id ) ) {
			$class_id = BlockUtils::create_unique_class_id();
		}

		$base_classes    = array_merge( array( 'wpbbe-svg-icon', $class_id ), $custom_classes );
		$wrapper_classes = BlockUtils::append_block_wrapper_classes( $base_classes );

		$style = $attributes['style'] ?? array();

		$wrapper_style = array();
		$inner_style   = $style;

		// Move margin to wrapper
		if ( isset( $style['spacing']['margin'] ) ) {
			$wrapper_style['spacing']['margin'] = $style['spacing']['margin'];

			unset( $inner_style['spacing']['margin'] );
		}

		$options = array(
			'context'  => 'core',
			'prettify' => false,
			'selector' => ".{$class_id}.{$class_id}",
		);
		//add styles for wrapper.
		StyleEngineModule::get_styles( $wrapper_style, $options );
		$options['selector'] = ".{$class_id} .svg-wrapper";
		//add styles for inner element.
		StyleEngineModule::get_styles( $inner_style, $options );

		// Alignment is not responsive.
		$alignment = $attributes['alignment'] ?? '';
		if ( ! empty( $alignment ) ) {
			BlockUtils::add_styles_from_css_rules(
				array(
					array(
						'selector'     => ".{$class_id}",
						'declarations' => array( '--svg-alignment' => $alignment ),
					),
				)
			);
		}

		BlockUtils::add_responsive_styles_by_settings( Module::CSS_VAR_SETTINGS, ".{$class_id}", $attributes );
		$wrapper_classes = array_merge( $wrapper_classes, $this->get_responsive_classnames( $attributes ) );

		$extra_attr = '';

		if ( ! empty( $svg_wrapper_css ) ) {
			$extra_attr .= ' style="' . esc_attr( $svg_wrapper_css ) . '"';
		}


		$output = '<div class="' . esc_attr( implode( ' ', $wrapper_classes ) ) . '">';
		if ( ! empty( $href ) ) {

			$link_target = $attributes['linkTarget'] ?? '';
			$link_rel    = $attributes['rel'] ?? '';

			// Fallback accessible label if not provided
			if ( empty( $aria_label ) ) {
				$aria_label = __( 'Linked icon', 'better-block-editor' );
			}

			$output .= '<a href="' . esc_url( $href ) . '" '
			           . 'class="svg-wrapper svg-link" '
			           . 'aria-label="' . esc_attr( $aria_label ) . '" '
			           . ( ! empty( $link_target ) ? 'target="' . esc_attr( $link_target ) . '" ' : '' )
			           . ( ! empty( $link_rel ) ? 'rel="' . esc_attr( $link_rel ) . '" ' : '' )
			           . $extra_attr
			           . '>'
			           . $contents
			           . '</a>';
		} else {
			$tag = 'div';
			if ($is_button) {
				$tag = 'button';
					$extra_attr .= '  type="button"';
					if ( in_array( 'nsLeftArrow', $custom_classes, true ) ) {
						$extra_attr .= ' aria-label="' . esc_attr__( 'Previous', 'better-block-editor' ) . '"';
					} elseif ( in_array( 'nsRightArrow', $custom_classes, true ) ) {
						$extra_attr .= ' aria-label="' . esc_attr__( 'Next', 'better-block-editor' ) . '"';
					}
			}
			$output .= '<' . $tag . ' class="svg-wrapper"' . $extra_attr . '>' . $contents . '</' . $tag . '>';
		}

		$output .= '</div>';

		return $output;
	}

	/**
	 * Inject accessibility attributes into inline SVG.
	 *
	 * @param string $svg          Raw SVG markup.
	 * @param bool   $decorative   Whether the SVG is decorative.
	 * @return string Modified SVG.
	 */
	private function prepare_svg_accessibility( $svg, $decorative = true ) {

		if ( empty( $svg ) ) {
			return '';
		}

		// Remove existing aria-hidden or focusable to avoid duplication.
		$svg = preg_replace( '/\saria-hidden="[^"]*"/i', '', $svg );
		$svg = preg_replace( '/\sfocusable="[^"]*"/i', '', $svg );

		$attributes = ' focusable="false"';

		if ( $decorative ) {
			$attributes = ' aria-hidden="true" focusable="false"';
		}
		// Inject attributes into first <svg ...> occurrence.
		$svg = preg_replace(
			'/<svg\b/',
			'<svg' . $attributes,
			$svg,
			1
		);

		return $svg;
	}

	/**
	 * Wrapper classes the responsive options need: those of every option that has a value at any breakpoint.
	 *
	 * @param array $attributes The block attributes, the overrides of the breakpoints are in '@tablet' / '@mobile'.
	 *
	 * @return string[]
	 */
	private function get_responsive_classnames( array $attributes ) {
		$classnames = array();

		foreach ( Module::CSS_VAR_SETTINGS as $options ) {
			foreach ( $options as $key => $option ) {
				if ( empty( $option['classnames'] ) ) {
					continue;
				}

				$attribute = $option['attr'] ?? $key;
				foreach ( array( $attributes, $attributes['@tablet'] ?? array(), $attributes['@mobile'] ?? array() ) as $values ) {
					if ( ! empty( $values[ $attribute ] ) && is_string( $values[ $attribute ] ) ) {
						$classnames = array_merge( $classnames, $option['classnames'] );
						break;
					}
				}
			}
		}

		return array_unique( $classnames );
	}
}
