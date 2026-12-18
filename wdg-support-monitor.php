<?php
/**
 * Plugin Name: WDG Support Monitor
 * Version: 1.1.4
 * Description: Sends a regular status report for this site to WDG's support monitor, including the installed WordPress core, plugin, and theme versions and any available updates.
 * Requires PHP: 8.1
 * Author: WDG - The Web Development Group
 * Author URI: https://www.webdevelopmentgroup.com
 * Text Domain: wdg-support-monitor
 * Update URI: https://plugins.wdg.dev
 */

namespace WDG\SupportMonitor;

if ( ! file_exists( __DIR__ . '/vendor/autoload.php' ) ) {
	\add_action(
		'admin_notices',
		function () {
			if ( ! \current_user_can( 'activate_plugins' ) ) {
				return;
			}
			echo '<div class="notice notice-error"><p>';
			echo \esc_html( 'WDG Support Monitor is not running: vendor/autoload.php is missing. Install the zip attached to the GitHub release, not the "Source code" archive.' );
			echo '</p></div>';
		}
	);
	return;
}

require_once __DIR__ . '/vendor/autoload.php';

// The release zip ships vendor/ without composer.json. A checkout with composer.json is a
// developer or Composer-managed copy, which a zip update would delete.
if ( ! file_exists( __DIR__ . '/composer.json' ) ) {
	\WDG\SupportMonitor\Core::instance();
}
