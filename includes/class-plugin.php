<?php
defined( 'ABSPATH' ) || exit;

class WM_LLM_Plugin {

	private static ?self $instance = null;

	public static function get_instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'plugins_loaded', [ $this, 'load_textdomain' ] );
		add_action( 'init', [ $this, 'load_includes' ] );
	}

	public function load_textdomain(): void {
		load_plugin_textdomain( 'wm-llm', false, dirname( plugin_basename( WM_LLM_PLUGIN_DIR ) ) . '/languages' );
	}

	public function load_includes(): void {
		require_once WM_LLM_PLUGIN_DIR . 'includes/class-settings.php';
		require_once WM_LLM_PLUGIN_DIR . 'includes/class-content-collector.php';
		require_once WM_LLM_PLUGIN_DIR . 'includes/class-taxonomy-collector.php';
		require_once WM_LLM_PLUGIN_DIR . 'includes/class-llms-formatter.php';
		require_once WM_LLM_PLUGIN_DIR . 'includes/class-full-content-formatter.php';
		require_once WM_LLM_PLUGIN_DIR . 'includes/class-file-writer.php';

		WM_LLM_Settings::get_instance();
		WM_LLM_File_Writer::get_instance();
	}

	public static function activate(): void {
		// Seed default options on first activation.
		if ( false === get_option( 'wm_llm_settings' ) ) {
			update_option( 'wm_llm_settings', self::default_settings() );
		}

		// Register rewrite rules then flush so llms.txt virtual route works immediately.
		// Load dependencies in order before instantiating the writer.
		require_once WM_LLM_PLUGIN_DIR . 'includes/class-settings.php';
		require_once WM_LLM_PLUGIN_DIR . 'includes/class-content-collector.php';
		require_once WM_LLM_PLUGIN_DIR . 'includes/class-taxonomy-collector.php';
		require_once WM_LLM_PLUGIN_DIR . 'includes/class-llms-formatter.php';
		require_once WM_LLM_PLUGIN_DIR . 'includes/class-full-content-formatter.php';
		require_once WM_LLM_PLUGIN_DIR . 'includes/class-file-writer.php';
		WM_LLM_File_Writer::get_instance()->register_rewrite_rules();
		flush_rewrite_rules();
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'wm_llm_cron_regenerate' );
		flush_rewrite_rules();
	}

	public static function default_settings(): array {
		return [
			'enabled'             => true,
			'site_description'    => '',
			'post_types'          => [ 'page', 'post' ],
			'exclude_ids'         => '',
			'include_taxonomies'  => false,
			'taxonomies'          => [],
			'generate_full'       => false,
			'full_max_length'     => 100000,
			'auto_regenerate'     => true,
		];
	}
}
