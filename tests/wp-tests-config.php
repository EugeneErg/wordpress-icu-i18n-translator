<?php

/*
 * The WordPress the tests run in: the core of vendor/roots/wordpress (or WP_CORE_DIR) on the database of the
 * WP_TESTS_DB_* variables. The test suite empties that database: never point it at a site's.
 */

declare(strict_types=1);

$env = static fn (string $name, string $default): string => is_string(getenv($name)) && getenv($name) !== '' ? (string) getenv($name) : $default;

define('ABSPATH', rtrim($env('WP_CORE_DIR', dirname(__DIR__) . '/vendor/roots/wordpress-no-content'), '/') . '/');

// a WordPress has a folder of themes, the core package of the tests none: WordPress would notice it
if (!is_dir(ABSPATH . 'wp-content/themes')) {
    mkdir(ABSPATH . 'wp-content/themes', 0o777, true);
}

define('DB_NAME', $env('WP_TESTS_DB_NAME', 'wordpress_tests'));
define('DB_USER', $env('WP_TESTS_DB_USER', 'wp'));
define('DB_PASSWORD', $env('WP_TESTS_DB_PASSWORD', 'wp'));
define('DB_HOST', $env('WP_TESTS_DB_HOST', '127.0.0.1'));
define('DB_CHARSET', 'utf8mb4');
define('DB_COLLATE', '');
define('WP_TESTS_DOMAIN', 'example.org');
define('WP_TESTS_EMAIL', 'admin@example.org');
define('WP_TESTS_TITLE', 'Test Blog');
define('WP_PHP_BINARY', 'php');
define('WP_DEBUG', true);

$table_prefix = 'wptests_';
