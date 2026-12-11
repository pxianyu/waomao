<?php

declare(strict_types=1);

use Tests\Support\TestEnvironment;

require dirname(__DIR__) . '/bootstrap.php';

if (getenv('TEST_DB_RESET_CONFIRM') !== '1') {
    throw new RuntimeException('Set TEST_DB_RESET_CONFIRM=1 before resetting a test database.');
}

$database = trim((string)getenv('DB_DATABASE'));
if (!preg_match('/^[A-Za-z0-9_]+_(?:test|testing)$/', $database)) {
    throw new RuntimeException('Test database must end with _test or _testing.');
}

$dump = trim((string)(getenv('TEST_DB_DUMP') ?: dirname(__DIR__, 3) . '/waimao_crm.sql'));
if (!is_file($dump) || !is_readable($dump)) {
    throw new RuntimeException("Test database dump is missing or unreadable: {$dump}");
}

$host = (string)(getenv('DB_HOST') ?: '127.0.0.1');
$port = (int)(getenv('DB_PORT') ?: 3306);
$username = (string)(getenv('DB_USERNAME') ?: 'root');
$password = (string)(getenv('DB_PASSWORD') ?: '');
TestEnvironment::assertResetHostAllowed($host, (string)getenv('TEST_DB_RESET_HOST_CONFIRM'));
$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_TIMEOUT => 10,
];

$server = new PDO("mysql:host={$host};port={$port};charset=utf8mb4", $username, $password, $options);
$quotedDatabase = '`' . str_replace('`', '``', $database) . '`';
$server->exec("DROP DATABASE IF EXISTS {$quotedDatabase}");
$server->exec("CREATE DATABASE {$quotedDatabase} CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");

$connection = new PDO(
    "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4",
    $username,
    $password,
    $options
);
$connection->exec('SET FOREIGN_KEY_CHECKS=0');

$sql = file_get_contents($dump);
if ($sql === false) {
    throw new RuntimeException("Unable to read test database dump: {$dump}");
}

$statement = '';
$quote = null;
$length = strlen($sql);
$executed = 0;

for ($index = 0; $index < $length; $index++) {
    $character = $sql[$index];
    $next = $index + 1 < $length ? $sql[$index + 1] : '';

    if ($quote !== null) {
        $statement .= $character;
        if ($character === '\\' && $next !== '') {
            $statement .= $next;
            $index++;
            continue;
        }
        if ($character === $quote) {
            if ($next === $quote) {
                $statement .= $next;
                $index++;
            } else {
                $quote = null;
            }
        }
        continue;
    }

    if ($character === "'" || $character === '"' || $character === '`') {
        $quote = $character;
        $statement .= $character;
        continue;
    }

    if ($character === '#' || ($character === '-' && $next === '-' && isset($sql[$index + 2]) && ctype_space($sql[$index + 2]))) {
        while ($index < $length && $sql[$index] !== "\n") {
            $index++;
        }
        $statement .= "\n";
        continue;
    }

    if ($character === '/' && $next === '*' && ($index + 2 >= $length || $sql[$index + 2] !== '!')) {
        $end = strpos($sql, '*/', $index + 2);
        if ($end === false) {
            throw new RuntimeException('Unterminated SQL block comment in test database dump.');
        }
        $index = $end + 1;
        $statement .= "\n";
        continue;
    }

    if ($character !== ';') {
        $statement .= $character;
        continue;
    }

    $statement = trim($statement);
    if ($statement !== '') {
        try {
            $connection->exec($statement);
        } catch (Throwable $error) {
            $preview = preg_replace('/\s+/', ' ', substr($statement, 0, 160));
            throw new RuntimeException("Unable to import SQL near: {$preview}", 0, $error);
        }
        $executed++;
    }
    $statement = '';
}

$statement = trim($statement);
if ($statement !== '') {
    $connection->exec($statement);
    $executed++;
}

$connection->exec('SET FOREIGN_KEY_CHECKS=1');
fwrite(STDOUT, "Test database {$database} reset from {$dump} ({$executed} statements).\n");
