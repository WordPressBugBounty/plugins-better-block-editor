<?php
/**
 * Temporary workaround for native responsive Row/Stack/Buttons CSS generation.
 * Remove after WP emits row/wrap resets and axis-aware alignment correctly.
 *
 * @package BetterBlockEditor
 */

namespace BetterBlockEditor\Modules\FixFlexResponsiveLayout;

use BetterBlockEditor\Base\ModuleBase;
use BetterBlockEditor\Base\ManagableModuleInterface;
use BetterBlockEditor\Core\BlockUtils;
use BetterBlockEditor\Core\FlexLayoutUtils;

defined( 'ABSPATH' ) || exit;

/** Non-disableable compatibility fix; does not own persisted attributes or UI. */
final class Module extends ModuleBase implements ManagableModuleInterface {

	const MODULE_IDENTIFIER = 'fix-flex-responsive-layout';
	const ASSETS_BUILD_PATH = 'editor/blocks/__all__/fix-flex-responsive-layout/';

	const SETTINGS_ORDER = 100;

	const PARENT_LAYOUT_KEY = '__wpbbeParentFlexLayout';

	public static function get_title() {
		return __( 'Preserve Flex Layout', 'better-block-editor' );
	}

	public static function get_label() {
		return __(
			'Keeps Buttons and Group blocks from losing display: flex when you change their responsive settings.',
			'better-block-editor'
		);
	}

	/** Register render-time layout corrections. */
	public function setup_hooks() {
		add_filter( 'render_block_data', array( $this, 'capture_parent_layout' ), 20, 3 );
		add_filter( 'render_block', array( $this, 'render' ), 30, 2 );
	}

	/**
	 * Capture the immediate parent for child-axis handling.
	 *
	 * @param array          $block Filtered block.
	 * @param array          $source Original block.
	 * @param \WP_Block|null $parent_block Parent instance.
	 * @return array
	 */
	public function capture_parent_layout( $block, $source, $parent_block ) {
		if ( $parent_block && in_array( $parent_block->name, FlexLayoutUtils::SUPPORTED_FLEX_BLOCKS, true ) ) {
			$attributes = FlexLayoutUtils::restore_attributes( $parent_block->parsed_block['attrs'] ?? array() );
			if ( ( $attributes['layout']['type'] ?? '' ) === 'flex' || $parent_block->name === 'core/buttons' ) {
				// Render-only metadata, outside attrs: never persisted in post content.
				$block[ self::PARENT_LAYOUT_KEY ] = $attributes;
			}
		}
		return $block;
	}

	/**
	 * Correct container layout and inherited child basis for responsive states.
	 *
	 * @param string $content Rendered markup.
	 * @param array  $block Parsed block.
	 * @return string
	 */
	public function render( $content, $block ) {
		$content = FlexLayoutUtils::render( $content, $block );
		$parent  = $block[ self::PARENT_LAYOUT_KEY ] ?? null;
		if ( ! $parent ) {
			return $content;
		}
		$attributes    = FlexLayoutUtils::restore_attributes( $block['attrs'] ?? array() );
		$child_queries = FlexLayoutUtils::media_queries( $attributes );
		$class_id      = null;
		foreach ( FlexLayoutUtils::media_queries( $parent ) as $state => $query ) {
			if ( ! FlexLayoutUtils::needs_child_basis_reset( $parent, $state ) ) {
				continue;
			}
			$class_id = $class_id ?? BlockUtils::get_unique_class_id( $content, $block );
			BlockUtils::add_style_for_media_query(
				FlexLayoutUtils::child_reset_query( $query, $child_queries, $attributes ),
				str_repeat( '.' . $class_id, 3 ),
				array( 'flex-basis' => 'auto !important' )
			);
		}
		return $class_id ? BlockUtils::append_classes( $content, $class_id ) : $content;
	}
}
