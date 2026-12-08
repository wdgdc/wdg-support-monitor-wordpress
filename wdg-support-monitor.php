<?php
/**
 * PLUGIN FILE GENERATED! Run composer build-plugin to rebuild.
 * 
 * Plugin Name: WDG Support Monitor
 * Version: 1.1.4
 * Description: Sends a regular status report for this site to WDG's support monitor, including the installed WordPress core, plugin, and theme versions and any available updates.
 * Author: WDG - The Web Development Group
 * Author URI: https://www.webdevelopmentgroup.com
 * Text Domain: wdg-support-monitor
 * Update URI: https://plugins.wdg.dev
 */

namespace WDG\SupportMonitor;

require_once __DIR__ . '/vendor/autoload.php';

\WDG\SupportMonitor\Core::instance();