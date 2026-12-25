<?php

declare(strict_types=1);

namespace Tests\Harness;

use Revolt\EventLoop;
use RuntimeException;
use Workerman\Events\Fiber;
use Workerman\Http\Client;
use Workerman\Timer;
use Workerman\Worker;

final class LocalHttpClient
{
    public static function request(string $url, int $timeout, array $options = []): array
    {
        if (PHP_SAPI !== 'cli' || !in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true)
            || !in_array(parse_url($url, PHP_URL_HOST), ['127.0.0.1', 'localhost', '[::1]'], true)) {
            throw new RuntimeException('HTTP tests require a local CLI endpoint.');
        }
        // CLI 没有 Webman 启动的事件循环，单次请求完成后只唤醒调用方。
        if (Worker::$globalEvent === null) {
            Worker::$globalEvent = new Fiber();
            Timer::init(Worker::$globalEvent);
        }
        if (!(Worker::$globalEvent instanceof Fiber)) {
            throw new RuntimeException('The test client requires the Revolt event loop.');
        }
        static $clients = [];
        $client = $clients[$timeout] ??= new Client([
            'connect_timeout' => $timeout, 'timeout' => $timeout,
            'context' => ['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]],
        ]);
        $pending = EventLoop::getSuspension();
        $client->request($url, [
            'allow_redirects' => ['max' => 0],
            'success' => $pending->resume(...),
            'error' => $pending->throw(...),
        ] + $options);
        $response = $pending->suspend();
        return [$response->getStatusCode(), (string)$response->getBody()];
    }
}
