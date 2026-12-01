<?php
/**
 * Exercises settings and cron calculations without a WordPress database.
 */

define('ABSPATH', __DIR__);
define('MINUTE_IN_SECONDS', 60);

/** Returns the in-memory option used by the test. */
function get_option($name, $default = false)
{
	return isset($GLOBALS['test_options'][$name]) ? $GLOBALS['test_options'][$name] : $default;
}

/** Applies defaults in the same order as WordPress. */
function wp_parse_args($args, $defaults = array())
{
	return array_merge($defaults, $args);
}

/** Converts a value to a non-negative integer. */
function absint($value)
{
	return abs((int) $value);
}

/** Returns the untranslated text. */
function __($text, $domain = '')
{
	return $text;
}

/** Sanitizes the simple strings used in these test cases. */
function sanitize_text_field($value)
{
	return trim($value);
}

/** Returns the test site's timezone. */
function wp_timezone()
{
	return new DateTimeZone('Europe/Vienna');
}

/** Records a rejected settings value. */
function add_settings_error($setting, $code, $message, $type = 'error')
{
	$GLOBALS['test_errors'][] = $code;
}

/** Fails the test if two values differ. */
function assert_same($expected, $actual, $message)
{
	if ($expected !== $actual) {
		fwrite(STDERR, $message . ': ' . var_export($actual, true) . PHP_EOL);
		exit(1);
	}
}

set_error_handler(
	/** Turns PHP warnings and deprecations into test failures. */
	function ($severity, $message, $file, $line) {
		throw new ErrorException($message, 0, $severity, $file, $line);
	}
);

require __DIR__ . '/../amanva-silent-mode-alert-for-fluentsmtp/includes/class-amanva-silent-mode-alert-for-fluentsmtp.php';

$plugin = \AmanvaSilentModeAlertForFluentSMTP\AmanvaSilentModeAlert::instance();
$option = $plugin::OPTION;
$GLOBALS['test_options'] = array($option => array('interval' => 15, 'snooze_until' => 0));
$GLOBALS['test_errors'] = array();

assert_same(900, $plugin->add_cron_schedule(array())[$plugin::CRON_SCHEDULE]['interval'], 'Cron interval');
assert_same(array('interval' => 1440, 'snooze_until' => 0), $plugin->sanitize_settings(array('interval' => 2000)), 'Interval upper bound');
assert_same(array('interval' => 1, 'snooze_until' => 0), $plugin->sanitize_settings(array('interval' => 0)), 'Interval lower bound');

$future = (new DateTimeImmutable('+2 days', wp_timezone()))->setTime(12, 30);
assert_same(
	array('interval' => 20, 'snooze_until' => $future->getTimestamp()),
	$plugin->sanitize_settings(array('interval' => 20, 'snooze_until' => $future->format('Y-m-d\TH:i'))),
	'Future pause in site timezone'
);
assert_same(
	$GLOBALS['test_options'][$option],
	$plugin->sanitize_settings(array('interval' => 20, 'snooze_until' => '2025-02-30T12:30')),
	'Invalid pause preserves stored settings'
);
assert_same(array('invalid_snooze_until'), $GLOBALS['test_errors'], 'Invalid pause reports an error');

echo "Compatibility checks passed.\n";
