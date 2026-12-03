<?php

declare(strict_types=1);

namespace Tests;

use Closure;
use RuntimeException;

use function is_array;
use function is_int;
use function is_string;

/**
 * wp_die() in a test: an exception instead of a page and an exit.
 *
 * @internal
 */
final class WpDie extends RuntimeException
{
    /**
     * @return Closure(mixed, mixed=, mixed=): never
     */
    public static function handler(): Closure
    {
        return static function (mixed $message, mixed $title = '', mixed $args = []): never {
            $code = is_array($args) && is_int($args['response'] ?? null) ? $args['response'] : 500;

            throw new self(is_string($message) ? $message : '', $code);
        };
    }
}
