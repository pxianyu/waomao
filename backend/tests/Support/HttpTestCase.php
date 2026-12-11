<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

abstract class HttpTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('RUN_HTTP_TESTS') !== '1') {
            self::markTestSkipped('Set RUN_HTTP_TESTS=1 for local HTTP checks.');
        }

        $host = parse_url($this->baseUrl(), PHP_URL_HOST);
        if (!in_array($host, ['127.0.0.1', 'localhost', '::1'], true)) {
            throw new RuntimeException('HTTP tests only accept a local backend URL.');
        }
    }

    protected function get(string $path): array
    {
        return $this->request('GET', $path);
    }

    protected function request(
        string $method,
        string $path,
        array $headers = [],
        ?array $json = null,
        int $timeout = 10
    ): array
    {
        $headerLines = ['Accept: application/json'];
        foreach ($headers as $name => $value) {
            $headerLines[] = $name . ': ' . $value;
        }

        $body = '';
        if ($json !== null) {
            $body = json_encode($json, JSON_THROW_ON_ERROR);
            $headerLines[] = 'Content-Type: application/json';
            $headerLines[] = 'Content-Length: ' . strlen($body);
        }

        $context = stream_context_create([
            'http' => [
                'method' => strtoupper($method),
                'header' => implode("\r\n", $headerLines),
                'content' => $body,
                'ignore_errors' => true,
                'timeout' => $timeout,
            ],
        ]);
        $body = file_get_contents($this->baseUrl() . $path, false, $context);
        $headers = $http_response_header ?? [];
        preg_match('/\s(\d{3})\s/', (string)($headers[0] ?? ''), $match);

        return [(int)($match[1] ?? 0), $body === false ? '' : $body];
    }

    protected function json(string $method, string $path, ?array $body = null, string $token = ''): array
    {
        $headers = $token === '' ? [] : ['Authorization' => 'Bearer ' . $token];
        [$status, $response] = $this->request($method, $path, $headers, $body);

        return [$status, json_decode($response, true, 512, JSON_THROW_ON_ERROR)];
    }

    private function baseUrl(): string
    {
        return rtrim((string)(getenv('TEST_BACKEND_URL') ?: 'http://127.0.0.1:18787'), '/');
    }
}
