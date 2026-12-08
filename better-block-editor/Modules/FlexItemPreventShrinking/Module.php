<?php
/**
 * Module for prevent shrinking of flex items
 *
 * @package BetterBlockEditor
 */

namespace BetterBlockEditor\Modules\FlexItemPreventShrinking;

use BetterBlockEditor\Base\ManagableModuleInterface;
use BetterBlockEditor\Base\ModuleBase;
use BetterBlockEditor\Core\BlockUtils;
use BetterBlockEditor\Modules\CustomBreakpoint\Module as CustomBreakpointModule;

defined( 'ABSPATH' ) || exit;

/**
 * Responsive Fit-only sizing for flex items.
 */
class Module extends ModuleBase implements ManagableModuleInterface {

	const MODULE_IDENTIFIER = 'block-flex-item-prevent-shrinking';
	const ASSETS_BUILD_PATH = 'editor/blocks/__all__/flex-item-prevent-shrinking/';

	const SETTINGS_ORDER = 500;

	const ATTRIBUTES = 'wpbbeFlexItemPreventShrinking';

	/**
	 * Register rendering hooks.
	 */
	public function setup_hooks() {
		add_filter( 'render_block', array( $this, 'render' ), 20, 3 );
	}

	/**
	 * Apply responsive shrinking rules to a flex item.
	 *
	 * @param string $block_content Rendered block markup.
	 * @param array  $block Parsed block data.
	 * @return string Block markup with the feature classes.
	 */
	public function render( $block_content, $block ) {
		if ( $block_content === '' || ( $block['parentLayout']['type'] ?? null ) !== 'flex' ) {
			return $block_content;
		}

		$attributes          = $block['attrs'] ?? array();
		$responsive_settings = self::get_responsive_settings( $attributes );
		if ( ! array_filter( $responsive_settings ) ) {
			return $block_content;
		}

		$class_id = BlockUtils::get_unique_class_id( $block_content, $block );
		BlockUtils::add_responsive_styles(
			".wpbbe-flex-item-prevent-shrinking.{$class_id}",
			$attributes,
			$responsive_settings,
			static function ( $settings ) {
				return empty( $settings['enabled'] ) ? array() : array(
					'flex-shrink' => '0',
					'max-width'   => '100%',
				);
			},
			true
		);

		return BlockUtils::append_classes( $block_content, array( 'wpbbe-flex-item-prevent-shrinking', $class_id ) );
	}

	/**
	 * Resolve each device independently from Desktop, and apply only in its effective Fit mode.
	 *
	 * @param array $attributes Block attributes.
	 * @return array Settings for the shared responsive CSS builder.
	 */
	private static function get_responsive_settings( array $attributes ): array {
		$settings = $attributes[ self::ATTRIBUTES ] ?? null;
		if ( ! is_array( $settings ) ) {
			return array();
		}

		// Custom breakpoints move viewport styles out of the native style attribute before rendering.
		$style = array_merge(
			$attributes['style'] ?? array(),
			$attributes[ CustomBreakpointModule::BACKUP_STYLE_KEY ] ?? array()
		);

		$base_enabled        = $settings['enabled'] ?? false;
		$base_self_stretch   = $style['layout']['selfStretch'] ?? 'fit';
		$responsive_settings = $base_enabled === true && $base_self_stretch === 'fit' ? array( 'enabled' => true ) : array();

		foreach ( BlockUtils::VIEWPORT_STATES as $breakpoint ) {
			$enabled      = $settings[ $breakpoint ]['enabled'] ?? $base_enabled;
			$self_stretch = $style[ $breakpoint ]['layout']['selfStretch'] ?? $base_self_stretch;

			// Empty groups stop the CSS builder from falling back to Desktop.
			$responsive_settings[ $breakpoint ] = $enabled === true && $self_stretch === 'fit'
				? array( 'enabled' => true )
				: array();
		}

		return $responsive_settings;
	}

	/**
	 * Get the module title.
	 *
	 * @return string
	 */
	public static function get_title() {
		return __( 'Prevent Shrinking', 'better-block-editor' );
	}

	/**
	 * Get the settings description.
	 *
	 * @return string
	 */
	public static function get_label() {
		return __( 'Add responsive Prevent Shrinking settings to blocks with Width / Height set to Fit.', 'better-block-editor' );
	}
}
