<?php
declare(strict_types=1);
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'wm_llms_settings' );
delete_option( 'wm_llms_last_generated' );
delete_transient( 'wm_llms_content' );
delete_transient( 'wm_llms_content_full' );
delete_transient( 'wm_llms_regen_lock' );
wp_clear_scheduled_hook( 'wm_llms_cron_regenerate' );
