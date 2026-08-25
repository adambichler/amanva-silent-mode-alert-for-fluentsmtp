<?php
/**
 * Plugin Name: Silent mode alert for FluentSMTP
 * Description: Alerts through Fluent SMTP channels while silent mode is active.
 * Version: 1.0.1
 * Author: Adam Bichler
 * License: GPL-2.0-or-later
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: fluent-smtp
 * Text Domain: silent-mode-alert-for-fluentsmtp
 *
 * @package SilentModeAlertForFluentSMTP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SMAF_VERSION', '1.0.1' );

require_once __DIR__ . '/includes/class-silent-mode-alert-for-fluentsmtp.php';

register_activation_hook( __FILE__, array( 'SilentModeAlertForFluentSMTP\SilentModeAlert', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'SilentModeAlertForFluentSMTP\SilentModeAlert', 'deactivate' ) );

add_action(
	'plugins_loaded',
	function () {
		// Translations are loaded automatically for plugins hosted on WordPress.org.
		SilentModeAlertForFluentSMTP\SilentModeAlert::instance()->register();
	}
);
