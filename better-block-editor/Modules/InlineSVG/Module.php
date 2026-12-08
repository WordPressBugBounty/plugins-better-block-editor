<?php
/**
 * Module for Inline SVG block.
 *
 * @package BetterBlockEditor
 */

namespace BetterBlockEditor\Modules\InlineSVG;

use BetterBlockEditor\Core\BlockUtils;
use BetterBlockEditor\Plugin;
use BetterBlockEditor\Base\ModuleBase;

defined( 'ABSPATH' ) || exit;

class Module extends ModuleBase {

	const MODULE_IDENTIFIER  = 'inline-svg';
	const UPLOAD_SVG_FEATURE = 'upload-svg';

	const CSS_VAR_SETTINGS = array(
		BlockUtils::WRAPPER_SELECTOR . ' .svg-wrapper' => array(
			'imageWidth'      => array(
				'var'  => '--svg-width',
				'type' => 'custom',
			),
			'backgroundColor' => array(
				'var'  => 'background-color',
				'type' => 'color',
			),
			'borderColor'     => array(
				'var'        => 'border-color',
				'type'       => 'color',
				'classnames' => array( 'has-border-color' ),
			),
		),
		BlockUtils::WRAPPER_SELECTOR . ' svg'          => array(
			'color'       => array(
				'var'  => 'color',
				'type' => 'color',
			),
			'colorStroke' => array(
				'attr' => 'color',
				'var'  => 'stroke',
				'type' => 'color',
			),
			'fillColor'   => array(
				'var'  => 'fill',
				'type' => 'color',
			),
		),
		BlockUtils::WRAPPER_SELECTOR . ':not(.nsDisabled) .svg-wrapper:hover' => array(
			'hoverBackgroundColor' => array(
				'var'       => 'background-color',
				'type'      => 'color',
				'important' => true,
			),
			'hoverBorderColor'     => array(
				'var'        => 'border-color',
				'type'       => 'color',
				'classnames' => array( 'has-border-color' ),
				'important'  => true,
			),
		),
		BlockUtils::WRAPPER_SELECTOR . ':not(.nsDisabled) .svg-wrapper:hover svg' => array(
			'hoverColor'       => array(
				'var'       => 'color',
				'type'      => 'color',
				'important' => true,
			),
			'hoverColorStroke' => array(
				'attr'      => 'hoverColor',
				'var'       => 'stroke',
				'type'      => 'color',
				'important' => true,
			),
			'hoverFillColor'   => array(
				'var'       => 'fill',
				'type'      => 'color',
				'important' => true,
			),
		),
	);

	/**
	 * Registers the hooks of the module.
	 */
	public function setup_hooks() {
		add_filter( 'wpbbe_script_data', array( $this, 'add_script_data' ) );
	}

	/**
	 * Shares the settings table with the editor, so PHP stays the single source of truth.
	 *
	 * @param array $data Global editor script data (window.WPBBE_DATA).
	 *
	 * @return array
	 */
	public function add_script_data( $data ) {
		$data[ self::MODULE_IDENTIFIER ] = array(
			'cssVarSettings' => self::CSS_VAR_SETTINGS,
		);

		return $data;
	}

	public function init() {
		if ( ! Plugin::instance()->is_feature_active( self::UPLOAD_SVG_FEATURE ) ) {
			return;
		}
		register_block_type(
			WPBBE_BLOCKS_DIR . 'svg-inline',
			array(
				'render_callback' => array( $this, 'render' ),
			)
		);
	}

	public static function get_title() {
		return __( 'SVG Icon', 'better-block-editor' );
	}

	public static function get_label() {
		return __( 'Allow to upload and display an SVG icon', 'better-block-editor' );
	}

	public function render( $attributes, $content, $block ) {
		$renderer = new InlineSVGRenderer();
		$class_id = BlockUtils::create_unique_class_id( $block->parsed_block );

		return $renderer->render( $attributes, array(), '', $class_id );
	}
}
