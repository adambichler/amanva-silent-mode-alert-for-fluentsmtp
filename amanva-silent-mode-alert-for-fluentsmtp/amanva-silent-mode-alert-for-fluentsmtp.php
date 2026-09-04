<?php
/**
 * Plugin Name: Amanva - Silent Mode Alert for FluentSMTP
 * Description: Sends alerts through FluentSMTP channels while silent mode is active.
 * Version: 1.0.5
 * Author: Adam Bichler
 * License: GPL-2.0-or-later
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: fluent-smtp
 * Text Domain: amanva-silent-mode-alert-for-fluentsmtp
 * Domain Path: /languages
 *
 * @package AmanvaSilentModeAlertForFluentSMTP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AMANVA_SILENT_MODE_ALERT_FOR_FLUENTSMTP_VERSION', '1.0.5' );

require_once __DIR__ . '/includes/class-amanva-silent-mode-alert-for-fluentsmtp.php';

register_activation_hook( __FILE__, array( 'AmanvaSilentModeAlertForFluentSMTP\AmanvaSilentModeAlert', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'AmanvaSilentModeAlertForFluentSMTP\AmanvaSilentModeAlert', 'deactivate' ) );

add_action(
	'plugins_loaded',
	function () {
		// WordPress.org-Übersetzungen werden automatisch geladen; der lokale Pfad stellt gebündelte Übersetzungen bereit.
		load_plugin_textdomain(
			'amanva-silent-mode-alert-for-fluentsmtp',
			false,
			dirname( plugin_basename( __FILE__ ) ) . '/languages'
		);
		$amanva_silent_mode_alert = AmanvaSilentModeAlertForFluentSMTP\AmanvaSilentModeAlert::instance();
		$amanva_silent_mode_alert->register();
		add_filter(
			'plugin_action_links_' . plugin_basename( __FILE__ ),
			array( $amanva_silent_mode_alert, 'add_settings_link' )
		);
	}
);
