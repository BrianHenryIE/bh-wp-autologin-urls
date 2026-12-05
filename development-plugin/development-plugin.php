<?php
/**
 * Plugin Name:       Autologin URLs Development Plugin
 * Description:       REST endpoints for arranging the Playwright E2E tests. Never ship this.
 * Plugin URI:        https://github.com/BrianHenryIE/bh-wp-autologin-urls
 *
 * Mounted by wp-env only, and excluded from the distributable (.distignore).
 *
 * @package brianhenryie/bh-wp-autologin-urls
 */

declare( strict_types = 1 );

namespace BrianHenryIE\WP_Autologin_URLs\Development_Plugin;

use BrianHenryIE\WP_Autologin_URLs\Development_Plugin\REST\Logs_REST_Controller;
use BrianHenryIE\WP_Autologin_URLs\WP_Logger\API_Interface as Logger_API_Interface;
use BrianHenryIE\WP_Autologin_URLs\WP_Logger\Logger;

if ( ! defined( 'WPINC' ) ) {
	return;
}

require_once __DIR__ . '/rest/class-logs-rest-controller.php';

/**
 * Autologin URLs creates its logger as it is loaded, so by `plugins_loaded` the singleton is the plugin's.
 */
add_action(
	'plugins_loaded',
	static function (): void {
		if ( ! class_exists( Logger::class ) ) {
			return;
		}

		$logger = Logger::instance();

		// A `NullLogger` when the log level is "none": there are no logs to arrange.
		if ( ! $logger instanceof Logger_API_Interface ) {
			return;
		}

		( new Logs_REST_Controller( $logger, $logger ) )->register_hooks();
	}
);
