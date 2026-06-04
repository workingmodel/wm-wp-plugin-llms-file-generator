<?php
declare(strict_types=1);
defined( 'ABSPATH' ) || exit;

class WM_LLMS_File_Writer {

	private static ?self $instance = null;

	public static function get_instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->register_hooks();
	}

	private function register_hooks(): void {
		// Rewrite rules — route llms.txt and llms-full.txt through WordPress so PHP
		// can serve them with the correct Content-Type: text/plain; charset=UTF-8 header.
		add_action( 'init', [ $this, 'register_rewrite_rules' ] );
		add_filter( 'query_vars', [ $this, 'add_query_vars' ] );
		add_action( 'template_redirect', [ $this, 'maybe_serve_virtual_file' ] );

		// Content change triggers.
		add_action( 'save_post', [ $this, 'maybe_regenerate_on_save' ], 10, 2 );
		add_action( 'transition_post_status', [ $this, 'on_post_status_transition' ], 10, 3 );
		add_action( 'wp_trash_post', [ $this, 'maybe_regenerate_on_delete' ] );
		add_action( 'before_delete_post', [ $this, 'maybe_regenerate_on_delete' ] );
		add_action( 'wp_update_nav_menu', [ $this, 'schedule_regenerate' ] );

		// Structural changes that invalidate all permalinks.
		add_action( 'switch_theme', [ $this, 'schedule_regenerate' ] );
		add_action( 'permalink_structure_changed', [ $this, 'schedule_regenerate' ] );

		// Cron regeneration.
		add_action( 'wm_llms_cron_regenerate', [ $this, 'regenerate' ] );

		if ( ! wp_next_scheduled( 'wm_llms_cron_regenerate' ) ) {
			wp_schedule_event( time(), 'daily', 'wm_llms_cron_regenerate' );
		}

		// Admin notice when WP-Cron is disabled.
		add_action( 'admin_notices', [ $this, 'maybe_show_cron_disabled_notice' ] );
	}

	// -------------------------------------------------------------------------
	// Rewrite rules
	// -------------------------------------------------------------------------

	public function register_rewrite_rules(): void {
		add_rewrite_rule( '^llms\.txt$', 'index.php?wm_llms_serve=llms', 'top' );
		add_rewrite_rule( '^llms-full\.txt$', 'index.php?wm_llms_serve=llms-full', 'top' );
	}

	public function add_query_vars( array $vars ): array {
		$vars[] = 'wm_llms_serve';
		return $vars;
	}

	/**
	 * Serves llms.txt / llms-full.txt via PHP, always sending charset=UTF-8.
	 * Reads from a transient cache; regenerates on cache miss.
	 */
	public function maybe_serve_virtual_file(): void {
		$serve = get_query_var( 'wm_llms_serve' );

		if ( ! in_array( $serve, [ 'llms', 'llms-full' ], true ) ) {
			return;
		}

		$settings = WM_LLMS_Settings::get_instance()->get();

		if ( empty( $settings['enabled'] ) ) {
			status_header( 404 );
			exit;
		}

		$transient_key = 'llms' === $serve ? 'wm_llms_content' : 'wm_llms_content_full';
		$content       = get_transient( $transient_key );

		if ( false === $content ) {
			$collected  = ( new WM_LLMS_Content_Collector( $settings ) )->collect();
			$taxonomies = ( new WM_LLMS_Taxonomy_Collector( $settings ) )->collect();

			if ( 'llms-full' === $serve && ! empty( $settings['generate_full'] ) ) {
				$formatter = new WM_LLMS_Full_Content_Formatter( $settings, $collected );
			} else {
				$formatter = new WM_LLMS_Formatter( $settings, $collected, $taxonomies );
			}

			$content = $formatter->render();
			set_transient( $transient_key, $content, WEEK_IN_SECONDS );
			update_option( 'wm_llms_last_generated', current_time( 'mysql' ), false );
		}

		header( 'Content-Type: text/plain; charset=UTF-8' );
		echo $content; // phpcs:ignore WordPress.Security.EscapeOutput
		exit;
	}

	// -------------------------------------------------------------------------
	// Auto-regeneration hooks
	// -------------------------------------------------------------------------

	public function maybe_regenerate_on_save( int $post_id, WP_Post $wp_post ): void {
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		if ( 'publish' !== $wp_post->post_status ) {
			return;
		}

		if ( ! $this->is_tracked_post_type( $wp_post->post_type ) ) {
			return;
		}

		$this->schedule_regenerate();
	}

	/**
	 * Catches draft→publish, publish→draft, publish→trash, and similar transitions.
	 */
	public function on_post_status_transition( string $new_status, string $old_status, WP_Post $wp_post ): void {
		if ( $new_status === $old_status ) {
			return;
		}

		$was_public = ( 'publish' === $old_status );
		$now_public = ( 'publish' === $new_status );

		if ( ! $was_public && ! $now_public ) {
			return;
		}

		if ( ! $this->is_tracked_post_type( $wp_post->post_type ) ) {
			return;
		}

		$this->schedule_regenerate();
	}

	public function maybe_regenerate_on_delete( int $post_id ): void {
		$wp_post = get_post( $post_id );

		if ( ! $wp_post || ! $this->is_tracked_post_type( $wp_post->post_type ) ) {
			return;
		}

		$this->schedule_regenerate();
	}

	private function is_tracked_post_type( string $post_type ): bool {
		$settings = WM_LLMS_Settings::get_instance()->get();

		if ( empty( $settings['auto_regenerate'] ) ) {
			return false;
		}

		return in_array( $post_type, $settings['post_types'] ?? [], true );
	}

	public function maybe_show_cron_disabled_notice(): void {
		if ( ! defined( 'DISABLE_WP_CRON' ) || ! DISABLE_WP_CRON ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$screen = get_current_screen();
		if ( ! $screen || 'settings_page_wm-llms-settings' !== $screen->id ) {
			return;
		}
		?>
		<div class="notice notice-warning">
			<p>
				<strong><?php esc_html_e( 'LLMs File Generator:', 'wm-llms' ); ?></strong>
				<?php
				esc_html_e(
					'WP-Cron is disabled on this site (DISABLE_WP_CRON is true). The daily auto-regeneration schedule will not run unless you trigger cron externally (e.g. via a server cron job calling wp-cron.php).',
					'wm-llms'
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Debounced regeneration — 5-second transient lock prevents thrash on bulk ops.
	 */
	public function schedule_regenerate(): void {
		if ( get_transient( 'wm_llms_regen_lock' ) ) {
			return;
		}

		set_transient( 'wm_llms_regen_lock', 1, 5 );
		wp_schedule_single_event( time() + 5, 'wm_llms_cron_regenerate' );
	}

	public function regenerate(): void {
		$settings = WM_LLMS_Settings::get_instance()->get();

		if ( empty( $settings['enabled'] ) ) {
			return;
		}

		$content    = ( new WM_LLMS_Content_Collector( $settings ) )->collect();
		$taxonomies = ( new WM_LLMS_Taxonomy_Collector( $settings ) )->collect();

		$this->write( ( new WM_LLMS_Formatter( $settings, $content, $taxonomies ) )->render() );

		if ( ! empty( $settings['generate_full'] ) ) {
			$this->write( ( new WM_LLMS_Full_Content_Formatter( $settings, $content ) )->render(), 'llms-full.txt' );
		}
	}

	// -------------------------------------------------------------------------
	// Cache management
	// -------------------------------------------------------------------------

	/**
	 * Stores generated content in a transient cache and records the timestamp.
	 * Always returns true — no filesystem writes, no charset issues.
	 */
	public function write( string $content, string $filename = 'llms.txt' ): bool {
		$key = 'llms-full.txt' === $filename ? 'wm_llms_content_full' : 'wm_llms_content';
		set_transient( $key, $content, WEEK_IN_SECONDS );
		update_option( 'wm_llms_last_generated', current_time( 'mysql' ), false );
		return true;
	}

	// -------------------------------------------------------------------------
	// Helpers
	// -------------------------------------------------------------------------

	public static function get_last_generated(): string {
		return (string) get_option( 'wm_llms_last_generated', '' );
	}

	/**
	 * Clears cached content so the next request regenerates fresh.
	 */
	public static function clear_cache(): void {
		delete_transient( 'wm_llms_content' );
		delete_transient( 'wm_llms_content_full' );
	}
}
