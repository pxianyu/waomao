<?php

declare(strict_types=1);

namespace Tests\Support;

use Tests\Harness\LocalHttpClient;

abstract class HttpTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('RUN_HTTP_TESTS') !== '1') {
            self::markTestSkipped('Set RUN_HTTP_TESTS=1 for local HTTP checks.');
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
        $headers += ['Accept' => 'application/json'];
        if ($json !== null) {
            $headers['Content-Type'] = 'application/json';
        }
        $baseUrl = rtrim((string)(getenv('TEST_BACKEND_URL') ?: 'http://127.0.0.1:18787'), '/');
        return LocalHttpClient::request($baseUrl . $path, $timeout, [
            'method' => strtoupper($method), 'headers' => $headers,
            'data' => $json === null ? '' : json_encode($json, JSON_THROW_ON_ERROR),
        ]);
    }

    protected function json(string $method, string $path, ?array $body = null, string $token = ''): array
    {
        $headers = $token === '' ? [] : ['Authorization' => 'Bearer ' . $token];
        [$status, $response] = $this->request($method, $path, $headers, $body);

        return [$status, json_decode($response, true, 512, JSON_THROW_ON_ERROR)];
    }
}
