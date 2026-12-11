<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);

if (getenv('RUN_COMPLETE_TESTS') !== '1') {
    $suites = ['Unit', 'Architecture', 'Feature', 'Security', 'Regression'];

    if (getenv('RUN_DB_TESTS') === '1') {
        $suites[] = 'Integration';
    } else {
        fwrite(STDOUT, "integration: skipped (set RUN_DB_TESTS=1 with an isolated database)\n");
    }

    if (getenv('RUN_HTTP_TESTS') === '1') {
        $suites[] = 'Http';
    } else {
        fwrite(STDOUT, "http: skipped (set RUN_HTTP_TESTS=1 with a local backend URL)\n");
    }

    exit(runCommand([PHP_BINARY, $root . '/vendor/bin/phpunit', '--testsuite', implode(',', $suites)], $root));
}

require $root . '/tests/bootstrap.php';
setEnvironment('RUN_DB_TESTS', '1');
setEnvironment('RUN_HTTP_TESTS', '1');

$port = (int)(getenv('TEST_HTTP_PORT') ?: 18787);
if ($port < 1 || $port > 65535) {
    throw new RuntimeException('TEST_HTTP_PORT must be between 1 and 65535.');
}

$backendUrl = "http://127.0.0.1:{$port}";
setEnvironment('TEST_BACKEND_URL', $backendUrl);

$serverProcess = null;
$serverPid = 0;
$serverLog = '';
register_shutdown_function(static function () use (&$serverProcess, &$serverPid): void {
    stopWebman($serverProcess, $serverPid);
});

$exitCode = 0;
try {
    runRequired([PHP_BINARY, $root . '/tests/bin/reset-db.php'], $root);
    runRequired([PHP_BINARY, $root . '/tests/bin/reset-redis.php'], $root);
    runRequired([PHP_BINARY, $root . '/webman', 'waimao:migrate'], $root);
    runRequired([
        PHP_BINARY,
        $root . '/vendor/bin/phpunit',
        '--testsuite',
        'Unit,Architecture,Feature,Security,Regression,Integration',
    ], $root);

    [$serverProcess, $serverPid, $serverLog] = startWebman($root, $backendUrl);
    runRequired([PHP_BINARY, $root . '/vendor/bin/phpunit', '--testsuite', 'Http,HttpMaintenance'], $root);
} catch (ProcessFailure $error) {
    $exitCode = $error->exitCode;
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
} catch (Throwable $error) {
    $exitCode = 1;
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
} finally {
    stopWebman($serverProcess, $serverPid);
    if ($exitCode !== 0 && $serverLog !== '' && is_file($serverLog)) {
        $log = file_get_contents($serverLog);
        if ($log !== false && trim($log) !== '') {
            fwrite(STDERR, "Webman log tail:\n" . substr($log, -4000) . PHP_EOL);
        }
    }
    if ($serverLog !== '' && is_file($serverLog)) {
        @unlink($serverLog);
    }
}

exit($exitCode);

final class ProcessFailure extends RuntimeException
{
    public function __construct(public readonly int $exitCode, string $command)
    {
        parent::__construct("Command failed ({$exitCode}): {$command}");
    }
}

function setEnvironment(string $key, string $value): void
{
    putenv("{$key}={$value}");
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}

function runRequired(array $command, string $cwd): void
{
    $code = runCommand($command, $cwd);
    if ($code !== 0) {
        throw new ProcessFailure($code, implode(' ', array_map('strval', $command)));
    }
}

function runCommand(array $command, string $cwd): int
{
    $process = proc_open($command, [STDIN, STDOUT, STDERR], $pipes, $cwd, null, ['bypass_shell' => true]);
    if (!is_resource($process)) {
        throw new RuntimeException('Unable to start command: ' . implode(' ', $command));
    }

    return proc_close($process);
}

function healthIsReady(string $url): bool
{
    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => 1,
            'ignore_errors' => true,
        ],
    ]);
    $body = @file_get_contents($url . '/health', false, $context);
    if ($body === false || !isset($http_response_header)) {
        return false;
    }

    foreach ($http_response_header as $header) {
        if (preg_match('/^HTTP\/\S+\s+(\d{3})/', $header, $matches) && (int)$matches[1] !== 200) {
            return false;
        }
    }

    $payload = json_decode($body, true);
    return is_array($payload)
        && ((int)($payload['code'] ?? -1) === 0 || strtolower((string)($payload['status'] ?? '')) === 'ok');
}

function startWebman(string $root, string $url): array
{
    if (healthIsReady($url)) {
        throw new RuntimeException("A service is already listening at {$url}; stop it before complete tests.");
    }

    $log = tempnam(sys_get_temp_dir(), 'waimao-test-');
    if ($log === false) {
        throw new RuntimeException('Unable to create a temporary Webman log.');
    }

    $nullDevice = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    $process = proc_open(
        \Tests\Support\TestEnvironment::webmanStartCommand($root),
        [
            0 => ['file', $nullDevice, 'r'],
            1 => ['file', $log, 'a'],
            2 => ['file', $log, 'a'],
        ],
        $pipes,
        $root,
        null,
        ['bypass_shell' => true]
    );
    if (!is_resource($process)) {
        @unlink($log);
        throw new RuntimeException('Unable to start Webman for HTTP tests.');
    }

    $status = proc_get_status($process);
    $pid = (int)($status['pid'] ?? 0);
    $deadline = microtime(true) + 60;
    while (microtime(true) < $deadline) {
        if (healthIsReady($url)) {
            return [$process, $pid, $log];
        }
        $status = proc_get_status($process);
        if (!$status['running']) {
            $output = file_get_contents($log) ?: '';
            stopWebman($process, $pid);
            @unlink($log);
            throw new RuntimeException('Webman exited before health check. ' . substr($output, -2000));
        }
        usleep(250000);
    }

    $output = file_get_contents($log) ?: '';
    stopWebman($process, $pid);
    @unlink($log);
    throw new RuntimeException('Webman health check timed out. ' . substr($output, -2000));
}

function stopWebman(mixed &$process, int &$pid): void
{
    if ($pid > 0 && PHP_OS_FAMILY === 'Windows') {
        exec('taskkill /F /T /PID ' . $pid, $output, $status);
    } elseif (is_resource($process)) {
        @proc_terminate($process);
    }

    if (is_resource($process)) {
        @proc_close($process);
    }
    $process = null;
    $pid = 0;
}
