<?php
/**
 * Add reverse orientation settings to Buttons blocks
 *
 * @package BetterBlockEditor
 */

namespace BetterBlockEditor\Modules\ButtonsReverseOrientation;

use BetterBlockEditor\Base\ManagableModuleInterface;
use BetterBlockEditor\Base\ModuleBase;
use BetterBlockEditor\Core\FlexLayoutUtils;

defined( 'ABSPATH' ) || exit;

/** Optional reverse-direction controls and their axis-aware CSS. */
final class Module extends ModuleBase implements ManagableModuleInterface {

	const MODULE_IDENTIFIER = 'buttons-reverse-orientation';
	const ASSETS_BUILD_PATH = 'editor/blocks/buttons/reverse-orientation/';
	const ATTRIBUTES_GROUP  = 'wpbbeLayout';

	const SETTINGS_ORDER = 350;

	const BLOCK_NAMES = array( 'core/buttons' );

	/** {@inheritDoc} */
	public static function get_title() {
		return __( 'Reverse Button Order', 'better-block-editor' );
	}

	/** {@inheritDoc} */
	public static function get_label() {
		return __(
			'Add an option to reverse the display order of buttons within a Buttons block.',
			'better-block-editor'
		);
	}

	/** Register the reverse-only renderer independently of the native workaround. */
	public function setup_hooks() {
		add_filter( 'render_block', array( $this, 'render' ), 20, 3 );
	}

	/**
	 * Render reverse direction and alignment corrections.
	 *
	 * @param string    $block_content Rendered markup.
	 * @param array     $block Parsed block.
	 * @param \WP_Block $wp_block_instance Block instance.
	 * @return string
	 */
	public function render( $block_content, $block, $wp_block_instance ) {
		return FlexLayoutUtils::render( $block_content, $block, true );
	}
}
