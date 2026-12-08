<?php
/**
 * A single unit of database update work.
 *
 * @package BetterBlockEditor
 */

namespace BetterBlockEditor\Modules\DatabaseUpdates;

defined( 'ABSPATH' ) || exit;

/**
 * Migrations must be idempotent: running one again over already migrated data
 * must leave the data unchanged (The7 runs some of the same migrations).
 */
interface MigrationInterface {

	/**
	 * Do one bounded chunk of work.
	 *
	 * @param mixed $cursor Null on the first call, otherwise the value returned by the previous call.
	 *
	 * @return mixed Null when the migration is complete, otherwise a cursor to resume from.
	 *               The cursor is persisted between requests, so it must be serializable.
	 */
	public function run( $cursor );
}
