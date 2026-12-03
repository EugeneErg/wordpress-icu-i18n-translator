<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\AmazonIcuI18nTranslator\AmazonTranslator;
use EugeneErg\AzureIcuI18nTranslator\AzureTranslator;
use EugeneErg\DeepLIcuI18nTranslator\DeepLTranslator;
use EugeneErg\GoogleCloudIcuI18nTranslator\GoogleCloudTranslator;
use EugeneErg\LibreTranslateIcuI18nTranslator\LibreTranslateTranslator;
use EugeneErg\LlmIcuI18nTranslator\LlmTranslator;
use EugeneErg\WordPressIcuI18nTranslator\Cache\TransientCache;
use EugeneErg\WordPressIcuI18nTranslator\Cli\Command;
use EugeneErg\WordPressIcuI18nTranslator\Http\WordPressHttpClient;
use EugeneErg\WordPressIcuI18nTranslator\Providers\ConfiguredProviders;
use EugeneErg\WordPressIcuI18nTranslator\Providers\ProviderSettingsException;
use EugeneErg\WordPressIcuI18nTranslator\Services;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\Test;

/**
 * The providers of wp-config.php.
 *
 * @internal
 */
final class ConfiguredProvidersTest extends TestCase
{
    private const ALL = [
        'ICU_I18N_DEEPL_KEY' => 'deepl-key:fx',
        'ICU_I18N_GOOGLE_KEY' => 'google-key',
        'ICU_I18N_AZURE_KEY' => 'azure-key',
        'ICU_I18N_AZURE_REGION' => 'westeurope',
        'ICU_I18N_AMAZON_ACCESS_KEY' => 'AKIA',
        'ICU_I18N_AMAZON_SECRET_KEY' => 'secret',
        'ICU_I18N_AMAZON_REGION' => 'eu-central-1',
        'ICU_I18N_LIBRETRANSLATE_URL' => 'https://libretranslate.example.org',
        'ICU_I18N_CLAUDE_KEY' => 'sk-ant',
        'ICU_I18N_LLM_URL' => 'http://localhost:11434/v1',
        'ICU_I18N_LLM_MODEL' => 'qwen2.5:7b',
    ];

    #[Test]
    public function nothingSetUpIsNoProvider(): void
    {
        $this->assertSame([], $this->services([])->providers());
    }

    #[Test]
    public function everyProviderSetUpIsMadeInTheirOrder(): void
    {
        $this->assertSame(
            [LlmTranslator::class, LlmTranslator::class, DeepLTranslator::class, GoogleCloudTranslator::class, AzureTranslator::class, AmazonTranslator::class, LibreTranslateTranslator::class],
            array_map(get_class(...), $this->services(self::ALL)->providers()),
            'Claude and an OpenAI-compatible model first: they translate whole messages',
        );
        $this->assertSame([], $this->services(['ICU_I18N_PROVIDERS' => ''] + self::ALL)->providers(), 'none chosen on the settings page');
        $this->assertSame(
            [LibreTranslateTranslator::class, DeepLTranslator::class],
            array_map(get_class(...), $this->services(['ICU_I18N_PROVIDERS' => 'libretranslate, deepl'] + self::ALL)->providers()),
            'ICU_I18N_PROVIDERS chooses and orders',
        );
    }

    #[Test]
    public function aFilterGetsThemAndCanAddMore(): void
    {
        add_filter(Services::PROVIDERS, static fn (array $providers): array => array_reverse($providers));

        $this->assertSame([GoogleCloudTranslator::class, DeepLTranslator::class], array_map(get_class(...), $this->services(['ICU_I18N_DEEPL_KEY' => 'a', 'ICU_I18N_GOOGLE_KEY' => 'b'])->providers()));
    }

    #[Test]
    public function whatIsMissingIsSaid(): void
    {
        $this->assertSame(
            'ICU_I18N_PROVIDERS names "bing": the providers are claude, llm, deepl, google, azure, amazon, libretranslate.',
            self::thrown(fn () => $this->services(['ICU_I18N_PROVIDERS' => 'deepl,bing'])->providers(), ProviderSettingsException::class)->getMessage(),
        );
        $this->assertSame(
            'ICU_I18N_AMAZON_SECRET_KEY is not set: in wp-config.php or on the settings page.',
            self::thrown(fn () => $this->services(['ICU_I18N_AMAZON_ACCESS_KEY' => 'AKIA', 'ICU_I18N_AMAZON_REGION' => 'eu-central-1'])->providers(), ProviderSettingsException::class)->getMessage(),
        );
        $this->assertSame(
            'ICU_I18N_DEEPL_KEY is not set: in wp-config.php or on the settings page.',
            self::thrown(fn () => $this->services(['ICU_I18N_PROVIDERS' => 'deepl'])->providers(), ProviderSettingsException::class)->getMessage(),
        );
    }

    #[Test]
    public function aProviderWithoutItsPackageIsSaid(): void
    {
        $providers = new ConfiguredProviders(new WordPressHttpClient(), new Psr17Factory(), new TransientCache(), static fn (string $name): string|null => $name === 'ICU_I18N_AZURE_KEY' ? 'key' : null, static fn (): bool => false);

        $this->assertSame(
            'ICU_I18N_AZURE_KEY sets up a provider whose package is not installed: composer require eugene-erg/azure-icu-i18n-translator.',
            self::thrown($providers->providers(...), ProviderSettingsException::class)->getMessage(),
        );
    }

    #[Test]
    public function deepLTranslatesThroughTheHttpApiOfWordPress(): void
    {
        $plugin = sys_get_temp_dir() . '/icu-i18n-' . uniqid();
        mkdir($plugin . '/languages', 0o777, true);
        file_put_contents($plugin . '/languages/shop.pot', "msgid \"\"\nmsgstr \"\"\n\"Content-Type: text/plain; charset=UTF-8\\n\"\n\nmsgid \"Hello\"\nmsgstr \"\"\n");
        $sent = [];
        add_filter('pre_http_request', static function (mixed $preempt, array $args, string $url) use (&$sent): array {
            $sent[] = $url;
            $headers = $args['headers'] ?? [];
            self::assertIsArray($headers);
            self::assertSame('DeepL-Auth-Key deepl-key:fx', $headers['Authorization'] ?? null);
            $body = match (true) {
                str_ends_with($url, 'type=source') => [['language' => 'EN']],
                str_ends_with($url, 'type=target') => [['language' => 'DE']],
                default => ['translations' => [['text' => 'Hallo']]],
            };

            return ['headers' => ['content-type' => 'application/json'], 'body' => (string) json_encode($body), 'response' => ['code' => 200, 'message' => 'OK'], 'cookies' => [], 'filename' => null];
        }, 10, 3);
        $output = new RecordingOutput();

        try {
            (new Command($this->services(['ICU_I18N_DEEPL_KEY' => 'deepl-key:fx']), $this->installer, $output))->sync([$plugin], ['locale' => 'de_DE']);
            $po = (string) file_get_contents($plugin . '/languages/shop-de_DE.po');
        } finally {
            foreach (['shop.pot', 'shop-de_DE.po', 'shop-de_DE.mo', 'shop-de_DE.l10n.php'] as $file) {
                @unlink("{$plugin}/languages/{$file}");
            }

            rmdir($plugin . '/languages');
            rmdir($plugin);
        }

        $this->assertStringContainsString("msgid \"Hello\"\nmsgstr \"Hallo\"", $po);
        $this->assertContains('https://api-free.deepl.com/v2/translate', $sent);
        $this->assertSame(['3 file(s) written; 1 text(s) translated by a provider: review them (--show-machine).'], $output->successes);
    }

    /**
     * @param array<string, string> $settings
     */
    private function services(array $settings): Services
    {
        return new Services($this->wpdb, static fn (string $name): string|null => $settings[$name] ?? null);
    }
}
