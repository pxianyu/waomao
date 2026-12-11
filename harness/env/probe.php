<?php

declare(strict_types=1);

$runId = getenv('HARNESS_RUN_ID');
if (getenv('APP_ENV') !== 'testing' || getenv('DB_HOST') !== 'mysql'
    || getenv('DB_DATABASE') !== 'waimao_harness_testing' || is_file('/app/backend/.env')
    || $runId === false || !preg_match('/^[a-z0-9][a-z0-9-]{5,31}$/D', $runId)
    || (isset($argv[2]) && $argv[2] !== $runId)) {
    throw new RuntimeException('Unexpected verification environment.');
}
require '/app/backend/vendor/autoload.php';
require '/app/backend/support/bootstrap.php';

// Validate effective endpoints before opening connections or invoking the migration.
$database = config('database.connections.mysql');
$redis = config('redis.default');
$session = config('session.config.redis');
$queue = config('redis_queue', config('plugin.webman.redis-queue.redis'))['default'];
if (config('database.default') !== 'mysql' || $database['host'] !== 'mysql'
    || (int)$database['port'] !== 3306 || $database['database'] !== 'waimao_harness_testing'
    || $database['username'] !== 'harness' || $database['prefix'] !== ''
    || !empty($database['url']) || !empty($database['unix_socket']) || isset($database['read']) || isset($database['write'])) {
    throw new RuntimeException('Unexpected effective MySQL configuration.');
}
if ($redis['host'] !== '127.0.0.1' || $redis['port'] !== 6379 || $redis['database'] !== 0
    || config('session.type') !== 'redis' || $session['host'] !== '127.0.0.1' || $session['port'] !== 6379
    || $session['database'] !== 15 || $session['auth'] !== ''
    || $queue['host'] !== 'redis://127.0.0.1:6379' || $queue['options']['db'] !== 0) {
    throw new RuntimeException('Unexpected effective Redis configuration.');
}

$connection = support\Db::connection();
$db = $connection->selectOne('SELECT DATABASE() AS name, VERSION() AS version, CURRENT_USER() AS account,
    @@server_uuid AS server_id, @@collation_database AS collation');
if ($db->name !== 'waimao_harness_testing' || $db->version !== '5.7.44'
    || !str_starts_with($db->account, 'harness@') || $db->collation !== 'utf8mb4_general_ci') {
    throw new RuntimeException('Unexpected MySQL identity.');
}

$businessInfo = support\Redis::connection()->client()->info('server');
$queueInfo = Webman\RedisQueue\Redis::connection()->info('server');
$sessionConnection = new Redis();
if (!$sessionConnection->connect($session['host'], $session['port'], $session['timeout'])
    || !$sessionConnection->select($session['database'])) {
    throw new RuntimeException('Session Redis is not ready.');
}
$sessionInfo = $sessionConnection->info('server');
$serverId = $businessInfo['run_id'] ?? null;
if ($serverId === null || ($queueInfo['run_id'] ?? null) !== $serverId
    || ($sessionInfo['run_id'] ?? null) !== $serverId || $businessInfo['redis_version'] !== '7.2.16') {
    throw new RuntimeException('Unexpected Redis identity.');
}

if (($argv[1] ?? null) === 'http') {
    if (!$connection->table(app\database\tables\VueMenusDataBase::TABLE)->exists()) {
        throw new RuntimeException('Migrated Vue menu is missing.');
    }
    $response = file_get_contents('http://127.0.0.1:18787/health', context: stream_context_create([
        'http' => ['timeout' => 2, 'follow_location' => 0],
    ]));
    $health = json_decode($response, true, flags: JSON_THROW_ON_ERROR);
    if ($health['code'] !== 0 || $health['data']['service'] !== 'waimao-backend') {
        throw new RuntimeException('Webman HTTP readiness failed.');
    }
}
echo json_encode([
    'runId' => $runId, 'database' => $db->name, 'mysql' => $db->version, 'mysqlServerId' => $db->server_id,
    'redis' => $businessInfo['redis_version'], 'redisServerId' => $serverId,
], JSON_THROW_ON_ERROR), PHP_EOL;
