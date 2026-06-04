<?php
declare(strict_types=1);
defined( 'ABSPATH' ) || exit;

class WM_LLM_File_Writer {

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
		// Rewrite rule fallback — serves llms.txt via PHP when the physical file
		// cannot be written to the webroot (e.g. managed hosting, read-only FS).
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
		add_action( 'wm_llm_cron_regenerate', [ $this, 'regenerate' ] );

		if ( ! wp_next_scheduled( 'wm_llm_cron_regenerate' ) ) {
			wp_schedule_event( time(), 'daily', 'wm_llm_cron_regenerate' );
		}

		// Admin notice when WP-Cron is disabled.
		add_action( 'admin_notices', [ $this, 'maybe_show_cron_disabled_notice' ] );
	}

	// -------------------------------------------------------------------------
	// Rewrite rule fallback
	// -------------------------------------------------------------------------

	public function register_rewrite_rules(): void {
		add_rewrite_rule( '^llms\.txt$', 'index.php?wm_llm_serve=llms', 'top' );
		add_rewrite_rule( '^llms-full\.txt$', 'index.php?wm_llm_serve=llms-full', 'top' );
	}

	public function add_query_vars( array $vars ): array {
		$vars[] = 'wm_llm_serve';
		return $vars;
	}

	/**
	 * Intercepts requests for llms.txt / llms-full.txt when no physical file exists.
	 * Generates content on the fly and streams it with the correct content type.
	 */
	public function maybe_serve_virtual_file(): void {
		$serve = get_query_var( 'wm_llm_serve' );

		if ( ! in_array( $serve, [ 'llms', 'llms-full' ], true ) ) {
			return;
		}

		$filename = 'llms' === $serve ? 'llms.txt' : 'llms-full.txt';
		$path     = ABSPATH . $filename;

		// If the physical file exists, redirect to it — Apache/Nginx will serve it
		// directly on the next request once rewrite rules are flushed.
		if ( file_exists( $path ) ) {
			header( 'Content-Type: text/plain; charset=UTF-8' );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			echo file_get_contents( $path );
			exit;
		}

		// Physical file missing — generate on the fly.
		$settings   = WM_LLM_Settings::get_instance()->get();

		if ( empty( $settings['enabled'] ) ) {
			status_header( 404 );
			exit;
		}

		$content    = ( new WM_LLM_Content_Collector( $settings ) )->collect();
		$taxonomies = ( new WM_LLM_Taxonomy_Collector( $settings ) )->collect();

		if ( 'llms-full' === $serve && ! empty( $settings['generate_full'] ) ) {
			require_once WM_LLM_PLUGIN_DIR . 'includes/class-full-content-formatter.php';
			$formatter = new WM_LLM_Full_Content_Formatter( $settings, $content );
		} else {
			$formatter = new WM_LLM_Formatter( $settings, $content, $taxonomies );
		}

		header( 'Content-Type: text/plain; charset=UTF-8' );
		header( 'X-WM-LLM-Source: virtual' );
		echo $formatter->render(); // phpcs:ignore WordPress.Security.EscapeOutput
		exit;
	}

	// -------------------------------------------------------------------------
	// Auto-regeneration hooks
	// -------------------------------------------------------------------------

	public function maybe_regenerate_on_save( int $post_id, WP_Post $post ): void {
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		// Only regenerate for published posts — status transitions are handled
		// separately by on_post_status_transition.
		if ( 'publish' !== $post->post_status ) {
			return;
		}

		if ( ! $this->is_tracked_post_type( $post->post_type ) ) {
			return;
		}

		$this->schedule_regenerate();
	}

	/**
	 * Catches draft→publish, publish→draft, publish→trash, and similar transitions
	 * that save_post alone doesn't cleanly cover.
	 */
	public function on_post_status_transition( string $new_status, string $old_status, WP_Post $post ): void {
		if ( $new_status === $old_status ) {
			return;
		}

		// We care when a post enters or leaves the published state.
		$was_public = ( 'publish' === $old_status );
		$now_public = ( 'publish' === $new_status );

		if ( ! $was_public && ! $now_public ) {
			return;
		}

		if ( ! $this->is_tracked_post_type( $post->post_type ) ) {
			return;
		}

		$this->schedule_regenerate();
	}

	public function maybe_regenerate_on_delete( int $post_id ): void {
		$post = get_post( $post_id );

		if ( ! $post || ! $this->is_tracked_post_type( $post->post_type ) ) {
			return;
		}

		$this->schedule_regenerate();
	}

	private function is_tracked_post_type( string $post_type ): bool {
		$settings = WM_LLM_Settings::get_instance()->get();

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
		if ( ! $screen || 'settings_page_wm-llm-settings' !== $screen->id ) {
			return;
		}
		?>
		<div class="notice notice-warning">
			<p>
				<strong><?php esc_html_e( 'LLM File Generator:', 'wm-llm' ); ?></strong>
				<?php
				esc_html_e(
					'WP-Cron is disabled on this site (DISABLE_WP_CRON is true). The daily auto-regeneration schedule will not run unless you trigger cron externally (e.g. via a server cron job calling wp-cron.php).',
					'wm-llm'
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
		if ( get_transient( 'wm_llm_regen_lock' ) ) {
			return;
		}

		set_transient( 'wm_llm_regen_lock', 1, 5 );
		wp_schedule_single_event( time() + 5, 'wm_llm_cron_regenerate' );
	}

	public function regenerate(): void {
		$settings = WM_LLM_Settings::get_instance()->get();

		if ( empty( $settings['enabled'] ) ) {
			return;
		}

		$content    = ( new WM_LLM_Content_Collector( $settings ) )->collect();
		$taxonomies = ( new WM_LLM_Taxonomy_Collector( $settings ) )->collect();

		$this->write( ( new WM_LLM_Formatter( $settings, $content, $taxonomies ) )->render() );

		if ( ! empty( $settings['generate_full'] ) ) {
			require_once WM_LLM_PLUGIN_DIR . 'includes/class-full-content-formatter.php';
			$this->write( ( new WM_LLM_Full_Content_Formatter( $settings, $content ) )->render(), 'llms-full.txt' );
		}
	}

	// -------------------------------------------------------------------------
	// File I/O
	// -------------------------------------------------------------------------

	/**
	 * Atomically writes content to llms.txt (and llms-full.txt if enabled).
	 * Stores last-generated timestamp in options on success.
	 * Returns true on success, false if the physical write failed (virtual fallback still works).
	 */
	public function write( string $content, string $filename = 'llms.txt' ): bool {
		$path     = ABSPATH . $filename;
		$tmp_path = $path . '.tmp';

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_file_put_contents
		$bytes = file_put_contents( $tmp_path, $content );

		if ( false === $bytes ) {
			// Filesystem write not possible — virtual fallback will serve instead.
			return false;
		}

		$renamed = rename( $tmp_path, $path );

		if ( $renamed ) {
			update_option( 'wm_llm_last_generated', current_time( 'mysql' ), false );
			$this->maybe_write_htaccess();
			$this->verify_public_access( $filename );
		}

		return $renamed;
	}

	/**
	 * Attempts to write an .htaccess snippet in the webroot that ensures .txt files
	 * are served with charset=UTF-8. Only runs on Apache (presence of .htaccess).
	 * Silently skips on Nginx or read-only filesystems.
	 */
	private function maybe_write_htaccess(): void {
		$htaccess = ABSPATH . '.htaccess';

		if ( ! file_exists( $htaccess ) || ! is_writable( $htaccess ) ) {
			return;
		}

		$marker  = 'WM LLM File Generator';
		$content = file_get_contents( $htaccess ); // phpcs:ignore WordPress.WP.AlternativeFunctions

		// Already present — nothing to do.
		if ( str_contains( $content, "# BEGIN {$marker}" ) ) {
			return;
		}

		$block = "\n# BEGIN {$marker}\n<IfModule mod_mime.c>\n    AddCharset UTF-8 .txt\n</IfModule>\n# END {$marker}\n";

		file_put_contents( $htaccess, $content . $block ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/**
	 * Fires a non-blocking HEAD request to confirm the file is publicly reachable.
	 * Records an admin notice option if the file returns a non-200 status.
	 */
	private function verify_public_access( string $filename ): void {
		// Each file gets its own option so llms.txt and llms-full.txt warnings don't overwrite each other.
		$option_key = 'wm_llm_access_warning_' . sanitize_key( str_replace( [ '.', '-' ], '_', $filename ) );
		$url        = home_url( '/' . $filename );
		$response   = wp_remote_head( $url, [ 'timeout' => 5, 'sslverify' => false ] );

		if ( is_wp_error( $response ) ) {
			update_option( $option_key, $response->get_error_message(), false );
			return;
		}

		$code = wp_remote_retrieve_response_code( $response );

		if ( 200 !== (int) $code ) {
			update_option(
				$option_key,
				sprintf( '%s returned HTTP %d — check server rewrite rules.', $filename, $code ),
				false
			);
		} else {
			delete_option( $option_key );
		}
	}

	// -------------------------------------------------------------------------
	// Helpers
	// -------------------------------------------------------------------------

	public static function get_last_generated(): string {
		return (string) get_option( 'wm_llm_last_generated', '' );
	}

	public static function is_physical_file_present( string $filename = 'llms.txt' ): bool {
		return file_exists( ABSPATH . $filename );
	}
}
