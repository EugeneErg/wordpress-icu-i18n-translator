<?php

declare(strict_types=1);

namespace EugeneErg\WordPressIcuI18nTranslator\Database;

use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;
use RuntimeException;

/**
 * The database of the site cannot keep the translator's tables.
 */
final class DatabaseException extends RuntimeException implements TranslatorExceptionInterface
{
}
