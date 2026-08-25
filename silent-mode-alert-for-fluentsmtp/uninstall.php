<?php
/**
 * Cleans up plugin data when the plugin is uninstalled.
 *
 * Removes the plugin options and clears the scheduled check.
 * Constants are duplicated intentionally so this file has no
 * dependency on plugin classes being loadable.
 *
 * @package SilentModeAlertForFluentSMTP
 */

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$silent_mode_alert_for_fluentsmtp_option_name = 'silent_mode_alert_for_fluentsmtp_settings';
$silent_mode_alert_for_fluentsmtp_cron_hook   = 'silent_mode_alert_for_fluentsmtp_check';

wp_clear_scheduled_hook( $silent_mode_alert_for_fluentsmtp_cron_hook );
delete_option( $silent_mode_alert_for_fluentsmtp_option_name );

if ( is_multisite() ) {
	$silent_mode_alert_for_fluentsmtp_original_blog_id = get_current_blog_id();
	$silent_mode_alert_for_fluentsmtp_site_ids         = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);

	foreach ( $silent_mode_alert_for_fluentsmtp_site_ids as $silent_mode_alert_for_fluentsmtp_site_id ) {
		switch_to_blog( (int) $silent_mode_alert_for_fluentsmtp_site_id );
		wp_clear_scheduled_hook( $silent_mode_alert_for_fluentsmtp_cron_hook );
		delete_option( $silent_mode_alert_for_fluentsmtp_option_name );
	}

	switch_to_blog( $silent_mode_alert_for_fluentsmtp_original_blog_id );
}
