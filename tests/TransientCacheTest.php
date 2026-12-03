<?php

declare(strict_types=1);

namespace Tests;

use DateInterval;
use EugeneErg\WordPressIcuI18nTranslator\Cache\InvalidKeyException;
use EugeneErg\WordPressIcuI18nTranslator\Cache\TransientCache;
use PHPUnit\Framework\Attributes\Test;

/**
 * PSR-16 in the transients of the site.
 *
 * @internal
 */
final class TransientCacheTest extends TestCase
{
    private TransientCache $cache;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cache = new TransientCache('icu_test_');
        $this->cache->clear();
    }

    protected function tearDown(): void
    {
        $this->cache->clear();
        parent::tearDown();
    }

    #[Test]
    public function valuesAreKeptAndFalseIsAValue(): void
    {
        $this->assertSame('none', $this->cache->get('languages', 'none'));
        $this->assertFalse($this->cache->has('languages'));

        $expirations = [];
        add_action('set_transient', static function (string $transient, mixed $value, int $expiration) use (&$expirations): void {
            $expirations[] = $expiration;
        }, 10, 3);

        $this->assertTrue($this->cache->set('languages', ['de', 'fr']));
        $this->assertTrue($this->cache->set('off', false, new DateInterval('PT1H')));
        remove_all_actions('set_transient');
        $this->assertSame([DAY_IN_SECONDS, HOUR_IN_SECONDS], $expirations, 'the default TTL, then the one given');
        $this->assertTrue($this->cache->set('long ' . str_repeat('x', 300), 1));

        $this->assertSame(['de', 'fr'], $this->cache->get('languages'));
        $this->assertFalse($this->cache->get('off', 'none'));
        $this->assertTrue($this->cache->has('off'));
        $this->assertSame(1, $this->cache->get('long ' . str_repeat('x', 300)));

        $this->assertTrue($this->cache->delete('languages'));
        $this->assertNull($this->cache->get('languages'));
    }

    #[Test]
    public function theSameValueAgainIsSet(): void
    {
        $this->assertTrue($this->cache->set('a', ['x' => 1]));
        $this->assertTrue($this->cache->set('a', ['x' => 1]), 'WordPress says false: nothing changed');
    }

    #[Test]
    public function aTtlOfNothingDeletes(): void
    {
        $this->cache->set('a', 1);

        $this->assertTrue($this->cache->set('a', 2, 0));
        $this->assertFalse($this->cache->has('a'));
    }

    #[Test]
    public function clearForgetsEverything(): void
    {
        $this->cache->set('a', 1);
        $this->cache->set('b', 2);

        $this->assertTrue($this->cache->clear());

        $this->assertFalse($this->cache->has('a'));
        $this->assertNull($this->cache->get('b'));
        $this->cache->set('a', 3);
        $this->assertSame(3, $this->cache->get('a'));
    }

    #[Test]
    public function manyAtOnce(): void
    {
        $this->assertTrue($this->cache->setMultiple(['a' => 1, 'b' => 2], 60));
        $this->assertSame(['a' => 1, 'b' => 2, 'c' => 'none'], $this->cache->getMultiple(['a', 'b', 'c'], 'none'));
        $this->assertTrue($this->cache->deleteMultiple(['a', 'b']));
        $this->assertSame(['a' => null], $this->cache->getMultiple(['a']));
    }

    #[Test]
    public function aKeyPsr16DoesNotAllowIsRefused(): void
    {
        foreach (['', 'a:b', 'a/b', '{a}', 'a@b'] as $key) {
            $this->assertStringStartsWith("\"{$key}\" is not a cache key", self::thrown(fn () => $this->cache->get($key), InvalidKeyException::class)->getMessage());
        }

        $this->assertSame('A cache key is a text, float given.', self::thrown(fn () => $this->cache->setMultiple((static function (): iterable {
            yield 1.5 => 'x';
        })()), InvalidKeyException::class)->getMessage());
    }
}
