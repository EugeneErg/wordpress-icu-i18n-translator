<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\WordPressIcuI18nTranslator\Settings\SecretBox;
use EugeneErg\WordPressIcuI18nTranslator\Settings\Settings;
use EugeneErg\WordPressIcuI18nTranslator\Settings\SettingsStore;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;

/**
 * The settings of the providers: wp-config.php first, then the page; keys encrypted.
 *
 * @internal
 */
final class SettingsTest extends TestCase
{
    #[Test]
    public function aConstantWinsAndTheRestComesFromThePage(): void
    {
        $settings = new Settings(new SettingsStore(), constant: static fn (string $name): string|null => $name === 'ICU_I18N_DEEPL_KEY' ? 'from-config' : null);
        $settings->save(['ICU_I18N_DEEPL_KEY' => 'from-page', 'ICU_I18N_AZURE_REGION' => 'westeurope', 'ICU_I18N_PROVIDERS' => '']);

        $this->assertSame('from-config', $settings->value('ICU_I18N_DEEPL_KEY'));
        $this->assertTrue($settings->inConfig('ICU_I18N_DEEPL_KEY'));
        $this->assertSame('from-page', $settings->stored('ICU_I18N_DEEPL_KEY'));
        $this->assertSame('westeurope', $settings->value('ICU_I18N_AZURE_REGION'));
        $this->assertFalse($settings->inConfig('ICU_I18N_AZURE_REGION'));
        $this->assertSame('', $settings->value('ICU_I18N_PROVIDERS'), 'none chosen is a choice');
        $this->assertNull($settings->value('ICU_I18N_GOOGLE_KEY'));

        $settings->save(['ICU_I18N_AZURE_REGION' => null]);
        $this->assertNull($settings->value('ICU_I18N_AZURE_REGION'));
        $this->assertSame('from-page', $settings->stored('ICU_I18N_DEEPL_KEY'), 'what is not saved again stays');
    }

    #[Test]
    public function keysAreKeptEncryptedWithTheSaltsOfWordPress(): void
    {
        $settings = new Settings(new SettingsStore());
        $settings->save(['ICU_I18N_DEEPL_KEY' => 'secret-key:fx', 'ICU_I18N_AZURE_REGION' => 'westeurope']);

        $raw = get_option(SettingsStore::OPTION);
        $this->assertIsArray($raw);
        $this->assertSame('westeurope', $raw['ICU_I18N_AZURE_REGION'] ?? null, 'a setting is plain');
        $this->assertIsString($raw['ICU_I18N_DEEPL_KEY'] ?? null);
        $this->assertStringNotContainsString('secret-key', $raw['ICU_I18N_DEEPL_KEY'], 'a key is not');
        $this->assertSame('secret-key:fx', $settings->value('ICU_I18N_DEEPL_KEY'));
        $this->assertFalse($settings->unreadable('ICU_I18N_DEEPL_KEY'));

        $otherSalts = new Settings(new SettingsStore(), new SecretBox(str_repeat('x', 32)));
        $this->assertNull($otherSalts->value('ICU_I18N_DEEPL_KEY'), 'new salts: the key is entered again');
        $this->assertTrue($otherSalts->unreadable('ICU_I18N_DEEPL_KEY'));
    }

    #[Test]
    public function onlyWhatTheBoxSealedOpens(): void
    {
        $box = new SecretBox(str_repeat('k', 32));

        $this->assertSame('value', $box->open($box->seal('value')));
        $this->assertNotSame($box->seal('value'), $box->seal('value'), 'a new nonce each time');
        $this->assertNull($box->open('value'));
        $this->assertNull($box->open('sodium:not base64!'));
        $this->assertNull($box->open('sodium:' . base64_encode('short')));
        $this->assertNull($box->open('sodium:' . base64_encode(str_repeat('n', 24) . 'not a box of this key')));
        $this->assertSame('A key of a secret box has 32 bytes.', self::thrown(static fn () => new SecretBox('short'), InvalidArgumentException::class)->getMessage());
    }

    #[Test]
    public function aNetworkKeepsOneSetForEverySite(): void
    {
        if (!is_multisite()) {
            self::markTestSkipped('A network: WP_MULTISITE=1.');
        }

        $settings = new Settings(new SettingsStore(network: true));
        $settings->save(['ICU_I18N_AZURE_REGION' => 'westeurope']);

        try {
            $this->assertSame(['ICU_I18N_AZURE_REGION' => 'westeurope'], get_site_option(SettingsStore::OPTION));
            $this->assertFalse(get_option(SettingsStore::OPTION));

            $this->installer->uninstallEverywhere();
            $this->assertFalse(get_site_option(SettingsStore::OPTION), 'deleting the plugin deletes them');
        } finally {
            $this->installer->install();
        }
    }
}
