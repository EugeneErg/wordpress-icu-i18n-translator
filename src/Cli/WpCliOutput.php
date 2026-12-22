<?php

declare(strict_types=1);

namespace EugeneErg\WordPressIcuI18nTranslator\Cli;

use WP_CLI;
use WP_CLI\ExitException;

/**
 * The terminal of WP-CLI.
 */
final readonly class WpCliOutput implements Output
{
    public function line(string $text): void
    {
        WP_CLI::log($text);
    }

    public function warning(string $text): void
    {
        WP_CLI::warning($text);
    }

    public function success(string $text): void
    {
        WP_CLI::success($text);
    }

    /**
     * @throws ExitException instead of exiting, where WP-CLI catches the exit (WP_CLI::runcommand)
     */
    public function error(string $text): never
    {
        WP_CLI::error($text, false);
        WP_CLI::halt(1);
    }
}
