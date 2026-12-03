<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\WordPressIcuI18nTranslator\Http\NetworkException;
use EugeneErg\WordPressIcuI18nTranslator\Http\WordPressHttpClient;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\Test;
use WP_Error;
use WpOrg\Requests\Utility\CaseInsensitiveDictionary;

/**
 * Requests through the HTTP API of WordPress, answered by its "pre_http_request" filter.
 *
 * @internal
 */
final class WordPressHttpClientTest extends TestCase
{
    #[Test]
    public function aRequestGoesOutAsWordPressSendsItsOwn(): void
    {
        $sent = [];
        add_filter('pre_http_request', static function (mixed $preempt, array $args, string $url) use (&$sent): array {
            $sent = ['url' => $url, 'args' => $args];

            return [
                'headers' => ['content-type' => 'application/json', 'x-multi' => ['a', 'b']],
                'body' => '{"ok":true}',
                'response' => ['code' => 201, 'message' => 'Created'],
                'cookies' => [],
                'filename' => null,
            ];
        }, 10, 3);
        $factory = new Psr17Factory();
        $request = $factory->createRequest('POST', 'https://api.example.org/v2/translate')
            ->withHeader('Authorization', 'Key secret')
            ->withHeader('Accept', ['application/json', 'text/plain'])
            ->withBody($factory->createStream('{"text":["Hello"]}'));

        $response = (new WordPressHttpClient(timeout: 30.0))->sendRequest($request);

        $this->assertSame('https://api.example.org/v2/translate', $sent['url'] ?? null);
        $args = $sent['args'] ?? [];
        $this->assertIsArray($args);
        $this->assertSame('POST', $args['method'] ?? null);
        $this->assertSame('{"text":["Hello"]}', $args['body'] ?? null);
        $this->assertSame(30.0, $args['timeout'] ?? null);
        $this->assertSame(0, $args['redirection'] ?? null);
        $this->assertSame(['Host' => 'api.example.org', 'Authorization' => 'Key secret', 'Accept' => 'application/json, text/plain'], $args['headers'] ?? null);

        $this->assertSame(201, $response->getStatusCode());
        $this->assertSame('Created', $response->getReasonPhrase());
        $this->assertSame('{"ok":true}', (string) $response->getBody());
        $this->assertSame(['application/json'], $response->getHeader('Content-Type'));
        $this->assertSame(['a', 'b'], $response->getHeader('X-Multi'));
    }

    #[Test]
    public function aRealResponseOfTheHttpApiIsRead(): void
    {
        add_filter('pre_http_request', static function (mixed $preempt, array $args): array {
            return [
                'headers' => new CaseInsensitiveDictionary(['Retry-After' => '3']),
                'body' => '',
                'response' => ['code' => 429, 'message' => 'Too Many Requests'],
                'cookies' => [],
                'filename' => null,
                'sent-body' => $args['body'],
            ];
        }, 10, 2);

        $response = (new WordPressHttpClient())->sendRequest((new Psr17Factory())->createRequest('GET', 'https://api.example.org/languages'));

        $this->assertSame(429, $response->getStatusCode());
        $this->assertSame(['3'], $response->getHeader('retry-after'));
    }

    #[Test]
    public function noResponseIsANetworkError(): void
    {
        add_filter('pre_http_request', static fn (): WP_Error => new WP_Error('http_request_failed', 'cURL error 28: Operation timed out'));
        $request = (new Psr17Factory())->createRequest('GET', 'https://api.example.org/languages');

        $exception = self::thrown(static fn () => (new WordPressHttpClient())->sendRequest($request), NetworkException::class);

        $this->assertSame('cURL error 28: Operation timed out', $exception->getMessage());
        $this->assertSame($request, $exception->getRequest());
    }
}
