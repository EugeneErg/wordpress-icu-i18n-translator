<?php

declare(strict_types=1);

namespace EugeneErg\WordPressIcuI18nTranslator\Http;

use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;
use WpOrg\Requests\Utility\CaseInsensitiveDictionary;

use function array_filter;
use function array_values;
use function implode;
use function is_array;
use function is_string;
use function is_wp_error;
use function wp_remote_request;
use function wp_remote_retrieve_body;
use function wp_remote_retrieve_headers;
use function wp_remote_retrieve_response_code;
use function wp_remote_retrieve_response_message;

/**
 * A PSR-18 client over the HTTP API of WordPress, for the providers of the translator: requests go out as
 * the site's own do — its proxy, its certificates, the "pre_http_request" and "http_request_args" filters.
 *
 * Redirects are not followed: a 3xx comes back as it is, as an API client expects.
 */
final readonly class WordPressHttpClient implements ClientInterface
{
    /**
     * @param float $timeout seconds; a translation of a long batch takes longer than WordPress's 5
     */
    public function __construct(
        private float $timeout = 60.0,
        private ResponseFactoryInterface $responses = new Psr17Factory(),
        private StreamFactoryInterface $streams = new Psr17Factory(),
    ) {
    }

    /**
     * @throws NetworkException when no response came: WordPress answered with a WP_Error
     */
    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $headers = [];

        foreach ($request->getHeaders() as $name => $values) {
            $headers[(string) $name] = implode(', ', $values);
        }

        $args = [
            'method' => $request->getMethod(),
            'headers' => $headers,
            'timeout' => $this->timeout,
            'redirection' => 0,
            'httpversion' => $request->getProtocolVersion(),
        ];
        $body = (string) $request->getBody();

        if ($body !== '') {
            $args['body'] = $body;
        }

        $result = wp_remote_request((string) $request->getUri(), $args);

        if (is_wp_error($result)) {
            throw new NetworkException($request, $result->get_error_message());
        }

        $response = $this->responses
            ->createResponse((int) wp_remote_retrieve_response_code($result), wp_remote_retrieve_response_message($result))
            ->withBody($this->streams->createStream(wp_remote_retrieve_body($result)));
        $received = wp_remote_retrieve_headers($result);

        foreach ($received instanceof CaseInsensitiveDictionary ? $received->getAll() : $received as $name => $value) {
            $response = $response->withAddedHeader((string) $name, is_array($value) ? array_values(array_filter($value, is_string(...))) : (is_string($value) ? $value : ''));
        }

        return $response;
    }
}
