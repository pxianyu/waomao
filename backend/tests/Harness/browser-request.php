<?php

declare(strict_types=1);

use Tests\Harness\LocalHttpClient;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

function forwardBrowserRequest(string $inputLine): array
{
    $request = json_decode($inputLine, true, flags: JSON_THROW_ON_ERROR);
    if (!preg_match('~^/(?:api/|health$|admin/health$|admin/system/db_ops/page$|app/admin/(?:database/status)?$)~D', $request['path']) || !in_array($request['method'], ['GET', 'POST'], true)
        || !preg_match('~^(?:application/(?:json|x-www-form-urlencoded)(?:;\s*charset=utf-8)?|multipart/form-data;\s*boundary=[a-z0-9_-]+)$~iD', $request['contentType'])
        || preg_match('/[\r\n]/', $request['authorization'] . $request['path'])) {
        throw new RuntimeException('Invalid browser test request.');
    }
    $body = base64_decode($request['body'], true);
    if ($body === false) {
        throw new RuntimeException('Invalid browser request body.');
    }
    return LocalHttpClient::request('http://127.0.0.1:18787' . $request['path'], 8, [
        'method' => $request['method'], 'data' => $body,
        'headers' => ['Accept' => 'application/json', 'Content-Type' => $request['contentType'], 'Authorization' => $request['authorization']],
    ]);
}

if (($argv[1] ?? '') !== '--stream') {
    [$status, $body] = forwardBrowserRequest(stream_get_contents(STDIN));
    echo $status, "\n", $body;
    exit;
}

while (($line = fgets(STDIN)) !== false) {
    try {
        [$status, $body] = forwardBrowserRequest($line);
        echo $status, ' ', base64_encode($body), PHP_EOL;
    } catch (Throwable) {
        echo '502 ', PHP_EOL;
    }
}
