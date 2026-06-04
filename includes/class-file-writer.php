<?php
defined( 'ABSPATH' ) || exit;

class WM_LLM_File_Writer {

	private static ?self $instance = null;
	private array $settings;

	public static function get_instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->settings = WM_LLM_Settings::get_instance()->get();
		$this->register_hooks();
	}

	private function register_hooks(): void {
		if ( ! ( $this->settings['auto_regenerate'] ?? true ) ) {
			return;
		}

		add_action( 'save_post', [ $this, 'maybe_regenerate_on_save' ], 10, 2 );
		add_action( 'before_delete_post', [ $this, 'maybe_regenerate_on_delete' ] );
		add_action( 'wp_update_nav_menu', [ $this, 'schedule_regenerate' ] );
		add_action( 'wm_llm_cron_regenerate', [ $this, 'regenerate' ] );

		if ( ! wp_next_scheduled( 'wm_llm_cron_regenerate' ) ) {
			wp_schedule_event( time(), 'daily', 'wm_llm_cron_regenerate' );
		}
	}

	public function maybe_regenerate_on_save( int $post_id, WP_Post $post ): void {
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		if ( 'publish' !== $post->post_status ) {
			return;
		}

		$settings = WM_LLM_Settings::get_instance()->get();
		if ( ! in_array( $post->post_type, $settings['post_types'] ?? [], true ) ) {
			return;
		}

		$this->schedule_regenerate();
	}

	public function maybe_regenerate_on_delete( int $post_id ): void {
		$settings = WM_LLM_Settings::get_instance()->get();
		$post     = get_post( $post_id );

		if ( ! $post || ! in_array( $post->post_type, $settings['post_types'] ?? [], true ) ) {
			return;
		}

		$this->schedule_regenerate();
	}

	/**
	 * Schedules a debounced regeneration via a short-lived transient lock.
	 * Prevents thrash on bulk operations.
	 */
	public function schedule_regenerate(): void {
		if ( get_transient( 'wm_llm_regen_lock' ) ) {
			return;
		}

		set_transient( 'wm_llm_regen_lock', 1, 5 );
		wp_schedule_single_event( time() + 5, 'wm_llm_cron_regenerate' );
	}

	public function regenerate(): void {
		$settings  = WM_LLM_Settings::get_instance()->get();

		if ( empty( $settings['enabled'] ) ) {
			return;
		}

		$content    = ( new WM_LLM_Content_Collector( $settings ) )->collect();
		$taxonomies = ( new WM_LLM_Taxonomy_Collector( $settings ) )->collect();
		$formatter  = new WM_LLM_Formatter( $settings, $content, $taxonomies );
		$this->write( $formatter->render() );
	}

	/**
	 * Writes content to llms.txt atomically.
	 * Returns true on success, false on failure.
	 */
	public function write( string $content ): bool {
		$path     = ABSPATH . 'llms.txt';
		$tmp_path = ABSPATH . 'llms.txt.tmp';

		$bytes = file_put_contents( $tmp_path, $content );

		if ( false === $bytes ) {
			return false;
		}

		return rename( $tmp_path, $path );
	}
}
