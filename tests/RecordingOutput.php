<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\WordPressIcuI18nTranslator\Cli\Output;
use RuntimeException;

/**
 * What a command wrote, for a test; an error ends the command with an exception, as WP-CLI ends it.
 *
 * @internal
 */
final class RecordingOutput implements Output
{
    public const FAILED = 'The command failed.';

    /**
     * @var list<string>
     */
    public array $lines = [];

    /**
     * @var list<string>
     */
    public array $warnings = [];

    /**
     * @var list<string>
     */
    public array $successes = [];

    /**
     * @var list<string>
     */
    public array $errors = [];

    public function line(string $text): void
    {
        $this->lines[] = $text;
    }

    public function warning(string $text): void
    {
        $this->warnings[] = $text;
    }

    public function success(string $text): void
    {
        $this->successes[] = $text;
    }

    public function error(string $text): never
    {
        $this->errors[] = $text;

        throw new RuntimeException(self::FAILED);
    }
}
