<?php

/*
 * The tests run in WordPress itself, with its test suite (wp-phpunit): the plugin is loaded as a must-use
 * plugin, the database is a real MySQL or MariaDB. WP_MULTISITE=1 runs them on a network.
 */

declare(strict_types=1);

use WP_CLI\Runner;

require dirname(__DIR__) . '/vendor/autoload.php';

// WordPress as WP-CLI runs it, where the plugin's commands live; with the functions WP-CLI's classes call
define('WP_CLI', true);
define('WP_CLI_ROOT', dirname(__DIR__) . '/vendor/wp-cli/wp-cli');

require_once WP_CLI_ROOT . '/php/utils.php';

require_once WP_CLI_ROOT . '/php/dispatcher.php';

// the runner with WP-CLI's default settings, as "wp" starts it
(static function (): void {
    $runner = WP_CLI::get_runner();

    if ($runner instanceof Runner) {
        (new ReflectionProperty($runner, 'config'))->setValue($runner, WP_CLI::get_configurator()->to_array()[0]);
    }
})();

putenv('WP_PHPUNIT__TESTS_CONFIG=' . __DIR__ . '/wp-tests-config.php');

$tests = dirname(__DIR__) . '/vendor/wp-phpunit/wp-phpunit';

require_once $tests . '/includes/functions.php';

tests_add_filter('muplugins_loaded', static function (): void {
    require dirname(__DIR__) . '/wordpress-icu-i18n-translator.php';
});

require $tests . '/includes/bootstrap.php';
