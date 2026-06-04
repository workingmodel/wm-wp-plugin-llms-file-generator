<?php
/**
 * Plugin Name: WM LLM File Generator
 * Plugin URI:  https://workingmodel.co
 * Description: Generates and maintains an /llms.txt file for LLM discovery.
 * Version:     1.0.1
 * Author:      Working Model
 * Author URI:  https://workingmodel.co
 * License:     GPL-2.0-or-later
 * Text Domain: wm-llm
 * Domain Path: /languages
 * Requires at least: 6.4
 * Requires PHP: 8.1
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

define( 'WM_LLM_VERSION', '1.0.1' );
define( 'WM_LLM_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WM_LLM_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once WM_LLM_PLUGIN_DIR . 'includes/class-plugin.php';

register_activation_hook( __FILE__, [ 'WM_LLM_Plugin', 'activate' ] );
register_deactivation_hook( __FILE__, [ 'WM_LLM_Plugin', 'deactivate' ] );

WM_LLM_Plugin::get_instance();
