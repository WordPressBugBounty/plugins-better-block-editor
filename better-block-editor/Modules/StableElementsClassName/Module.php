<?php
/**
 * Stable class names for the elements block support
 *
 * @package BetterBlockEditor
 */

namespace BetterBlockEditor\Modules\StableElementsClassName;

use BetterBlockEditor\Base\ModuleBase;
use WP_Style_Engine_CSS_Rules_Store;

defined( 'ABSPATH' ) || exit;

/**
 * Makes the class names of the elements block support (`wp-elements-*`) the same on every page.
 *
 * Core numbers them with a per-request counter, so after a client-side navigation (Interactivity API router) the markup
 * outside of the Query Loop region keeps classes that no longer match the new stylesheet. The class is renamed to
 * `wp-elements-<hash of the block>[-q<queryId>-]<counter>`: the hash keeps it stable, the counter (per hash and Query
 * Loop) keeps identical blocks unique, so the rules of nested blocks stay in the order of rendering.
 */
class Module extends ModuleBase {

	const MODULE_IDENTIFIER = 'core-stable-elements-class-name';

	const IS_CORE_MODULE = true;

	const CLASS_PREFIX = 'wp-elements-';

	const STYLE_STORE = 'block-supports';

	/**
	 * Sanitized `queryId` of the Query blocks being rendered, the innermost one is the last.
	 *
	 * @var string[]
	 */
	private $query_scope_stack = array();

	/**
	 * The module needs the style engine store core keeps the block supports rules in.
	 *
	 * @return bool
	 */
	public static function is_active() {
		return class_exists( 'WP_Style_Engine_CSS_Rules_Store' );
	}

	/**
	 * Hooks into the rendering of the blocks.
	 *
	 * @return void
	 */
	public function setup_hooks() {
		// Core generates the class and its rules in render_block_data with priority 10, run right after it.
		add_filter( 'render_block_data', array( $this, 'process_block_data' ), 11, 2 );
		// As core does for its own Query block stack, leave the scope in the filter of the Query block itself.
		add_filter( 'render_block_core/query', array( $this, 'leave_query_scope' ), 10, 2 );
	}

	/**
	 * Renames the counter based class core has just added to the block (and its rules in the style engine store), then
	 * enters the scope of the block if it is a Query block.
	 *
	 * @param array $parsed_block The block being rendered.
	 * @param array $source_block An un-modified copy of $parsed_block.
	 *
	 * @return array
	 */
	public function process_block_data( $parsed_block, $source_block ) {
		if ( ! is_array( $parsed_block ) ) {
			return $parsed_block;
		}

		$parsed_block = $this->stabilize_class_name( $parsed_block, $source_block );

		// The Query block's own class (if any) is not scoped, its content is.
		if ( 'core/query' === ( $parsed_block['blockName'] ?? null ) ) {
			$this->enter_query_scope( $parsed_block );
		}

		return $parsed_block;
	}

	/**
	 * Leaves the scope of a Query block once it is rendered. Every Query block that entered it gets here: nothing in
	 * WP_Block::render() returns between render_block_data and the render_block_{name} filter. A Query block that was
	 * rendered without render_block_data (so it did not enter) must not leave the scope of another one, hence the check.
	 *
	 * @param string $block_content The rendered block.
	 * @param array  $block         The block.
	 *
	 * @return string
	 */
	public function leave_query_scope( $block_content, $block = array() ) {
		if ( ! empty( $this->query_scope_stack ) && end( $this->query_scope_stack ) === self::get_query_token( $block ) ) {
			array_pop( $this->query_scope_stack );
		}

		return $block_content;
	}

	/**
	 * Enters the scope of a Query block: the blocks rendered from now on, until it is left, are counted for this block.
	 *
	 * @param array $parsed_block The Query block.
	 */
	private function enter_query_scope( array $parsed_block ) {
		$this->query_scope_stack[] = self::get_query_token( $parsed_block );
	}

	/**
	 * The id of a Query block as it is used in a class name. It comes from the post content and ends up in a class name
	 * and in CSS selectors (printed as they are by the style engine), so it is sanitized, in the only place it enters.
	 *
	 * @param mixed $block The Query block.
	 *
	 * @return string
	 */
	private static function get_query_token( $block ) {
		$query_id = is_array( $block ) ? ( $block['attrs']['queryId'] ?? '' ) : '';

		return is_scalar( $query_id ) ? sanitize_html_class( (string) $query_id ) : '';
	}

	/**
	 * The id of the innermost Query block being rendered that has one, empty string outside of Query blocks.
	 *
	 * @return string
	 */
	private function get_query_scope() {
		for ( $i = count( $this->query_scope_stack ) - 1; $i >= 0; $i-- ) {
			if ( '' !== $this->query_scope_stack[ $i ] ) {
				return $this->query_scope_stack[ $i ];
			}
		}

		return '';
	}

	/**
	 * Replaces the counter based class core has added to the block, and its rules in the style engine store, with the stable one.
	 *
	 * @param array $parsed_block The block being rendered, core has processed it.
	 * @param mixed $source_block An un-modified copy of $parsed_block.
	 *
	 * @return array
	 */
	private function stabilize_class_name( array $parsed_block, $source_block ) {
		$class_name = $parsed_block['attrs']['className'] ?? null;
		if ( ! is_string( $class_name ) || ! str_contains( $class_name, self::CLASS_PREFIX ) ) {
			return $parsed_block;
		}

		$source_class_name = is_array( $source_block ) ? ( $source_block['attrs']['className'] ?? '' ) : '';
		$counter_class     = self::find_counter_class( $class_name, $source_class_name );
		if ( null === $counter_class ) {
			return $parsed_block;
		}

		$store = WP_Style_Engine_CSS_Rules_Store::get_store( self::STYLE_STORE );

		// Class in a selector list, ends with a non-class character: `.wp-elements-2` is not `.wp-elements-28`.
		$selector_pattern = '/\.' . preg_quote( $counter_class, '/' ) . '(?![\w-])/';

		$block_rules = array();
		foreach ( $store->get_all_rules() as $key => $rule ) {
			if ( preg_match( $selector_pattern, $rule->get_selector() ) ) {
				$block_rules[ $key ] = $rule;
			}
		}

		if ( empty( $block_rules ) ) {
			return $parsed_block;
		}

		$scope = $this->get_query_scope();

		// The value is only hashed here, it is never unserialized.
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
		$hash         = md5( serialize( $source_block ) );
		$stable_class = wp_unique_prefixed_id( self::CLASS_PREFIX . $hash . ( '' !== $scope ? '-q' . $scope . '-' : '' ) );

		/*
		 * The rules of this block are the last in the store, moving them to the end keeps their order, which matters
		 * for the rules of nested blocks (a descendant's rule must come after the ancestor's one).
		 */
		foreach ( $block_rules as $key => $rule ) {
			$store->remove_rule( $key );

			$new_rule = $store->add_rule(
				preg_replace( $selector_pattern, '.' . $stable_class, $rule->get_selector() ),
				$rule->get_rules_group()
			);

			if ( $new_rule ) {
				$new_rule->add_declarations( $rule->get_declarations() );
			}
		}

		$parsed_block['attrs']['className'] = preg_replace(
			'/(?<!\S)' . preg_quote( $counter_class, '/' ) . '(?!\S)/',
			$stable_class,
			$class_name,
			1
		);

		return $parsed_block;
	}

	/**
	 * Finds the class core has added to the block: the one that looks like `wp-elements-12` and is not in the source classes.
	 *
	 * @param string $class_name        The block's classes after core has processed it.
	 * @param mixed  $source_class_name The block's classes as they are in the content.
	 *
	 * @return string|null
	 */
	private static function find_counter_class( $class_name, $source_class_name ) {
		$source_classes = is_string( $source_class_name )
			? array_flip( preg_split( '/\s+/', $source_class_name, -1, PREG_SPLIT_NO_EMPTY ) )
			: array();

		foreach ( preg_split( '/\s+/', $class_name, -1, PREG_SPLIT_NO_EMPTY ) as $class ) {
			// Digits only: is_numeric() would also take `1.5`, `1e3` or `-1`. The (string) is for PHP < 8, where substr() can return false.
			if (
				0 === strpos( $class, self::CLASS_PREFIX ) &&
				ctype_digit( (string) substr( $class, strlen( self::CLASS_PREFIX ) ) ) &&
				! isset( $source_classes[ $class ] )
			) {
				return $class;
			}
		}

		return null;
	}
}
