<?php

declare(strict_types=1);

namespace EugeneErg\WordPressIcuI18nTranslator\Cache;

use InvalidArgumentException;
use Psr\SimpleCache\InvalidArgumentException as InvalidCacheArgument;

/**
 * A key PSR-16 does not allow.
 */
final class InvalidKeyException extends InvalidArgumentException implements InvalidCacheArgument
{
}
