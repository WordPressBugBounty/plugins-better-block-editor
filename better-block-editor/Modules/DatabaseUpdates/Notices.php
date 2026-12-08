<?php
/**
 * Admin notices about database updates, and the retry action they offer.
 *
 * @package BetterBlockEditor
 */

namespace BetterBlockEditor\Modules\DatabaseUpdates;

defined( 'ABSPATH' ) || exit;

final class Notices {

	const RETRY_ACTION = 'wpbbe_database_updates_retry';

	/** @var BackgroundRunner */
	private $runner;

	public function __construct( BackgroundRunner $runner ) {
		$this->runner = $runner;
	}

	public function setup_hooks(): void {
		add_action( 'admin_notices', array( $this, 'render_site_notice' ) );
		add_action( 'admin_post_' . self::RETRY_ACTION, array( $this, 'handle_retry' ) );
	}

	public function render_site_notice(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$updater = Updater::from_registry();

		if ( ! $updater->is_pending() ) {
			if ( $this->runner->consume_completed() ) {
				self::render( 'success', esc_html__( 'Better Block Editor finished updating your content.', 'better-block-editor' ) );
			}
			return;
		}

		if ( $updater->has_failed() ) {
			$retry_url = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::RETRY_ACTION ), self::RETRY_ACTION );
			self::render(
				'error',
				esc_html__( 'Better Block Editor could not finish updating your content.', 'better-block-editor' )
				. ' ' . esc_html( $this->error_messages( $updater ) )
				. ' <a href="' . esc_url( $retry_url ) . '">' . esc_html__( 'Retry the update', 'better-block-editor' ) . '</a>'
			);
			return;
		}

		self::render( 'info', esc_html__( 'Better Block Editor is updating your content in the background.', 'better-block-editor' ) );
	}

	public function handle_retry(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'better-block-editor' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::RETRY_ACTION );

		Updater::from_registry()->retry();
		$this->runner->start();

		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	private function error_messages( Updater $updater ): string {
		$messages = array();
		foreach ( $updater->status() as $status ) {
			if ( $status['error'] ) {
				/* translators: 1: version, 2: error message */
				$messages[] = sprintf( __( 'Version %1$s: %2$s', 'better-block-editor' ), $status['error']['version'], $status['error']['message'] );
			}
		}

		return implode( ' ', $messages );
	}

	/**
	 * @param string $type    Notice type: error, warning, info or success.
	 * @param string $message Message HTML; tags outside the post allowlist are stripped.
	 */
	public static function render( string $type, string $message ): void {
		printf( '<div class="notice notice-%1$s"><p>%2$s</p></div>', esc_attr( $type ), wp_kses_post( $message ) );
	}
}
