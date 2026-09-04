<?php
/**
 * Plugin Name: Amanva - Silent Mode Alert for FluentSMTP
 * Description: Sendet Warnungen über FluentSMTP-Kanäle, während der stille Modus aktiv ist.
 * Version: 1.0.3
 * Author: Adam Bichler
 * License: GPL-2.0-or-later
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: fluent-smtp
 * Text Domain: amanva-silent-mode-alert-for-fluentsmtp
 *
 * @package AmanvaSilentModeAlertForFluentSMTP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AMANVA_SILENT_MODE_ALERT_FOR_FLUENTSMTP_VERSION', '1.0.3' );

require_once __DIR__ . '/includes/class-amanva-silent-mode-alert-for-fluentsmtp.php';

register_activation_hook( __FILE__, array( 'AmanvaSilentModeAlertForFluentSMTP\AmanvaSilentModeAlert', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'AmanvaSilentModeAlertForFluentSMTP\AmanvaSilentModeAlert', 'deactivate' ) );

add_action(
	'plugins_loaded',
	function () {
		// Translations are loaded automatically for plugins hosted on WordPress.org.
		AmanvaSilentModeAlertForFluentSMTP\AmanvaSilentModeAlert::instance()->register();
	}
);
