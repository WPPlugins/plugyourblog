<?php
/**
 * Plugin Name:       PlugYourBlog
 * Plugin URI:        https://plugyourblog.com/developers
 * Description:       Shows your PlugYourBlog posts on this WordPress site, at your blog address, updated the moment you publish. Works with your theme, Yoast SEO and Rank Math.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            NEXRTECHNOLOGIES LTD.
 * Author URI:        https://plugyourblog.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       plugyourblog
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PLUGYOURBLOG_VERSION', '1.0.0' );
define( 'PLUGYOURBLOG_FILE', __FILE__ );
define( 'PLUGYOURBLOG_DIR', plugin_dir_path( __FILE__ ) );
define( 'PLUGYOURBLOG_POST_TYPE', 'plugyourblog_post' );
define( 'PLUGYOURBLOG_OPTION', 'plugyourblog' );
define( 'PLUGYOURBLOG_CRON', 'plugyourblog_sync' );

require_once PLUGYOURBLOG_DIR . 'includes/class-plugyourblog-settings.php';
require_once PLUGYOURBLOG_DIR . 'includes/class-plugyourblog-api.php';
require_once PLUGYOURBLOG_DIR . 'includes/class-plugyourblog-sync.php';
require_once PLUGYOURBLOG_DIR . 'includes/class-plugyourblog-webhook.php';
require_once PLUGYOURBLOG_DIR . 'includes/class-plugyourblog-front.php';
require_once PLUGYOURBLOG_DIR . 'includes/class-plugyourblog-admin.php';

PlugYourBlog_Front::init();
PlugYourBlog_Webhook::init();
PlugYourBlog_Sync::init();
if ( is_admin() ) {
	PlugYourBlog_Admin::init();
}

register_activation_hook( __FILE__, array( 'PlugYourBlog_Sync', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'PlugYourBlog_Sync', 'deactivate' ) );
