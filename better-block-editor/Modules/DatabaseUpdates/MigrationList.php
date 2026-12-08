<?php
/**
 * Ordered, versioned set of migrations with its own stored version.
 *
 * @package BetterBlockEditor
 */

namespace BetterBlockEditor\Modules\DatabaseUpdates;

defined( 'ABSPATH' ) || exit;

final class MigrationList {

	/** @var string */
	private $id;

	/** @var array<string, MigrationInterface[]> */
	private $versions;

	/** @var string|null */
	private $preexisting_version;

	/**
	 * @param string                              $id                  Unique list id; also the prefix of the list's options.
	 * @param array<string, MigrationInterface[]> $versions            Migrations keyed by the version that introduces them.
	 * @param string|null                         $preexisting_version Version to assume for a site without a stored version:
	 *                                                                 the last release before the list existed. Null treats
	 *                                                                 such sites as fresh installs at the target version.
	 */
	public function __construct( string $id, array $versions, ?string $preexisting_version = null ) {
		uksort( $versions, 'version_compare' );

		$this->id                  = $id;
		$this->versions            = $versions;
		$this->preexisting_version = $preexisting_version;
	}

	public function id(): string {
		return $this->id;
	}

	/**
	 * The highest version the list declares; there is no separate target constant.
	 */
	public function target_version(): string {
		$versions = array_keys( $this->versions );

		return (string) end( $versions );
	}

	public function preexisting_version(): ?string {
		return $this->preexisting_version;
	}

	/**
	 * @return string[] Versions above $stored_version, lowest first.
	 */
	public function versions_after( string $stored_version ): array {
		return array_values(
			array_filter(
				array_map( 'strval', array_keys( $this->versions ) ),
				function ( $version ) use ( $stored_version ) {
					return version_compare( $version, $stored_version, '>' );
				}
			)
		);
	}

	/**
	 * @return MigrationInterface[]
	 */
	public function migrations( string $version ): array {
		return array_values( $this->versions[ $version ] ?? array() );
	}
}
