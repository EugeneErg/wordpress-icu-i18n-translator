<?php

declare(strict_types=1);

namespace EugeneErg\WordPressIcuI18nTranslator\Cache;

use DateInterval;
use DateTimeImmutable;
use Psr\SimpleCache\CacheInterface;

use function array_key_exists;
use function delete_transient;
use function get_debug_type;
use function get_option;
use function get_transient;
use function is_array;
use function is_int;
use function is_numeric;
use function is_string;
use function maybe_serialize;
use function md5;
use function preg_match;
use function set_transient;
use function update_option;

/**
 * A PSR-16 cache in WordPress transients, for the providers' language lists and the like: in the options
 * table, or in the object cache when the site has one.
 *
 * Transients cannot be listed in an object cache, so clear() does not delete them: it moves the cache to a
 * new generation, and the old entries are no longer found and expire. So every entry expires — after
 * $defaultTtl when no TTL is given.
 */
final readonly class TransientCache implements CacheInterface
{
    /**
     * @param string $prefix of the transients and of the option that keeps the generation
     * @param int $defaultTtl seconds, for set() without a TTL
     */
    public function __construct(private string $prefix = 'icu_i18n_', private int $defaultTtl = DAY_IN_SECONDS)
    {
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $stored = get_transient($this->name($key));

        // stored wrapped, so that a cached false is told from a missing entry
        return is_array($stored) && array_key_exists('value', $stored) ? $stored['value'] : $default;
    }

    public function set(string $key, mixed $value, DateInterval|int|null $ttl = null): bool
    {
        $seconds = $this->seconds($ttl);

        if ($seconds <= 0) {
            return $this->delete($key);
        }

        $name = $this->name($key);
        $stored = ['value' => $value];

        // WordPress answers false when the value was there already: the entry is set all the same
        return set_transient($name, $stored, $seconds) || maybe_serialize(get_transient($name)) === maybe_serialize($stored);
    }

    public function delete(string $key): bool
    {
        delete_transient($this->name($key));

        return true;
    }

    public function clear(): bool
    {
        update_option($this->prefix . 'cache_generation', $this->generation() + 1, false);

        return true;
    }

    /**
     * @param iterable<string> $keys
     *
     * @return array<string, mixed>
     */
    public function getMultiple(iterable $keys, mixed $default = null): iterable
    {
        $values = [];

        foreach ($keys as $key) {
            $values[$key] = $this->get($key, $default);
        }

        return $values;
    }

    /**
     * @param iterable<mixed, mixed> $values
     *
     * @throws InvalidKeyException
     */
    public function setMultiple(iterable $values, DateInterval|int|null $ttl = null): bool
    {
        $done = true;

        foreach ($values as $key => $value) {
            $done = $this->set(is_string($key) || is_int($key) ? (string) $key : throw new InvalidKeyException('A cache key is a text, ' . get_debug_type($key) . ' given.'), $value, $ttl) && $done;
        }

        return $done;
    }

    /**
     * @param iterable<string> $keys
     */
    public function deleteMultiple(iterable $keys): bool
    {
        foreach ($keys as $key) {
            $this->delete($key);
        }

        return true;
    }

    public function has(string $key): bool
    {
        return is_array(get_transient($this->name($key)));
    }

    /**
     * The transient of a key: hashed, as a key may be longer than a transient name takes, and of the
     * current generation.
     *
     * @throws InvalidKeyException
     */
    private function name(string $key): string
    {
        if ($key === '' || preg_match('#[{}()/\\\\@:]#', $key) === 1) {
            throw new InvalidKeyException("\"{$key}\" is not a cache key: it is empty or has one of {}()/\\@:.");
        }

        return $this->prefix . $this->generation() . '_' . md5($key);
    }

    private function generation(): int
    {
        $generation = get_option($this->prefix . 'cache_generation', 0);

        return is_int($generation) || (is_string($generation) && is_numeric($generation)) ? (int) $generation : 0;
    }

    private function seconds(DateInterval|int|null $ttl): int
    {
        if ($ttl instanceof DateInterval) {
            $now = new DateTimeImmutable();

            return $now->add($ttl)->getTimestamp() - $now->getTimestamp();
        }

        return $ttl ?? $this->defaultTtl;
    }
}
