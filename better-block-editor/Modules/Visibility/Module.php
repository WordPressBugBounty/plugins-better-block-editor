<?php
/**
 * Adds responsive visibility settings to all blocks.
 * Standard approach with ResponsiveBlockModuleBase can not be used here
 * as visibility='hidden' must work even without any responsive settings
 *
 * @package BetterBlockEditor
 */

namespace BetterBlockEditor\Modules\Visibility;

use BetterBlockEditor\Base\ManagableModuleInterface;
use BetterBlockEditor\Base\ModuleBase;
use BetterBlockEditor\Core\BlockUtils;
use BetterBlockEditor\Plugin;
use WP_Theme_JSON;

defined( 'ABSPATH' ) || exit;

class Module extends ModuleBase implements ManagableModuleInterface {

	const MODULE_IDENTIFIER        = 'block-responsive-visibility';
	const ASSETS_BUILD_PATH        = 'editor/blocks/__all__/visibility/';
	const PLUGIN_ASSETS_BUILD_PATH = 'editor/plugins/visibility/';

	const SETTINGS_ORDER = 990;

	const ATTRIBUTES = 'wpbbeResponsiveVisibility';

	const DEVICE_DESKTOP = 'desktop';

	public function process_assets(): void {
		parent::process_assets();

		// in asset bundle mode plugin assets are already registered
		if ( Plugin::instance()->is_asset_bundle_mode() ) {
			return;
		}

		$asset_file = require WPBBE_DIST . $this::PLUGIN_ASSETS_BUILD_PATH . 'editor.asset.php';
		wp_register_script(
			$this->build_script_handle( 'editor-plugin' ),
			WPBBE_URL_DIST . $this::PLUGIN_ASSETS_BUILD_PATH . $this::EDITOR_ASSET_KEY . '.js',
			$asset_file['dependencies'],
			$asset_file['version'],
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);

		if ( file_exists( WPBBE_DIST . $this::PLUGIN_ASSETS_BUILD_PATH . $this::EDITOR_ASSET_KEY . '.css' ) ) {
			wp_register_style(
				$this->build_style_handle( 'editor-plugin' ),
				WPBBE_URL_DIST . $this::PLUGIN_ASSETS_BUILD_PATH . $this::EDITOR_ASSET_KEY . '.css',
				array(),
				$asset_file['version']
			);
		}

		add_action(
			'enqueue_block_editor_assets',
			function () {
				$this->enqueue_assets( 'editor-plugin' );
			}
		);
	}

	public function setup_hooks(): void {
		add_filter( 'render_block', array( $this, 'render' ), 20, 2 );
	}

	public function render( $block_content, $block ) {
		$attributes = isset( $block['attrs'] ) ? $block['attrs'] : null;

		if ( ! isset( $attributes[ self::ATTRIBUTES ] ) || $block_content === '' ) {
			return $block_content;
		}

		$hidden_devices = self::get_hidden_devices( $attributes );

		// Visible on all the devices: nothing to apply.
		if ( empty( $hidden_devices ) ) {
			return $block_content;
		}

		$class_id = BlockUtils::get_unique_class_id( $block_content, $block );

		// The class is needed only if there is a rule for it.
		if ( $this->add_styles( $attributes, $hidden_devices, $class_id ) ) {
			$block_content = BlockUtils::append_classes( $block_content, $class_id );
		}

		return $block_content;
	}

	/**
	 * The devices the block is hidden on. Desktop is the base: Tablet and Mobile override it each on its own (as the
	 * native responsive styles do), and a device with no visibility of its own takes the one of Desktop.
	 *
	 * @param array $attributes The block attributes.
	 *
	 * @return string[] Device names: 'desktop', 'tablet', 'mobile'.
	 */
	private static function get_hidden_devices( array $attributes ): array {
		$value = $attributes[ self::ATTRIBUTES ] ?? null;
		if ( ! is_array( $value ) ) {
			return array();
		}

		$desktop_hidden = 'hidden' === ( $value['visibility'] ?? null );
		$hidden         = $desktop_hidden ? array( self::DEVICE_DESKTOP ) : array();

		foreach ( BlockUtils::VIEWPORT_STATES as $device => $key ) {
			$own = is_array( $value[ $key ] ?? null ) ? ( $value[ $key ]['visibility'] ?? null ) : null;

			if ( 'hidden' === $own || ( 'visible' !== $own && $desktop_hidden ) ) {
				$hidden[] = $device;
			}
		}

		return $hidden;
	}

	/**
	 * Hides the block on the devices, at the breakpoints of the block (the site's, or its custom ones).
	 *
	 * @param array    $attributes     The block attributes.
	 * @param string[] $hidden_devices The devices to hide the block on.
	 * @param string   $class_id       Unique class of the block.
	 *
	 * @return bool Whether there is a rule that hides the block (a device may have no range).
	 */
	private function add_styles( $attributes, $hidden_devices, $class_id ): bool {
		$media_queries = WP_Theme_JSON::get_viewport_media_queries(
			BlockUtils::get_block_breakpoints( $attributes ),
			array( 'include_desktop' => true )
		);

		$has_rules = false;

		foreach ( $hidden_devices as $device ) {
			$media_query = $media_queries[ '@' . $device ] ?? null;
			if ( ! $media_query ) {
				continue;
			}

			BlockUtils::add_style_for_media_query(
				$media_query,
				".{$class_id}.{$class_id}",
				array( 'display' => 'none !important' )
			);
			$has_rules = true;
		}

		return $has_rules;
	}

	public static function get_title() {
		return __( 'Blocks Visibility', 'better-block-editor' );
	}

	public static function get_label() {
		return __( 'Add Responsive Visibility Settings to all blocks.', 'better-block-editor' );
	}
}
