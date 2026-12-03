<?php

declare(strict_types=1);

namespace EugeneErg\WordPressIcuI18nTranslator\Settings;

use InvalidArgumentException;

use function base64_decode;
use function base64_encode;
use function hash;
use function random_bytes;
use function sodium_crypto_secretbox;
use function sodium_crypto_secretbox_open;
use function str_starts_with;
use function strlen;
use function substr;
use function wp_salt;

use const SODIUM_CRYPTO_SECRETBOX_KEYBYTES;
use const SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;

/**
 * Keys of the providers kept encrypted in the database, with a key of the salts of wp-config.php: a dump of the
 * database without wp-config.php does not give them away. New salts make them unreadable: they are entered again.
 */
final readonly class SecretBox
{
    private const PREFIX = 'sodium:';

    /**
     * @param string|null $key SODIUM_CRYPTO_SECRETBOX_KEYBYTES bytes; of the salts of WordPress by default
     *
     * @throws InvalidArgumentException for a key of another length
     */
    public function __construct(private string|null $key = null)
    {
        if ($key !== null && strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new InvalidArgumentException('A key of a secret box has ' . SODIUM_CRYPTO_SECRETBOX_KEYBYTES . ' bytes.');
        }
    }

    public function seal(string $value): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return self::PREFIX . base64_encode($nonce . sodium_crypto_secretbox($value, $nonce, $this->key()));
    }

    /**
     * @return string|null null when it was sealed with another key, or is not sealed
     */
    public function open(string $sealed): string|null
    {
        $raw = str_starts_with($sealed, self::PREFIX) ? base64_decode(substr($sealed, strlen(self::PREFIX)), true) : false;

        if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return null;
        }

        $value = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $this->key());

        return $value === false ? null : $value;
    }

    private function key(): string
    {
        return $this->key ?? hash('sha256', 'icu-i18n-translator' . wp_salt('secure_auth'), true);
    }
}
