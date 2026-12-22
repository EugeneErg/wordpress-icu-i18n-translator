<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\WordPressIcuI18nTranslator\Installer;
use EugeneErg\WordPressIcuI18nTranslator\Services;
use PHPUnit\Framework\TestCase as PhpUnitTestCase;
use RuntimeException;
use Throwable;
use wpdb;

/**
 * A test in the WordPress of the bootstrap, with the translator's tables made anew.
 *
 * Not WP_UnitTestCase, which needs PHPUnit 9; nor its rollback, which the translator could not use anyway:
 * it writes through its own statements, and making tables commits in MySQL. So each test makes the tables
 * and drops them, and takes its filters away.
 *
 * @internal
 */
abstract class TestCase extends PhpUnitTestCase
{
    protected wpdb $wpdb;

    protected Installer $installer;

    protected function setUp(): void
    {
        $wpdb = $GLOBALS['wpdb'] ?? null;
        $this->wpdb = $wpdb instanceof wpdb ? $wpdb : throw new RuntimeException('The bootstrap loads WordPress.');
        $this->installer = new Installer($this->wpdb);
        $this->installer->uninstall();
        $this->installer->install();
    }

    protected function tearDown(): void
    {
        $this->installer->uninstall();

        foreach ([Services::PROVIDERS, Services::FORMATTERS, Services::PATTERNS, Services::GLOSSARY, 'pre_http_request', 'get_available_languages'] as $filter) {
            remove_all_filters($filter);
        }
    }

    /**
     * What a call throws.
     *
     * @template T of Throwable
     *
     * @param callable(): mixed $call
     * @param class-string<T> $class
     *
     * @return T
     */
    protected static function thrown(callable $call, string $class): Throwable
    {
        try {
            $call();
        } catch (Throwable $exception) {
            if ($exception instanceof $class) {
                return $exception;
            }

            throw $exception;
        }

        self::fail("Nothing was thrown, {$class} was expected.");
    }
}
