<?php
/**
 * Applies block migrations to the content of every post that holds blocks.
 *
 * @package BetterBlockEditor
 */

namespace BetterBlockEditor\Modules\DatabaseUpdates;

defined( 'ABSPATH' ) || exit;

final class PostContentMigration implements MigrationInterface {

	const BATCH_SIZE = 100;

	/**
	 * Times a post saved during its migration is re-read and migrated again before giving up.
	 */
	const WRITE_ATTEMPTS = 3;

	/** @var BlockMigration[] */
	private $block_migrations;

	/** @var int */
	private $batch_size;

	/**
	 * @param BlockMigration[] $block_migrations Applied in order, each over the whole block tree.
	 * @param int              $batch_size       Posts per run() call.
	 */
	public function __construct( array $block_migrations, int $batch_size = self::BATCH_SIZE ) {
		$this->block_migrations = $block_migrations;
		$this->batch_size       = $batch_size;
	}

	/**
	 * Migrate the next batch of posts.
	 *
	 * @param int|null $cursor ID of the last post processed. Walking by ID rather than
	 *                         by offset keeps posts added or deleted mid-run from being skipped.
	 */
	public function run( $cursor ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- batch scan of raw content; caching would only waste memory.
		$posts = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_content FROM {$wpdb->posts}
				WHERE ID > %d AND post_type NOT IN ('attachment', 'revision') AND post_content <> ''
				ORDER BY ID ASC LIMIT %d",
				(int) $cursor,
				$this->batch_size
			)
		);

		if ( $wpdb->last_error ) {
			/* translators: %s: database error */
			throw new \RuntimeException( esc_html( sprintf( __( 'Could not read posts: %s', 'better-block-editor' ), $wpdb->last_error ) ) );
		}

		foreach ( $posts as $post ) {
			$this->migrate_post( (int) $post->ID, $post->post_content );
		}

		if ( count( $posts ) < $this->batch_size ) {
			return null;
		}

		return (int) end( $posts )->ID;
	}

	/**
	 * Written directly: no revisions, no modified date bump, no save hooks and no kses,
	 * which would strip markup when this runs from cron without a user. The write only
	 * replaces the exact content that was migrated, so a save made meanwhile is never
	 * overwritten: the post is re-read and migrated again instead.
	 */
	private function migrate_post( int $post_id, string $content ): void {
		global $wpdb;

		// Compare hashes rather than the content itself, which would double the size of the query.
		$charset = preg_replace( '/[^a-z0-9_]/i', '', (string) $wpdb->charset );
		$column  = $charset ? "CONVERT( post_content USING {$charset} )" : 'post_content';

		for ( $attempt = 1; ; ++$attempt ) {
			$migrated = $this->migrate_content( $content );
			if ( $migrated === $content ) {
				return;
			}

			// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- see above; sanitized charset name.
			$updated = $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$wpdb->posts} SET post_content = %s WHERE ID = %d AND MD5( {$column} ) = %s",
					$migrated,
					$post_id,
					md5( $content )
				)
			);
			// phpcs:enable
			if ( false === $updated ) {
				/* translators: 1: post ID, 2: database error */
				throw new \RuntimeException( esc_html( sprintf( __( 'Could not update post %1$d: %2$s', 'better-block-editor' ), $post_id, $wpdb->last_error ) ) );
			}
			if ( $updated ) {
				clean_post_cache( $post_id );
				return;
			}
			if ( $attempt >= self::WRITE_ATTEMPTS ) {
				/* translators: %d: post ID */
				throw new \RuntimeException( esc_html( sprintf( __( 'Post %d kept changing while being migrated.', 'better-block-editor' ), $post_id ) ) );
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the fresh row, not a cached copy.
			$content = $wpdb->get_var( $wpdb->prepare( "SELECT post_content FROM {$wpdb->posts} WHERE ID = %d", $post_id ) );
			if ( $wpdb->last_error ) {
				/* translators: 1: post ID, 2: database error */
				throw new \RuntimeException( esc_html( sprintf( __( 'Could not read post %1$d: %2$s', 'better-block-editor' ), $post_id, $wpdb->last_error ) ) );
			}
			if ( null === $content ) {
				return; // Deleted meanwhile.
			}
		}
	}

	/**
	 * Unchanged content is returned as is: re-serializing it could reformat untouched markup.
	 */
	private function migrate_content( string $content ): string {
		if ( ! has_blocks( $content ) ) {
			return $content;
		}

		$blocks = parse_blocks( $content );
		$before = $blocks;

		foreach ( $this->block_migrations as $migration ) {
			$blocks = $this->migrate_blocks( $blocks, $migration );
		}

		return $blocks === $before ? $content : serialize_blocks( $blocks );
	}

	private function migrate_blocks( array $blocks, BlockMigration $migration ): array {
		foreach ( $blocks as &$block ) {
			if ( $migration->applies_to( $block ) ) {
				$block = $migration->migrate( $block );
			}

			if ( ! empty( $block['innerBlocks'] ) ) {
				$block['innerBlocks'] = $this->migrate_blocks( $block['innerBlocks'], $migration );
			}
		}
		unset( $block );

		return $blocks;
	}
}
