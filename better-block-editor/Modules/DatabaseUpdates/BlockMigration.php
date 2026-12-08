<?php
/**
 * Transformation of one parsed block, applied by PostContentMigration.
 *
 * @package BetterBlockEditor
 */

namespace BetterBlockEditor\Modules\DatabaseUpdates;

defined( 'ABSPATH' ) || exit;

abstract class BlockMigration {

	/**
	 * Block names to migrate; empty matches every block.
	 *
	 * @var string[]
	 */
	const BLOCK_NAMES = array();

	/**
	 * Attribute that must be present for the block to be migrated.
	 *
	 * @var string|null
	 */
	const ATTR_NAME = null;

	/**
	 * Attribute that must hold an array (an attribute group) for the block to be migrated.
	 *
	 * @var string|null
	 */
	const ATTR_GROUP_NAME = null;

	/**
	 * Whether migrate() should run on $block. Override to narrow further, calling the parent first.
	 *
	 * @param array $block Parsed block, as produced by parse_blocks().
	 */
	public function applies_to( array $block ): bool {
		if ( empty( $block['blockName'] ) ) {
			return false;
		}

		if ( static::BLOCK_NAMES && ! in_array( $block['blockName'], static::BLOCK_NAMES, true ) ) {
			return false;
		}

		if ( null !== static::ATTR_NAME && ! isset( $block['attrs'][ static::ATTR_NAME ] ) ) {
			return false;
		}

		if ( null !== static::ATTR_GROUP_NAME && ! is_array( $block['attrs'][ static::ATTR_GROUP_NAME ] ?? null ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Return the migrated block. Inner blocks are visited separately; don't recurse.
	 *
	 * @param array $block Parsed block for which applies_to() returned true.
	 */
	abstract public function migrate( array $block ): array;
}
