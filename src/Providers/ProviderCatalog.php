<?php

declare(strict_types=1);

namespace EugeneErg\WordPressIcuI18nTranslator\Providers;

use EugeneErg\AmazonIcuI18nTranslator\AmazonTranslator;
use EugeneErg\AzureIcuI18nTranslator\AzureTranslator;
use EugeneErg\ClaudeIcuI18nTranslator\AnthropicApi;
use EugeneErg\DeepLIcuI18nTranslator\DeepLTranslator;
use EugeneErg\GoogleCloudIcuI18nTranslator\GoogleCloudTranslator;
use EugeneErg\LibreTranslateIcuI18nTranslator\LibreTranslateTranslator;
use EugeneErg\LlmIcuI18nTranslator\Transport\OpenAiCompatible;

use function array_map;
use function implode;

/**
 * The providers the plugin sets up from its settings, in their default order: the language models first, as they
 * translate whole messages, then the machine translation services.
 */
final class ProviderCatalog
{
    public const PROVIDERS = 'ICU_I18N_PROVIDERS';

    /**
     * @return list<ProviderDefinition>
     */
    public static function all(): array
    {
        return [
            new ProviderDefinition('claude', 'Claude', AnthropicApi::class, 'eugene-erg/claude-icu-i18n-translator', [
                new ProviderField('ICU_I18N_CLAUDE_KEY', 'API key', secret: true),
                new ProviderField('ICU_I18N_CLAUDE_MODEL', 'Model', required: false, hint: 'claude-sonnet-5-5 by default'),
            ]),
            new ProviderDefinition('llm', 'OpenAI-compatible model', OpenAiCompatible::class, 'eugene-erg/llm-icu-i18n-translator', [
                new ProviderField('ICU_I18N_LLM_URL', 'Server URL', hint: 'https://api.openai.com/v1, https://openrouter.ai/api/v1, http://localhost:11434/v1 (Ollama)…'),
                new ProviderField('ICU_I18N_LLM_MODEL', 'Model', hint: 'gpt-4.1-mini, qwen2.5:7b…'),
                new ProviderField('ICU_I18N_LLM_KEY', 'API key', secret: true, required: false, hint: 'not needed by a local server'),
            ]),
            new ProviderDefinition('deepl', 'DeepL', DeepLTranslator::class, 'eugene-erg/deepl-icu-i18n-translator', [
                new ProviderField('ICU_I18N_DEEPL_KEY', 'Authentication key', secret: true, hint: 'a key ending in ":fx" goes to the free API'),
            ]),
            new ProviderDefinition('google', 'Google Cloud Translation', GoogleCloudTranslator::class, 'eugene-erg/google-cloud-icu-i18n-translator', [
                new ProviderField('ICU_I18N_GOOGLE_KEY', 'API key', secret: true),
            ]),
            new ProviderDefinition('azure', 'Azure Translator', AzureTranslator::class, 'eugene-erg/azure-icu-i18n-translator', [
                new ProviderField('ICU_I18N_AZURE_KEY', 'Key', secret: true),
                new ProviderField('ICU_I18N_AZURE_REGION', 'Region', required: false, hint: 'of a regional resource: westeurope…'),
            ]),
            new ProviderDefinition('amazon', 'Amazon Translate', AmazonTranslator::class, 'eugene-erg/amazon-icu-i18n-translator', [
                new ProviderField('ICU_I18N_AMAZON_ACCESS_KEY', 'Access key ID', secret: true),
                new ProviderField('ICU_I18N_AMAZON_SECRET_KEY', 'Secret access key', secret: true),
                new ProviderField('ICU_I18N_AMAZON_REGION', 'Region', hint: 'eu-central-1…'),
            ]),
            new ProviderDefinition('libretranslate', 'LibreTranslate', LibreTranslateTranslator::class, 'eugene-erg/libretranslate-icu-i18n-translator', [
                new ProviderField('ICU_I18N_LIBRETRANSLATE_URL', 'Server URL'),
                new ProviderField('ICU_I18N_LIBRETRANSLATE_KEY', 'API key', secret: true, required: false, hint: 'if the server asks for one'),
            ]),
        ];
    }

    /**
     * @throws ProviderSettingsException
     */
    public static function get(string $id): ProviderDefinition
    {
        foreach (self::all() as $definition) {
            if ($definition->id === $id) {
                return $definition;
            }
        }

        throw new ProviderSettingsException(self::PROVIDERS . " names \"{$id}\": the providers are " . implode(', ', self::ids()) . '.');
    }

    /**
     * @return list<string>
     */
    public static function ids(): array
    {
        return array_map(static fn (ProviderDefinition $definition): string => $definition->id, self::all());
    }
}
