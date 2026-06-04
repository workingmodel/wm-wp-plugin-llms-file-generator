<?php
/**
 * Plugin Name: WM LLMs File Generator
 * Plugin URI:  https://workingmodel.co
 * Description: Generates and maintains /llms.txt and /llms-full.txt files for LLM discovery.
 * Version:     1.0.2
 * Author:      Working Model
 * Author URI:  https://workingmodel.co
 * License:     GPL-2.0-or-later
 * Text Domain: wm-llms
 * Domain Path: /languages
 * Requires at least: 6.4
 * Requires PHP: 8.1
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

define( 'WM_LLMS_VERSION', '1.0.2' );
define( 'WM_LLMS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WM_LLMS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once WM_LLMS_PLUGIN_DIR . 'includes/class-plugin.php';

register_activation_hook( __FILE__, [ 'WM_LLMS_Plugin', 'activate' ] );
register_deactivation_hook( __FILE__, [ 'WM_LLMS_Plugin', 'deactivate' ] );

WM_LLMS_Plugin::get_instance();
