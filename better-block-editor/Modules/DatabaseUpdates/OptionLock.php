<?php
/**
 * A mutex held as a row of an options table.
 *
 * Taken with an atomic insert (add_option() upserts, so it cannot serve as a lock).
 * The row holds "{time}:{owner}": only the holder can refresh or release it, and a
 * row not refreshed within the TTL is treated as left by a crashed request.
 *
 * @package BetterBlockEditor
 */

namespace BetterBlockEditor\Modules\DatabaseUpdates;

defined( 'ABSPATH' ) || exit;

final class OptionLock {

	/** @var string */
	private $name;

	/** @var int */
	private $ttl;

	/** @var string */
	private $table;

	/** @var string */
	private $owner = '';

	/** @var string The row's value as this holder last wrote it. */
	private $value = '';

	/**
	 * @param string $name  Option name of the lock row.
	 * @param int    $ttl   Seconds without a refresh after which the lock is considered stale.
	 * @param string $table Options table holding the row.
	 */
	public function __construct( string $name, int $ttl, string $table ) {
		$this->name  = $name;
		$this->ttl   = $ttl;
		$this->table = $table;
	}

	/**
	 * @param int $wait Seconds to keep trying while another holder has the lock.
	 */
	public function acquire( int $wait = 0 ): bool {
		$deadline = microtime( true ) + $wait;

		while ( ! $this->try_acquire() ) {
			if ( microtime( true ) >= $deadline ) {
				return false;
			}
			usleep( 100000 );
		}

		return true;
	}

	/**
	 * @return bool False when the lock is held.
	 */
	private function try_acquire(): bool {
		global $wpdb;

		$this->owner = wp_generate_password( 12, false );

		if ( $this->insert() ) {
			return true;
		}

		$held = $this->held();
		if ( time() - (int) $held < $this->ttl ) {
			return false;
		}

		// Stale lock: remove exactly the one we saw, so two requests can't both reclaim it.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the lock row must bypass the options cache.
		$wpdb->delete(
			$this->table,
			array(
				'option_name'  => $this->name,
				'option_value' => $held,
			)
		);
		// phpcs:enable

		return $this->insert();
	}

	/**
	 * Keep a long holder from looking crashed.
	 *
	 * @return bool False when the lock was lost, i.e. another request reclaimed it as stale.
	 */
	public function refresh(): bool {
		global $wpdb;

		$refreshed = time() . ':' . $this->owner;
		if ( $refreshed === $this->value ) {
			// Same second: MySQL reports an unchanged row as not updated, so check it is still ours.
			return $this->value === $this->held();
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the lock row must bypass the options cache.
		$updated = $wpdb->update(
			$this->table,
			array( 'option_value' => $refreshed ),
			array(
				'option_name'  => $this->name,
				'option_value' => $this->value,
			)
		);
		if ( ! $updated ) {
			return false;
		}
		$this->value = $refreshed;

		return true;
	}

	public function release(): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the lock row must bypass the options cache.
		$wpdb->delete(
			$this->table,
			array(
				'option_name'  => $this->name,
				'option_value' => $this->value,
			)
		);
	}

	private function held(): string {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the lock row must bypass the options cache; table name.
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$this->table} WHERE option_name = %s", $this->name ) );
	}

	private function insert(): bool {
		global $wpdb;

		$this->value = time() . ':' . $this->owner;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the lock row must bypass the options cache; table name.
		$inserted = $wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO {$this->table} (option_name, option_value, autoload) VALUES (%s, %s, 'off')",
				$this->name,
				$this->value
			)
		);
		// phpcs:enable

		return (bool) $inserted;
	}
}
