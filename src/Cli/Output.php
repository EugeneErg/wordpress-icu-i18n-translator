<?php

declare(strict_types=1);

namespace EugeneErg\WordPressIcuI18nTranslator\Cli;

/**
 * Where a command writes: the terminal of WP-CLI, or a test.
 */
interface Output
{
    public function line(string $text): void;

    public function warning(string $text): void;

    public function success(string $text): void;

    /**
     * Says what went wrong and ends the command with a failure.
     */
    public function error(string $text): never;
}
