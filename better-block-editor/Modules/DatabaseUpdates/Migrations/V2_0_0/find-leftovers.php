<?php
/**
 * WP-CLI script: list content that still holds legacy BBE block attributes after the 2.0.0 database update.
 *
 * Reports Prevent Shrinking only when its saved value is a legacy boolean, not a responsive object.
 *
 * Scans the same posts as the migration (every post type except attachments and revisions: posts, pages,
 * templates, template parts, patterns, navigation menus...) on every site of a multisite network.
 *
 * Output, one entry per post:
 *   <edit URL> :
 *   * <block> <legacy attribute> (<details>)
 *   <!-- wp:<block> {...all attributes...} -->
 *   * ...
 *
 * Usage (run as a user who can edit the content, so edit links are resolved):
 *   wp eval-file Migration/find-leftovers.php --user=<admin>
 *   wp eval-file Migration/find-leftovers.php post,page --user=<admin>   (only these post types)
 *   wp eval-file Migration/find-leftovers.php --url=<site url> --user=<admin>   (one site of the network)
 *
 * @package BetterBlockEditor
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.WP.AlternativeFunctions -- read-only CLI scan; SQL parts are prepared separately.

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	fwrite( STDERR, "Run with WP-CLI: wp eval-file Migration/find-leftovers.php\n" );
	exit( 1 );
}

const WPBBE_LEFTOVER_PREVENT_SHRINKING = 'wpbbeFlexItemPreventShrinking';
const WPBBE_LEFTOVER_ATTRS             = array( 'wpbbeResponsive', 'wpbbeVisibility', 'wpbbeOverlayMenu', WPBBE_LEFTOVER_PREVENT_SHRINKING );
const WPBBE_LEFTOVER_BATCH             = 200;

// Their own attributes are not reported; their inner blocks still are.
const WPBBE_LEFTOVER_SKIP_BLOCKS = array(
	'wpbbe/simple-scroller',
	'wpbbe/simple-scroller-content',
	'wpbbe/simple-scroller-arrow-right',
	'wpbbe/simple-scroller-arrow-left',
	'wpbbe/simple-scroller-indicator',
	'wpbbe/ticker',
);

/**
 * Short description of a legacy attribute value.
 *
 * @param string $attr  Attribute name.
 * @param mixed  $value Attribute value.
 */
function wpbbe_leftover_details( string $attr, $value ): string {
	if ( WPBBE_LEFTOVER_PREVENT_SHRINKING === $attr ) {
		return $value ? 'true' : 'false';
	}

	if ( ! is_array( $value ) ) {
		return 'not an object';
	}

	$breakpoint = $value['breakpoint'] ?? null;
	if ( 'custom' === $breakpoint ) {
		$breakpoint .= ' ' . ( $value['breakpointCustomValue'] ?? '' );
	}
	$breakpoint = null === $breakpoint ? 'no breakpoint' : ( '' === $breakpoint ? 'empty breakpoint' : trim( $breakpoint ) );

	if ( 'wpbbeResponsive' === $attr ) {
		if ( ! is_array( $value['settings'] ?? null ) ) {
			return $breakpoint . ', no "settings" wrapper';
		}
		return $breakpoint . ': ' . implode( ', ', array_keys( $value['settings'] ) );
	}

	if ( 'wpbbeVisibility' === $attr ) {
		return ( $value['visibility'] ?? 'no visibility' ) . ', ' . $breakpoint;
	}

	return $breakpoint;
}

/**
 * Legacy attributes found in the blocks, inner blocks included: one entry per block,
 * its problem lines followed by its opening block comment.
 *
 * @param array $blocks Parsed blocks.
 *
 * @return string[]
 */
function wpbbe_leftover_find( array $blocks ): array {
	$found = array();

	foreach ( $blocks as $block ) {
		$problems = array();
		foreach ( in_array( $block['blockName'], WPBBE_LEFTOVER_SKIP_BLOCKS, true ) ? array() : WPBBE_LEFTOVER_ATTRS as $attr ) {
			$value = $block['attrs'][ $attr ] ?? null;
			if ( null === $value || ( WPBBE_LEFTOVER_PREVENT_SHRINKING === $attr && ! is_bool( $value ) ) ) {
				continue;
			}
			$problems[] = sprintf( '* %s %s (%s)', $block['blockName'], $attr, wpbbe_leftover_details( $attr, $value ) );
		}

		if ( $problems ) {
			$problems[] = sprintf( '<!-- wp:%s %s -->', strip_core_block_namespace( $block['blockName'] ), serialize_block_attributes( $block['attrs'] ) );
			$found[]    = implode( "\n", $problems );
		}

		if ( ! empty( $block['innerBlocks'] ) ) {
			$found = array_merge( $found, wpbbe_leftover_find( $block['innerBlocks'] ) );
		}
	}

	return $found;
}

/**
 * Report the posts of the current site; returns the number of posts reported.
 *
 * @param string[] $post_types Post types to scan; empty scans all but attachments and revisions.
 */
function wpbbe_leftover_scan_site( array $post_types ): int {
	global $wpdb;

	$like = array();
	foreach ( WPBBE_LEFTOVER_ATTRS as $attr ) {
		$like[] = $wpdb->prepare( 'post_content LIKE %s', '%' . $wpdb->esc_like( '"' . $attr . '"' ) . '%' );
	}

	$type_sql = $post_types
		? $wpdb->prepare( 'post_type IN (' . implode( ', ', array_fill( 0, count( $post_types ), '%s' ) ) . ')', $post_types )
		: "post_type NOT IN ('attachment', 'revision')";

	$reported = 0;
	$cursor   = 0;

	do {
		$posts = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_content FROM {$wpdb->posts}
				WHERE ID > %d AND {$type_sql} AND ( " . implode( ' OR ', $like ) . ' )
				ORDER BY ID ASC LIMIT %d',
				$cursor,
				WPBBE_LEFTOVER_BATCH
			)
		);

		if ( $wpdb->last_error ) {
			WP_CLI::warning( sprintf( 'Could not read posts of %s: %s', home_url(), $wpdb->last_error ) );
			return $reported;
		}

		foreach ( $posts as $post ) {
			$found = wpbbe_leftover_find( parse_blocks( $post->post_content ) );
			if ( ! $found ) {
				continue;
			}

			$url = get_edit_post_link( (int) $post->ID, 'raw' );
			if ( ! $url ) {
				$url = admin_url( 'post.php?post=' . (int) $post->ID . '&action=edit' );
			}

			WP_CLI::line( $url . ' : ' );
			foreach ( $found as $entry ) {
				WP_CLI::line( $entry );
			}
			WP_CLI::line( '' );
			++$reported;
		}

		$cursor = $posts ? (int) end( $posts )->ID : $cursor;
		$more   = count( $posts ) === WPBBE_LEFTOVER_BATCH;
	} while ( $more );

	return $reported;
}

$wpbbe_post_types = array_filter( array_map( 'trim', explode( ',', $args[0] ?? '' ) ) );

if ( ! get_current_user_id() ) {
	WP_CLI::warning( 'No user set (--user=<admin>): edit links fall back to post.php for every post type.' );
}

$wpbbe_site_ids = is_multisite() && ! WP_CLI::get_runner()->config['url']
	? get_sites(
		array(
			'fields'  => 'ids',
			'number'  => 0,
			'deleted' => 0,
		)
	)
	: array( get_current_blog_id() );

$wpbbe_total = 0;
WP_CLI::line( '' );
foreach ( $wpbbe_site_ids as $wpbbe_site_id ) {
	switch_to_blog( $wpbbe_site_id );
	$wpbbe_total += wpbbe_leftover_scan_site( $wpbbe_post_types );
	restore_current_blog();
}

WP_CLI::success( sprintf( '%d post(s) with legacy attributes on %d site(s).', $wpbbe_total, count( $wpbbe_site_ids ) ) );
