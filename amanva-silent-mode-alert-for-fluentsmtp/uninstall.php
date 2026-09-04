<?php
/**
 * Cleans up plugin data when the plugin is uninstalled.
 *
 * Removes the plugin options and clears the scheduled check.
 * Constants are duplicated intentionally so this file has no
 * dependency on plugin classes being loadable.
 *
 * @package AmanvaSilentModeAlertForFluentSMTP
 */

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$amanva_silent_mode_alert_for_fluentsmtp_option_name = 'amanva_silent_mode_alert_for_fluentsmtp_settings';
$amanva_silent_mode_alert_for_fluentsmtp_cron_hook   = 'amanva_silent_mode_alert_for_fluentsmtp_check';

wp_clear_scheduled_hook( $amanva_silent_mode_alert_for_fluentsmtp_cron_hook );
delete_option( $amanva_silent_mode_alert_for_fluentsmtp_option_name );

if ( is_multisite() ) {
	$amanva_silent_mode_alert_for_fluentsmtp_original_blog_id = get_current_blog_id();
	$amanva_silent_mode_alert_for_fluentsmtp_site_ids         = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);

	foreach ( $amanva_silent_mode_alert_for_fluentsmtp_site_ids as $amanva_silent_mode_alert_for_fluentsmtp_site_id ) {
		switch_to_blog( (int) $amanva_silent_mode_alert_for_fluentsmtp_site_id );
		wp_clear_scheduled_hook( $amanva_silent_mode_alert_for_fluentsmtp_cron_hook );
		delete_option( $amanva_silent_mode_alert_for_fluentsmtp_option_name );
	}

	switch_to_blog( $amanva_silent_mode_alert_for_fluentsmtp_original_blog_id );
}
