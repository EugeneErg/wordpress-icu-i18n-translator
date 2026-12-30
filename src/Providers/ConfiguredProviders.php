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
use EugeneErg\ClaudeIcuI18nTranslator\AnthropicApi;
use EugeneErg\DeepLIcuI18nTranslator\Client\DeepLClient;
use EugeneErg\DeepLIcuI18nTranslator\DeepLTranslator;
use EugeneErg\GoogleCloudIcuI18nTranslator\Api\BasicApi;
use EugeneErg\GoogleCloudIcuI18nTranslator\GoogleCloudTranslator;
use EugeneErg\HttpProviderIcuI18nTranslator\Http\HttpJsonClient;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;
use EugeneErg\LibreTranslateIcuI18nTranslator\Client\LibreTranslateClient;
use EugeneErg\LibreTranslateIcuI18nTranslator\LibreTranslateTranslator;
use EugeneErg\LlmIcuI18nTranslator\Http\HttpJsonClient as LlmHttpJsonClient;
use EugeneErg\LlmIcuI18nTranslator\LlmTranslator;
use EugeneErg\LlmIcuI18nTranslator\Transport\OpenAiCompatible;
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
use function is_string;
use function trim;

/**
 * The providers the settings set up — constants of wp-config.php, or the settings page — without code:
 *
 *     define('ICU_I18N_DEEPL_KEY', '…');                   // DeepL; a key ending in ":fx" is the free API
 *     define('ICU_I18N_LLM_URL', 'https://api.openai.com/v1');  // any OpenAI-compatible model,
 *     define('ICU_I18N_LLM_MODEL', 'gpt-4.1-mini');        // with ICU_I18N_LLM_KEY
 *     define('ICU_I18N_PROVIDERS', 'llm,deepl');           // which ones, in this order: all set up by default
 *
 * ProviderCatalog has them all. Installed with Composer, a provider works once its package is installed too.
 */
final readonly class ConfiguredProviders
{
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
        return array_map($this->provider(...), $this->names());
    }

    /**
     * One provider, whether it is listed or not: to try its settings.
     *
     * @throws ProviderSettingsException
     */
    public function provider(string $id): TranslatorInterface
    {
        $definition = ProviderCatalog::get($id);

        if (!($this->installed)($definition->class)) {
            throw new ProviderSettingsException($definition->primary()->setting . " sets up a provider whose package is not installed: composer require {$definition->package}.");
        }

        return $this->make($id);
    }

    /**
     * @return list<string> ICU_I18N_PROVIDERS, or the providers set up, in the order of the catalog
     *
     * @throws ProviderSettingsException
     */
    private function names(): array
    {
        $listed = ($this->setting)(ProviderCatalog::PROVIDERS);

        if ($listed === null) {
            $setUp = array_filter(ProviderCatalog::all(), fn (ProviderDefinition $definition): bool => ($this->setting)($definition->primary()->setting) !== null);

            return array_values(array_map(static fn (ProviderDefinition $definition): string => $definition->id, $setUp));
        }

        $names = array_values(array_filter(array_map(trim(...), explode(',', $listed)), static fn (string $name): bool => $name !== ''));

        foreach ($names as $name) {
            ProviderCatalog::get($name);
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
            'claude' => new LlmTranslator(new AnthropicApi(
                new LlmHttpJsonClient($this->http, $this->factory, $this->factory),
                $this->required('ICU_I18N_CLAUDE_KEY'),
                ($this->setting)('ICU_I18N_CLAUDE_MODEL') ?? AnthropicApi::DEFAULT_MODEL,
            )),
            'llm' => new LlmTranslator(new OpenAiCompatible(
                new LlmHttpJsonClient($this->http, $this->factory, $this->factory),
                $this->required('ICU_I18N_LLM_URL'),
                $this->required('ICU_I18N_LLM_MODEL'),
                ($this->setting)('ICU_I18N_LLM_KEY'),
            )),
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
        return ($this->setting)($setting) ?? throw new ProviderSettingsException("{$setting} is not set: in wp-config.php or on the settings page.");
    }
}
