<?php

declare(strict_types=1);

namespace EugeneErg\WordPressIcuI18nTranslator\Providers;

use Closure;
use EugeneErg\AmazonIcuI18nTranslator\AmazonTranslator;
use EugeneErg\AmazonIcuI18nTranslator\Auth\Credentials;
use EugeneErg\AmazonIcuI18nTranslator\Auth\StaticCredentials;
use EugeneErg\AmazonIcuI18nTranslator\Client\AmazonClient;
use EugeneErg\AzureIcuI18nTranslator\AzureTranslator;
use EugeneErg\AzureIcuI18nTranslator\Client\AzureClient;
use EugeneErg\DeepLIcuI18nTranslator\Client\DeepLClient;
use EugeneErg\DeepLIcuI18nTranslator\DeepLTranslator;
use EugeneErg\GoogleCloudIcuI18nTranslator\Api\BasicApi;
use EugeneErg\GoogleCloudIcuI18nTranslator\GoogleCloudTranslator;
use EugeneErg\HttpProviderIcuI18nTranslator\Http\HttpJsonClient;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;
use EugeneErg\LibreTranslateIcuI18nTranslator\Client\LibreTranslateClient;
use EugeneErg\LibreTranslateIcuI18nTranslator\LibreTranslateTranslator;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\SimpleCache\CacheInterface;

use function array_filter;
use function array_map;
use function array_values;
use function class_exists;
use function constant;
use function defined;
use function explode;
use function implode;
use function in_array;
use function is_string;
use function trim;

/**
 * The providers wp-config.php sets up, without code — as the zip of the plugin carries them:
 *
 *     define('ICU_I18N_DEEPL_KEY', '…');                   // DeepL; a key ending in ":fx" is the free API
 *     define('ICU_I18N_GOOGLE_KEY', '…');                  // Google Cloud Translation, an API key
 *     define('ICU_I18N_AZURE_KEY', '…');                   // Azure Translator, with ICU_I18N_AZURE_REGION
 *     define('ICU_I18N_AMAZON_ACCESS_KEY', '…');           // Amazon Translate, with ICU_I18N_AMAZON_SECRET_KEY
 *                                                          // and ICU_I18N_AMAZON_REGION
 *     define('ICU_I18N_LIBRETRANSLATE_URL', 'https://…');  // LibreTranslate, with ICU_I18N_LIBRETRANSLATE_KEY
 *     define('ICU_I18N_PROVIDERS', 'deepl,google');        // which ones, in this order: all set up by default
 *
 * Installed with Composer, a provider works once its package is installed too.
 */
final readonly class ConfiguredProviders
{
    public const NAMES = ['deepl', 'google', 'azure', 'amazon', 'libretranslate'];

    /**
     * Which package each provider needs.
     */
    private const PACKAGES = [
        'deepl' => [DeepLTranslator::class, 'eugene-erg/deepl-icu-i18n-translator'],
        'google' => [GoogleCloudTranslator::class, 'eugene-erg/google-cloud-icu-i18n-translator'],
        'azure' => [AzureTranslator::class, 'eugene-erg/azure-icu-i18n-translator'],
        'amazon' => [AmazonTranslator::class, 'eugene-erg/amazon-icu-i18n-translator'],
        'libretranslate' => [LibreTranslateTranslator::class, 'eugene-erg/libretranslate-icu-i18n-translator'],
    ];

    /**
     * The setting each provider is set up by.
     */
    private const KEYS = [
        'deepl' => 'ICU_I18N_DEEPL_KEY',
        'google' => 'ICU_I18N_GOOGLE_KEY',
        'azure' => 'ICU_I18N_AZURE_KEY',
        'amazon' => 'ICU_I18N_AMAZON_ACCESS_KEY',
        'libretranslate' => 'ICU_I18N_LIBRETRANSLATE_URL',
    ];

    /**
     * @var Closure(string): (string|null)
     */
    private Closure $setting;

    /**
     * @var Closure(class-string): bool
     */
    private Closure $installed;

    /**
     * @param Closure(string): (string|null)|null $setting a setting by name; the constants of wp-config.php by default
     * @param Closure(class-string): bool|null $installed whether the package of a provider is there; class_exists() by default
     */
    public function __construct(
        private ClientInterface $http,
        private RequestFactoryInterface&StreamFactoryInterface $factory,
        private CacheInterface $cache,
        Closure|null $setting = null,
        Closure|null $installed = null,
    ) {
        $this->installed = $installed ?? class_exists(...);
        $this->setting = $setting ?? static function (string $name): string|null {
            $value = defined($name) ? constant($name) : null;

            return is_string($value) && $value !== '' ? $value : null;
        };
    }

    /**
     * @return list<TranslatorInterface>
     *
     * @throws ProviderSettingsException when a provider is named or set up but cannot be made
     */
    public function providers(): array
    {
        $providers = [];

        foreach ($this->names() as $name) {
            [$class, $package] = self::PACKAGES[$name];

            if (!($this->installed)($class)) {
                throw new ProviderSettingsException(self::KEYS[$name] . " sets up a provider whose package is not installed: composer require {$package}.");
            }

            $providers[] = $this->make($name);
        }

        return $providers;
    }

    /**
     * @return list<string> ICU_I18N_PROVIDERS, or the providers set up, in the order of NAMES
     *
     * @throws ProviderSettingsException
     */
    private function names(): array
    {
        $listed = ($this->setting)('ICU_I18N_PROVIDERS');

        if ($listed === null) {
            return array_values(array_filter(self::NAMES, fn (string $name): bool => ($this->setting)(self::KEYS[$name]) !== null));
        }

        $names = array_values(array_filter(array_map(trim(...), explode(',', $listed)), static fn (string $name): bool => $name !== ''));

        foreach ($names as $name) {
            if (!in_array($name, self::NAMES, true)) {
                throw new ProviderSettingsException("ICU_I18N_PROVIDERS names \"{$name}\": the providers are " . implode(', ', self::NAMES) . '.');
            }
        }

        return $names;
    }

    /**
     * @throws ProviderSettingsException
     */
    private function make(string $name): TranslatorInterface
    {
        $http = new HttpJsonClient($this->http, $this->factory, $this->factory);

        return match ($name) {
            'deepl' => new DeepLTranslator(new DeepLClient($http, $this->required('ICU_I18N_DEEPL_KEY')), cache: $this->cache),
            'google' => new GoogleCloudTranslator(new BasicApi($http, $this->required('ICU_I18N_GOOGLE_KEY')), cache: $this->cache),
            'azure' => new AzureTranslator(new AzureClient($http, $this->required('ICU_I18N_AZURE_KEY'), ($this->setting)('ICU_I18N_AZURE_REGION')), cache: $this->cache),
            'amazon' => new AmazonTranslator(new AmazonClient(
                $http,
                new StaticCredentials(new Credentials($this->required('ICU_I18N_AMAZON_ACCESS_KEY'), $this->required('ICU_I18N_AMAZON_SECRET_KEY'))),
                $this->required('ICU_I18N_AMAZON_REGION'),
            ), cache: $this->cache),
            default => new LibreTranslateTranslator(new LibreTranslateClient($http, $this->required('ICU_I18N_LIBRETRANSLATE_URL'), ($this->setting)('ICU_I18N_LIBRETRANSLATE_KEY')), cache: $this->cache),
        };
    }

    /**
     * @throws ProviderSettingsException
     */
    private function required(string $setting): string
    {
        return ($this->setting)($setting) ?? throw new ProviderSettingsException("{$setting} is not set in wp-config.php.");
    }
}
