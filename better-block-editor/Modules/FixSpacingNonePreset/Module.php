<?php
/**
 * Fix the spacing for the "None" preset option in the Block Editor.
 *
 * @package BetterBlockEditor
 */

namespace BetterBlockEditor\Modules\FixSpacingNonePreset;

use BetterBlockEditor\Base\ManagableModuleInterface;
use BetterBlockEditor\Base\ModuleBase;

defined( 'ABSPATH' ) || exit;

class Module extends ModuleBase implements ManagableModuleInterface {

	const MODULE_IDENTIFIER = 'fix-spacing-none-preset';
	const ASSETS_BUILD_PATH = 'editor/blocks/__all__/fix-spacing-none-preset/';

	const IS_CORE_MODULE = true;

	public static function get_title() {
		return __( 'Fix Spacing None Preset', 'better-block-editor' );
	}

	public static function get_label() {
		return __( 'Fix the spacing for the "None" preset option.', 'better-block-editor' );
	}
}
