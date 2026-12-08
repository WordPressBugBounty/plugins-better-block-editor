<?php
/**
 * Add reverse orientation settings to Row / Stack blocks
 *
 * @package BetterBlockEditor
 */

namespace BetterBlockEditor\Modules\GroupReverseOrientation;

use BetterBlockEditor\Base\ManagableModuleInterface;
use BetterBlockEditor\Base\ModuleBase;
use BetterBlockEditor\Core\FlexLayoutUtils;

defined( 'ABSPATH' ) || exit;

/** Optional reverse-direction controls and their axis-aware CSS. */
final class Module extends ModuleBase implements ManagableModuleInterface {

	const MODULE_IDENTIFIER = 'group-reverse-orientation';
	const ASSETS_BUILD_PATH = 'editor/blocks/group/reverse-orientation/';
	const ATTRIBUTES_GROUP  = 'wpbbeLayout';

	const SETTINGS_ORDER = 350;

	const BLOCK_NAMES = array( 'core/group' );

	/** {@inheritDoc} */
	public static function get_title() {
		return __( 'Reverse Order in Rows and Stacks', 'better-block-editor' );
	}

	/** {@inheritDoc} */
	public static function get_label() {
		return __(
			'Add an option to reverse the display order of blocks within a Row or Stack.',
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
