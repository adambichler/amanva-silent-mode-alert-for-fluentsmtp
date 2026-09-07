<?php

/**
 * Core class for silent mode checks and FluentSMTP notifications.
 *
 * @package AmanvaSilentModeAlertForFluentSMTP
 */

namespace AmanvaSilentModeAlertForFluentSMTP;

use DateTimeImmutable;

if (! defined('ABSPATH')) {
	exit;
}

/**
 * Checks FluentSMTP silent mode and sends recurring notifications.
 */
class AmanvaSilentModeAlert
{



	const OPTION           = 'amanva_silent_mode_alert_for_fluentsmtp_settings';
	const CRON_HOOK        = 'amanva_silent_mode_alert_for_fluentsmtp_check';
	const CRON_SCHEDULE    = 'amanva_silent_mode_alert_for_fluentsmtp_interval';
	const DEFAULT_INTERVAL = 15;

	/**
	 * Shared plugin instance.
	 *
	 * @var self|null
	 */
	private static $instance;

	/**
	 * Returns the shared plugin instance.
	 *
	 * @return self
	 */
	public static function instance()
	{
		if (! self::$instance) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Registers plugin hooks.
	 *
	 * @return void
	 */
	public function register()
	{
		// phpcs:ignore WordPress.WP.CronInterval.ChangeDetected -- Interval is user-configurable between 1 and 1440 minutes by design.
		add_filter('cron_schedules', array($this, 'add_cron_schedule'));
		add_action(self::CRON_HOOK, array($this, 'check_silent_mode'));
		add_action('admin_menu', array($this, 'add_settings_page'));
		add_action('admin_init', array($this, 'register_settings'));
		add_action('admin_post_amanva_silent_mode_alert_for_fluentsmtp_test', array($this, 'handle_test_notification'));
		add_action('admin_notices', array($this, 'show_missing_channel_notice'));
		add_action('update_option_' . self::OPTION, array($this, 'reschedule_cron'), 10, 2);
	}

	/**
	 * Schedules the initial check when the plugin is activated.
	 *
	 * @return void
	 */
	public static function activate()
	{
		if (! get_option(self::OPTION)) {
			add_option(self::OPTION, self::defaults());
		}

		// phpcs:ignore WordPress.WP.CronInterval.ChangeDetected -- Interval is user-configurable between 1 and 1440 minutes by design.
		add_filter('cron_schedules', array(self::instance(), 'add_cron_schedule'));
		self::schedule();
	}

	/**
	 * Clears the plugin's scheduled check when it is deactivated.
	 *
	 * @return void
	 */
	public static function deactivate()
	{
		wp_clear_scheduled_hook(self::CRON_HOOK);
	}

	/**
	 * Returns default plugin settings.
	 *
	 * @return array
	 */
	private static function defaults()
	{
		return array(
			'interval'     => self::DEFAULT_INTERVAL,
			'snooze_until' => 0,
		);
	}

	/**
	 * Returns sanitized settings with defaults applied.
	 *
	 * Read-only: an expired snooze is treated as inactive without
	 * writing to the database. The persisted value is cleaned up
	 * inside the cron handler instead.
	 *
	 * @return array{interval: int, snooze_until: int}
	 */
	private function settings()
	{
		$settings = wp_parse_args((array) get_option(self::OPTION, array()), self::defaults());

		if (! empty($settings['snooze_until']) && (int) $settings['snooze_until'] <= time()) {
			$settings['snooze_until'] = 0;
		}

		return $settings;
	}

	/**
	 * Adds the configured recurring interval to WP-Cron.
	 *
	 * @param array $schedules Existing cron schedules.
	 * @return array
	 */
	public function add_cron_schedule($schedules)
	{
		$interval                         = max(1, min(1440, absint($this->settings()['interval'])));
		$schedules[self::CRON_SCHEDULE] = array(
			'interval' => $interval * MINUTE_IN_SECONDS,
			/* translators: %d: interval in minutes between silent mode checks. */
			'display'  => sprintf(__('Every %d minutes', 'amanva-silent-mode-alert-for-fluentsmtp'), $interval),
		);

		return $schedules;
	}

	/**
	 * Schedules one recurring check using the current interval.
	 *
	 * @return void
	 */
	private static function schedule()
	{
		if (! wp_next_scheduled(self::CRON_HOOK)) {
			wp_schedule_event(time() + MINUTE_IN_SECONDS, self::CRON_SCHEDULE, self::CRON_HOOK);
		}
	}

	/**
	 * Registers the settings and sanitization callback.
	 *
	 * @return void
	 */
	public function register_settings()
	{
		register_setting(
			'amanva_silent_mode_alert_for_fluentsmtp',
			self::OPTION,
			array(
				'sanitize_callback' => array($this, 'sanitize_settings'),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * Sanitizes settings submitted from the plugin settings page.
	 *
	 * Invalid notification pauses are rejected while preserving the stored
	 * settings; cron rescheduling happens after a successful option update.
	 *
	 * @param mixed $input Submitted settings.
	 * @return array{interval: int, snooze_until: int}
	 */
	public function sanitize_settings($input)
	{
		$input           = is_array($input) ? $input : array();
		$interval        = isset($input['interval']) ? absint($input['interval']) : self::DEFAULT_INTERVAL;
		$interval        = max(1, min(1440, $interval));
		$snooze_until    = 0;
		$stored_settings = wp_parse_args((array) get_option(self::OPTION, array()), self::defaults());

		if (! empty($input['snooze_until'])) {
			$snooze_input = sanitize_text_field($input['snooze_until']);
			$timestamp    = preg_match('/^\d+$/D', $snooze_input) ? absint($snooze_input) : 0;

			if (! $timestamp) {
				$date      = $this->parse_snooze_until($snooze_input);
				$timestamp = $date ? $date->getTimestamp() : 0;
			}

			if (
				$timestamp > time()
			) {
				$snooze_until = $timestamp;
			} else {
				add_settings_error(
					self::OPTION,
					'invalid_snooze_until',
					__('Please enter a future date and time for the notification pause.', 'amanva-silent-mode-alert-for-fluentsmtp'),
					'error'
				);

				return $stored_settings;
			}
		}

		return array(
			'interval'     => $interval,
			'snooze_until' => $snooze_until,
		);
	}

	/**
	 * Parses the browser's local date-time value in the website timezone.
	 *
	 * @param string $snooze_input Submitted local date-time value.
	 * @return DateTimeImmutable|false
	 */
	private function parse_snooze_until($snooze_input)
	{
		$matches = array();
		if (! preg_match('/^(\\d{4}-\\d{2}-\\d{2})T(\\d{2}:\\d{2})(?::(\\d{2})(?:\\.(\\d{1,6}))?)?$/D', $snooze_input, $matches)) {
			return false;
		}

		$seconds      = isset($matches[3]) && '' !== $matches[3] ? $matches[3] : '00';
		$microseconds = isset($matches[4]) ? str_pad($matches[4], 6, '0') : '000000';
		$normalized   = $matches[1] . ' ' . $matches[2] . ':' . $seconds . '.' . $microseconds;
		$date         = false;

		try {
			$date = new DateTimeImmutable($snooze_input, wp_timezone());
		} catch (\Exception $exception) {
			return false;
		}

		if ($date->format('Y-m-d H:i:s.u') !== $normalized) {
			return false;
		}

		return $date;
	}

	/**
	 * Reschedules the recurring check after the settings option is updated.
	 *
	 * Hooked to `update_option_{$option}` so it runs only when the
	 * stored value actually changes, regardless of who updated it.
	 *
	 * @param array $old_value Previously stored settings.
	 * @param array $new_value Newly stored settings.
	 * @return void
	 */
	public function reschedule_cron($old_value, $new_value)
	{
		$old_interval = isset($old_value['interval']) ? absint($old_value['interval']) : self::DEFAULT_INTERVAL;
		$new_interval = isset($new_value['interval']) ? absint($new_value['interval']) : self::DEFAULT_INTERVAL;

		if ($old_interval === $new_interval) {
			return;
		}

		wp_clear_scheduled_hook(self::CRON_HOOK);
		wp_schedule_event(time() + MINUTE_IN_SECONDS, self::CRON_SCHEDULE, self::CRON_HOOK);
	}

	/**
	 * Adds the plugin settings screen.
	 *
	 * @return void
	 */
	public function add_settings_page()
	{
		add_options_page(
			_x('Amanva - Silent Mode Alert for FluentSMTP', 'Settings page title', 'amanva-silent-mode-alert-for-fluentsmtp'),
			__('Silent Mode Alert', 'amanva-silent-mode-alert-for-fluentsmtp'),
			'manage_options',
			'amanva-silent-mode-alert-for-fluentsmtp',
			array($this, 'render_settings_page')
		);
	}

	/**
	 * Adds a link to the plugin settings on the Plugins screen.
	 *
	 * @param array $links Existing plugin action links.
	 * @return array
	 */
	public function add_settings_link($links)
	{
		$settings_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url(admin_url('options-general.php?page=amanva-silent-mode-alert-for-fluentsmtp')),
			esc_html__('Settings', 'amanva-silent-mode-alert-for-fluentsmtp')
		);

		array_unshift($links, $settings_link);

		return $links;
	}

	/**
	 * Renders the plugin settings screen.
	 *
	 * @return void
	 */
	public function render_settings_page()
	{
		if (! current_user_can('manage_options')) {
			return;
		}

		$settings = $this->settings();
		$snooze   = '';
		if (! empty($settings['snooze_until'])) {
			$snooze = wp_date('Y-m-d\\TH:i', (int) $settings['snooze_until'], wp_timezone());
		}

		// Result flag set by handle_test_notification() after a nonce-verified POST redirect.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display flag set by the plugin's own nonce-protected redirect.
		$test_result = isset($_GET['amanva_silent_mode_alert_for_fluentsmtp_test'])
			? sanitize_key(wp_unslash($_GET['amanva_silent_mode_alert_for_fluentsmtp_test'])) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display flag from the plugin's own nonce-protected redirect.
			: '';
?>
		<div class="wrap">
			<h1><?php echo esc_html_x('Amanva - Silent Mode Alert for FluentSMTP', 'Settings page title', 'amanva-silent-mode-alert-for-fluentsmtp'); ?>
			</h1>
			<?php if ('success' === $test_result) : ?>
				<div class="notice notice-success is-dismissible">
					<p><?php echo esc_html__('The test notification was sent to all active FluentSMTP channels.', 'amanva-silent-mode-alert-for-fluentsmtp'); ?>
					</p>
				</div>
			<?php elseif ('no_channels' === $test_result) : ?>
				<div class="notice notice-error">
					<p><?php echo esc_html__('The test notification could not be sent because no active FluentSMTP channel is configured.', 'amanva-silent-mode-alert-for-fluentsmtp'); ?>
					</p>
				</div>
			<?php elseif ('unavailable' === $test_result) : ?>
				<div class="notice notice-error">
					<p><?php echo esc_html__('The test notification could not be sent because FluentSMTP is unavailable.', 'amanva-silent-mode-alert-for-fluentsmtp'); ?>
					</p>
				</div>
			<?php endif; ?>
			<form method="post" action="options.php">
				<?php settings_fields('amanva_silent_mode_alert_for_fluentsmtp'); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label
								for="amanva-silent-mode-alert-for-fluentsmtp-interval"><?php echo esc_html__('Check interval', 'amanva-silent-mode-alert-for-fluentsmtp'); ?></label>
						</th>
						<td>
							<input id="amanva-silent-mode-alert-for-fluentsmtp-interval"
								name="<?php echo esc_attr(self::OPTION); ?>[interval]" type="number" min="1" max="1440"
								value="<?php echo esc_attr($settings['interval']); ?>" />
							<span><?php echo esc_html__('Minutes', 'amanva-silent-mode-alert-for-fluentsmtp'); ?></span>
						</td>
					</tr>
					<tr>
						<th scope="row"><label
								for="amanva-silent-mode-alert-for-fluentsmtp-snooze"><?php echo esc_html__('Disable notifications until', 'amanva-silent-mode-alert-for-fluentsmtp'); ?></label>
						</th>
						<td>
							<input id="amanva-silent-mode-alert-for-fluentsmtp-snooze"
								name="<?php echo esc_attr(self::OPTION); ?>[snooze_until]" type="datetime-local"
								value="<?php echo esc_attr($snooze); ?>" />
							<p class="description">
								<?php echo esc_html__('Leave empty to enable notifications immediately. The website timezone is used.', 'amanva-silent-mode-alert-for-fluentsmtp'); ?>
							</p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
			<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
				<input type="hidden" name="action" value="amanva_silent_mode_alert_for_fluentsmtp_test" />
				<?php wp_nonce_field('amanva_silent_mode_alert_for_fluentsmtp_test'); ?>
				<?php submit_button(esc_html__('Send test notification', 'amanva-silent-mode-alert-for-fluentsmtp'), 'secondary', 'submit', false); ?>
			</form>
		</div>
	<?php
	}

	/**
	 * Checks silent mode and sends a reminder to each active Fluent SMTP channel.
	 *
	 * Also clears a persisted snooze timestamp once it has expired; this is
	 * the single write-capable context for option cleanup.
	 *
	 * @return void
	 */
	public function check_silent_mode()
	{
		if (! function_exists('fluentMailGetSettings') || ! class_exists('FluentMail\\App\\Services\\Notification\\Manager') || ! class_exists('FluentMail\\App\\Services\\NotificationHelper')) {
			return;
		}

		$fluent_settings = fluentMailGetSettings(array(), false);
		if (empty($fluent_settings['misc']['simulate_emails']) || 'yes' !== $fluent_settings['misc']['simulate_emails']) {
			return;
		}

		$settings = $this->settings();
		if (! empty($settings['snooze_until']) && (int) $settings['snooze_until'] > time()) {
			return;
		}

		$this->clear_expired_snooze();

		$manager  = new \FluentMail\App\Services\Notification\Manager();
		$channels = $manager->getActiveChannels();
		if (! $channels) {
			return;
		}

		$message = sprintf(
			/* translators: %s: site home URL. */
			__('FluentSMTP silent mode is still enabled on %s. Emails are currently not being sent.', 'amanva-silent-mode-alert-for-fluentsmtp'),
			home_url('/')
		);

		foreach ($channels as $channel) {
			$this->send_to_channel($channel, $message);
		}
	}

	/**
	 * Removes an expired snooze timestamp from the stored settings.
	 *
	 * Only called from the cron handler so that option writes stay
	 * out of read-only and frontend paths.
	 *
	 * @return void
	 */
	private function clear_expired_snooze()
	{
		$stored = (array) get_option(self::OPTION, array());

		if (! empty($stored['snooze_until']) && (int) $stored['snooze_until'] <= time()) {
			$stored['snooze_until'] = 0;
			update_option(self::OPTION, $stored);
		}
	}

	/**
	 * Sends a test notification to all active Fluent SMTP channels.
	 *
	 * @return void
	 */
	public function handle_test_notification()
	{
		if (! current_user_can('manage_options')) {
			wp_die(esc_html__('You are not authorized to send test notifications.', 'amanva-silent-mode-alert-for-fluentsmtp'));
		}

		check_admin_referer('amanva_silent_mode_alert_for_fluentsmtp_test');

		$result = 'unavailable';
		if (function_exists('fluentMailGetSettings') && class_exists('FluentMail\\App\\Services\\Notification\\Manager') && class_exists('FluentMail\\App\\Services\\NotificationHelper')) {
			$manager  = new \FluentMail\App\Services\Notification\Manager();
			$channels = $manager->getActiveChannels();

			if ($channels) {
				$message = sprintf(
					/* translators: %s: site home URL. */
					__('Test notification for FluentSMTP silent mode on %s. Emails are currently not being sent.', 'amanva-silent-mode-alert-for-fluentsmtp'),
					home_url('/')
				);

				foreach ($channels as $channel) {
					$this->send_to_channel($channel, $message);
				}

				$result = 'success';
			} else {
				$result = 'no_channels';
			}
		}

		$redirect = wp_get_referer();
		if (! $redirect) {
			$redirect = admin_url('options-general.php?page=amanva-silent-mode-alert-for-fluentsmtp');
		}

		wp_safe_redirect(add_query_arg('amanva_silent_mode_alert_for_fluentsmtp_test', $result, $redirect));
		exit;
	}

	/**
	 * Delivers a reminder through one Fluent SMTP notification channel.
	 *
	 * @param array{driver?: string, settings?: array<string, mixed>} $channel Active channel data.
	 * @param string                                                  $message Reminder message.
	 * @return void
	 */
	private function send_to_channel($channel, $message)
	{
		$driver           = isset($channel['driver']) ? $channel['driver'] : '';
		$channel_settings = isset($channel['settings']) && is_array($channel['settings']) ? $channel['settings'] : array();
		$helper           = 'FluentMail\\App\\Services\\NotificationHelper';

		if ('telegram' === $driver) {
			$helper::sendFailedNotificationTele(
				array(
					'token_id'      => isset($channel_settings['token']) ? $channel_settings['token'] : '',
					'provider'      => 'Fluent SMTP',
					'error_message' => $message,
				)
			);
		} elseif ('slack' === $driver && ! empty($channel_settings['webhook_url'])) {
			$helper::sendSlackMessage($message, $channel_settings['webhook_url'], false);
		} elseif ('discord' === $driver && ! empty($channel_settings['webhook_url'])) {
			$helper::sendDiscordMessage($message, $channel_settings['webhook_url'], false);
		} elseif ('pushover' === $driver && ! empty($channel_settings['api_token']) && ! empty($channel_settings['user_key'])) {
			$helper::sendPushoverMessage($message, $channel_settings['api_token'], $channel_settings['user_key'], false, 1);
		}
	}

	/**
	 * Shows an admin dashboard warning when silent mode has no delivery channel.
	 *
	 * @return void
	 */
	public function show_missing_channel_notice()
	{
		if (! current_user_can('manage_options') || ! function_exists('fluentMailGetSettings')) {
			return;
		}

		$screen = get_current_screen();
		if (! $screen || 'dashboard' !== $screen->base) {
			return;
		}

		$fluent_settings = fluentMailGetSettings(array(), false);
		if (empty($fluent_settings['misc']['simulate_emails']) || 'yes' !== $fluent_settings['misc']['simulate_emails'] || ! class_exists('FluentMail\\App\\Services\\Notification\\Manager')) {
			return;
		}

		$manager = new \FluentMail\App\Services\Notification\Manager();
		if ($manager->getActiveChannels()) {
			return;
		}
	?>
		<div class="notice notice-error" role="alert">
			<p>
				<?php
				echo wp_kses_post(
					sprintf(
						/* translators: %s: URL of the Fluent SMTP notification settings page. */
						__('<strong>Attention:</strong> FluentSMTP silent mode is active, but no notification channel is configured. <a href="%s">Configure a channel</a> to receive reminders.', 'amanva-silent-mode-alert-for-fluentsmtp'),
						esc_url(admin_url('options-general.php?page=fluent-mail#/notification-settings'))
					)
				);
				?>
			</p>
		</div>
<?php
	}
}
