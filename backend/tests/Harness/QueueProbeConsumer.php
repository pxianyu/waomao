<?php

declare(strict_types=1);

namespace app\queue\redis;

use support\Redis;
use Webman\RedisQueue\Consumer;

/** Loaded only in the harness image so a real queue worker can prove retry and completion. */
final class QueueProbeConsumer implements Consumer
{
    public string $queue = 'harness-probe';

    public function consume($data): void
    {
        $redis = Redis::connection();
        $key = 'harness:queue:' . $data['id'];
        if ($redis->incr($key . ':attempts') === 1) {
            $redis->expire($key . ':attempts', 60);
            throw new \RuntimeException('Expected first attempt failure for the harness queue probe.');
        }
        $redis->setex($key . ':result', 60, $data['id']);
    }
}
