<?php

/*
 * Plugin Name: Another plugin
 * Description: Brings libraries of its own under the names the zip uses unprefixed in Composer: whatever of
 * them the zip took, the smoke test would fail.
 */

declare(strict_types=1);

namespace Doctrine\DBAL {
    final class DriverManager
    {
        public static function getConnection(): never
        {
            throw new \LogicException('The zip used the Doctrine DBAL of another plugin.');
        }
    }
}

namespace Nyholm\Psr7\Factory {
    final class Psr17Factory
    {
        public function __construct()
        {
            throw new \LogicException('The zip used the Nyholm PSR-7 of another plugin.');
        }
    }
}
