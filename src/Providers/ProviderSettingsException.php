<?php

declare(strict_types=1);

namespace EugeneErg\WordPressIcuI18nTranslator\Providers;

use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;
use RuntimeException;

/**
 * A provider of wp-config.php that cannot be made: a setting or its package is missing.
 */
final class ProviderSettingsException extends RuntimeException implements TranslatorExceptionInterface
{
}
