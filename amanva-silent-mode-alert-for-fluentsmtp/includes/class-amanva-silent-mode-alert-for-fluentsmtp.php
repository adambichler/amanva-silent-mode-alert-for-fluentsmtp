<?php
/**
 * Kernklasse für Prüfungen des stillen Modus und FluentSMTP-Benachrichtigungen.
 *
 * @package AmanvaSilentModeAlertForFluentSMTP
 */

namespace AmanvaSilentModeAlertForFluentSMTP;

use DateTimeImmutable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prüft den stillen Modus von FluentSMTP und versendet wiederkehrende Benachrichtigungen.
 */
class AmanvaSilentModeAlert {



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
	public static function instance() {
		if ( ! self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Registers plugin hooks.
	 *
	 * @return void
	 */
	public function register() {
        // phpcs:ignore WordPress.WP.CronInterval.ChangeDetected -- Interval is user-configurable between 1 and 1440 minutes by design.
		add_filter( 'cron_schedules', array( $this, 'add_cron_schedule' ) );
		add_action( self::CRON_HOOK, array( $this, 'check_silent_mode' ) );
		add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_post_amanva_silent_mode_alert_for_fluentsmtp_test', array( $this, 'handle_test_notification' ) );
		add_action( 'admin_notices', array( $this, 'show_missing_channel_notice' ) );
		add_action( 'update_option_' . self::OPTION, array( $this, 'reschedule_cron' ), 10, 2 );
	}

	/**
	 * Schedules the initial check when the plugin is activated.
	 *
	 * @return void
	 */
	public static function activate() {
		if ( ! get_option( self::OPTION ) ) {
			add_option( self::OPTION, self::defaults() );
		}

        // phpcs:ignore WordPress.WP.CronInterval.ChangeDetected -- Interval is user-configurable between 1 and 1440 minutes by design.
		add_filter( 'cron_schedules', array( self::instance(), 'add_cron_schedule' ) );
		self::schedule();
	}

	/**
	 * Clears the plugin's scheduled check when it is deactivated.
	 *
	 * @return void
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Returns default plugin settings.
	 *
	 * @return array
	 */
	private static function defaults() {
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
	private function settings() {
		$settings = wp_parse_args( (array) get_option( self::OPTION, array() ), self::defaults() );

		if ( ! empty( $settings['snooze_until'] ) && (int) $settings['snooze_until'] <= time() ) {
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
	public function add_cron_schedule( $schedules ) {
		$interval                         = max( 1, min( 1440, absint( $this->settings()['interval'] ) ) );
		$schedules[ self::CRON_SCHEDULE ] = array(
			'interval' => $interval * MINUTE_IN_SECONDS,
			/* translators: %d: interval in minutes between silent mode checks. */
			'display'  => sprintf( __( 'Alle %d Minuten', 'amanva-silent-mode-alert-for-fluentsmtp' ), $interval ),
		);

		return $schedules;
	}

	/**
	 * Schedules one recurring check using the current interval.
	 *
	 * @return void
	 */
	private static function schedule() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, self::CRON_SCHEDULE, self::CRON_HOOK );
		}
	}

	/**
	 * Registers the settings and sanitization callback.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			'amanva_silent_mode_alert_for_fluentsmtp',
			self::OPTION,
			array(
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * Sanitizes settings submitted from the plugin settings page.
	 *
	 * Pure callback: the cron reschedule happens in the
	 * `update_option_{$option}` hook after the option is saved.
	 *
	 * @param mixed $input Submitted settings.
	 * @return array{interval: int, snooze_until: int}
	 */
	public function sanitize_settings( $input ) {
		$input        = is_array( $input ) ? $input : array();
		$interval     = isset( $input['interval'] ) ? absint( $input['interval'] ) : self::DEFAULT_INTERVAL;
		$interval     = max( 1, min( 1440, $interval ) );
		$snooze_until = 0;

		if ( ! empty( $input['snooze_until'] ) ) {
			$date = DateTimeImmutable::createFromFormat(
				'Y-m-d\\TH:i',
				sanitize_text_field( $input['snooze_until'] ),
				wp_timezone()
			);

			if ( $date instanceof DateTimeImmutable && $date->getTimestamp() > time() ) {
				$snooze_until = $date->getTimestamp();
			}
		}

		return array(
			'interval'     => $interval,
			'snooze_until' => $snooze_until,
		);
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
	public function reschedule_cron( $old_value, $new_value ) {
		$old_interval = isset( $old_value['interval'] ) ? absint( $old_value['interval'] ) : self::DEFAULT_INTERVAL;
		$new_interval = isset( $new_value['interval'] ) ? absint( $new_value['interval'] ) : self::DEFAULT_INTERVAL;

		if ( $old_interval === $new_interval ) {
			return;
		}

		wp_clear_scheduled_hook( self::CRON_HOOK );
		wp_schedule_event( time() + MINUTE_IN_SECONDS, self::CRON_SCHEDULE, self::CRON_HOOK );
	}

	/**
	 * Adds the plugin settings screen.
	 *
	 * @return void
	 */
	public function add_settings_page() {
		add_options_page(
			__( 'Amanva - Silent Mode Alert for FluentSMTP', 'amanva-silent-mode-alert-for-fluentsmtp' ),
			__( 'Silent Mode Alert', 'amanva-silent-mode-alert-for-fluentsmtp' ),
			'manage_options',
			'amanva-silent-mode-alert-for-fluentsmtp',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Renders the plugin settings screen.
	 *
	 * @return void
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings = $this->settings();
		$snooze   = '';
		if ( ! empty( $settings['snooze_until'] ) ) {
			$snooze = wp_date( 'Y-m-d\\TH:i', (int) $settings['snooze_until'], wp_timezone() );
		}

		// Result flag set by handle_test_notification() after a nonce-verified POST redirect.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display flag set by the plugin's own nonce-protected redirect.
		$test_result = isset( $_GET['amanva_silent_mode_alert_for_fluentsmtp_test'] )
			? sanitize_key( wp_unslash( $_GET['amanva_silent_mode_alert_for_fluentsmtp_test'] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display flag from the plugin's own nonce-protected redirect.
			: '';
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'Amanva - Silent Mode Alert for FluentSMTP', 'amanva-silent-mode-alert-for-fluentsmtp' ); ?></h1>
			<?php if ( 'success' === $test_result ) : ?>
				<div class="notice notice-success is-dismissible">
					<p><?php echo esc_html__( 'Die Testbenachrichtigung wurde an alle aktiven FluentSMTP-Kanäle gesendet.', 'amanva-silent-mode-alert-for-fluentsmtp' ); ?></p>
				</div>
			<?php elseif ( 'no_channels' === $test_result ) : ?>
				<div class="notice notice-error">
					<p><?php echo esc_html__( 'Die Testbenachrichtigung konnte nicht gesendet werden, weil kein aktiver FluentSMTP-Kanal konfiguriert ist.', 'amanva-silent-mode-alert-for-fluentsmtp' ); ?></p>
				</div>
			<?php elseif ( 'unavailable' === $test_result ) : ?>
				<div class="notice notice-error">
					<p><?php echo esc_html__( 'Die Testbenachrichtigung konnte nicht gesendet werden, weil FluentSMTP nicht verfügbar ist.', 'amanva-silent-mode-alert-for-fluentsmtp' ); ?></p>
				</div>
			<?php endif; ?>
			<form method="post" action="options.php">
				<?php settings_fields( 'amanva_silent_mode_alert_for_fluentsmtp' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label
								for="amanva-silent-mode-alert-for-fluentsmtp-interval"><?php echo esc_html__( 'Prüfintervall', 'amanva-silent-mode-alert-for-fluentsmtp' ); ?></label>
						</th>
						<td>
							<input id="amanva-silent-mode-alert-for-fluentsmtp-interval"
								name="<?php echo esc_attr( self::OPTION ); ?>[interval]" type="number" min="1" max="1440"
								value="<?php echo esc_attr( $settings['interval'] ); ?>" />
							<span><?php echo esc_html__( 'Minuten', 'amanva-silent-mode-alert-for-fluentsmtp' ); ?></span>
						</td>
					</tr>
					<tr>
						<th scope="row"><label
								for="amanva-silent-mode-alert-for-fluentsmtp-snooze"><?php echo esc_html__( 'Benachrichtigungen deaktivieren bis', 'amanva-silent-mode-alert-for-fluentsmtp' ); ?></label>
						</th>
						<td>
							<input id="amanva-silent-mode-alert-for-fluentsmtp-snooze"
								name="<?php echo esc_attr( self::OPTION ); ?>[snooze_until]" type="datetime-local"
								value="<?php echo esc_attr( $snooze ); ?>" />
							<p class="description">
								<?php echo esc_html__( 'Leer lassen, um Benachrichtigungen sofort zu aktivieren. Es wird die Zeitzone der Website verwendet.', 'amanva-silent-mode-alert-for-fluentsmtp' ); ?>
							</p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="amanva_silent_mode_alert_for_fluentsmtp_test" />
				<?php wp_nonce_field( 'amanva_silent_mode_alert_for_fluentsmtp_test' ); ?>
				<?php submit_button( esc_html__( 'Testbenachrichtigung senden', 'amanva-silent-mode-alert-for-fluentsmtp' ), 'secondary', 'submit', false ); ?>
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
	public function check_silent_mode() {
		if ( ! function_exists( 'fluentMailGetSettings' ) || ! class_exists( 'FluentMail\\App\\Services\\Notification\\Manager' ) || ! class_exists( 'FluentMail\\App\\Services\\NotificationHelper' ) ) {
			return;
		}

		$fluent_settings = fluentMailGetSettings( array(), false );
		if ( empty( $fluent_settings['misc']['simulate_emails'] ) || 'yes' !== $fluent_settings['misc']['simulate_emails'] ) {
			return;
		}

		$settings = $this->settings();
		if ( ! empty( $settings['snooze_until'] ) && (int) $settings['snooze_until'] > time() ) {
			return;
		}

		$this->clear_expired_snooze();

		$manager  = new \FluentMail\App\Services\Notification\Manager();
		$channels = $manager->getActiveChannels();
		if ( ! $channels ) {
			return;
		}

		$message = sprintf(
			/* translators: %s: site home URL. */
			__( 'Der stille Modus von FluentSMTP ist auf %s weiterhin aktiv. E-Mails werden derzeit nicht versendet.', 'amanva-silent-mode-alert-for-fluentsmtp' ),
			home_url( '/' )
		);

		foreach ( $channels as $channel ) {
			$this->send_to_channel( $channel, $message );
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
	private function clear_expired_snooze() {
		$stored = (array) get_option( self::OPTION, array() );

		if ( ! empty( $stored['snooze_until'] ) && (int) $stored['snooze_until'] <= time() ) {
			$stored['snooze_until'] = 0;
			update_option( self::OPTION, $stored );
		}
	}

	/**
	 * Sends a test notification to all active Fluent SMTP channels.
	 *
	 * @return void
	 */
	public function handle_test_notification() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Du bist nicht berechtigt, Testbenachrichtigungen zu senden.', 'amanva-silent-mode-alert-for-fluentsmtp' ) );
		}

		check_admin_referer( 'amanva_silent_mode_alert_for_fluentsmtp_test' );

		$result = 'unavailable';
		if ( function_exists( 'fluentMailGetSettings' ) && class_exists( 'FluentMail\\App\\Services\\Notification\\Manager' ) && class_exists( 'FluentMail\\App\\Services\\NotificationHelper' ) ) {
			$manager  = new \FluentMail\App\Services\Notification\Manager();
			$channels = $manager->getActiveChannels();

			if ( $channels ) {
				$message = sprintf(
					/* translators: %s: site home URL. */
					__( 'Testbenachrichtigung zum stillen Modus von FluentSMTP auf %s. E-Mails werden derzeit nicht versendet.', 'amanva-silent-mode-alert-for-fluentsmtp' ),
					home_url( '/' )
				);

				foreach ( $channels as $channel ) {
					$this->send_to_channel( $channel, $message );
				}

				$result = 'success';
			} else {
				$result = 'no_channels';
			}
		}

		$redirect = wp_get_referer();
		if ( ! $redirect ) {
			$redirect = admin_url( 'options-general.php?page=amanva-silent-mode-alert-for-fluentsmtp' );
		}

		wp_safe_redirect( add_query_arg( 'amanva_silent_mode_alert_for_fluentsmtp_test', $result, $redirect ) );
		exit;
	}

	/**
	 * Delivers a reminder through one Fluent SMTP notification channel.
	 *
	 * @param array{driver?: string, settings?: array<string, mixed>} $channel Active channel data.
	 * @param string                                                  $message Reminder message.
	 * @return void
	 */
	private function send_to_channel( $channel, $message ) {
		$driver           = isset( $channel['driver'] ) ? $channel['driver'] : '';
		$channel_settings = isset( $channel['settings'] ) && is_array( $channel['settings'] ) ? $channel['settings'] : array();
		$helper           = 'FluentMail\\App\\Services\\NotificationHelper';

		if ( 'telegram' === $driver ) {
			$helper::sendFailedNotificationTele(
				array(
					'token_id'      => isset( $channel_settings['token'] ) ? $channel_settings['token'] : '',
					'provider'      => 'Fluent SMTP',
					'error_message' => $message,
				)
			);
		} elseif ( 'slack' === $driver && ! empty( $channel_settings['webhook_url'] ) ) {
			$helper::sendSlackMessage( $message, $channel_settings['webhook_url'], false );
		} elseif ( 'discord' === $driver && ! empty( $channel_settings['webhook_url'] ) ) {
			$helper::sendDiscordMessage( $message, $channel_settings['webhook_url'], false );
		} elseif ( 'pushover' === $driver && ! empty( $channel_settings['api_token'] ) && ! empty( $channel_settings['user_key'] ) ) {
			$helper::sendPushoverMessage( $message, $channel_settings['api_token'], $channel_settings['user_key'], false, 1 );
		}
	}

	/**
	 * Shows an admin dashboard warning when silent mode has no delivery channel.
	 *
	 * @return void
	 */
	public function show_missing_channel_notice() {
		if ( ! current_user_can( 'manage_options' ) || ! function_exists( 'fluentMailGetSettings' ) ) {
			return;
		}

		$screen = get_current_screen();
		if ( ! $screen || 'dashboard' !== $screen->base ) {
			return;
		}

		$fluent_settings = fluentMailGetSettings( array(), false );
		if ( empty( $fluent_settings['misc']['simulate_emails'] ) || 'yes' !== $fluent_settings['misc']['simulate_emails'] || ! class_exists( 'FluentMail\\App\\Services\\Notification\\Manager' ) ) {
			return;
		}

		$manager = new \FluentMail\App\Services\Notification\Manager();
		if ( $manager->getActiveChannels() ) {
			return;
		}
		?>
		<div class="notice notice-error" role="alert">
			<p>
				<?php
				echo wp_kses_post(
					sprintf(
						/* translators: %s: URL of the Fluent SMTP notification settings page. */
						__( '<strong>Achtung:</strong> Der stille Modus von FluentSMTP ist aktiv, aber kein Benachrichtigungskanal ist konfiguriert. <a href="%s">Konfiguriere einen Kanal</a>, um Erinnerungen zu erhalten.', 'amanva-silent-mode-alert-for-fluentsmtp' ),
						esc_url( admin_url( 'options-general.php?page=fluent-mail#/notification-settings' ) )
					)
				);
				?>
			</p>
		</div>
		<?php
	}
}
