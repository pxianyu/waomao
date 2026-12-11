<?php

declare(strict_types=1);

use Tests\Support\TestEnvironment;

require dirname(__DIR__) . '/bootstrap.php';

if (getenv('TEST_REDIS_RESET_CONFIRM') !== '1') {
    throw new RuntimeException('Set TEST_REDIS_RESET_CONFIRM=1 before resetting test Redis.');
}

$database = filter_var(getenv('REDIS_DATABASE'), FILTER_VALIDATE_INT);
if ($database === false || $database < 10) {
    throw new RuntimeException('Test Redis database must be 10 or greater.');
}

if (!class_exists(Redis::class)) {
    throw new RuntimeException('The Redis PHP extension is required for test reset.');
}

$redis = new Redis();
$host = (string)(getenv('REDIS_HOST') ?: '127.0.0.1');
$port = (int)(getenv('REDIS_PORT') ?: 6379);
$password = (string)(getenv('REDIS_PASSWORD') ?: '');
TestEnvironment::assertResetHostAllowed($host, (string)getenv('TEST_REDIS_RESET_HOST_CONFIRM'));

if (!$redis->connect($host, $port, 2.0)) {
    throw new RuntimeException('Unable to connect to the test Redis server.');
}

if ($password !== '' && !$redis->auth($password)) {
    throw new RuntimeException('Unable to authenticate to the test Redis server.');
}

$redis->select($database);
$redis->flushDB();

fwrite(STDOUT, "Redis database {$database} cleared.\n");
