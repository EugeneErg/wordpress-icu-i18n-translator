<?php

declare(strict_types=1);

namespace EugeneErg\WordPressIcuI18nTranslator\Cli;

use Psr\Log\AbstractLogger;
use Stringable;

use function in_array;
use function is_string;

/**
 * What the translator tells while a command runs, as warnings of the command: a provider that fails, though the next one
 * translates. Each is shown once: a wrong key fails for every file.
 */
final class OutputLogger extends AbstractLogger
{
    /**
     * @var list<string>
     */
    private array $shown = [];

    public function __construct(private readonly Output $output)
    {
    }

    /**
     * @param array<mixed> $context
     */
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        $text = (string) $message;

        foreach ($context as $name => $value) {
            $text = is_string($value) ? str_replace('{' . $name . '}', $value, $text) : $text;
        }

        if (!in_array($text, $this->shown, true)) {
            $this->shown[] = $text;
            $this->output->warning($text);
        }
    }
}
