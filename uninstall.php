<?php
/**
 * Removing the plugin deletes its settings (API key and secret). Posts stay: they are your content.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
delete_option( 'plugyourblog' );
wp_clear_scheduled_hook( 'plugyourblog_sync' );
