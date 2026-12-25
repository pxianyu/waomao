<?php

declare(strict_types=1);

function forwardBrowserRequest(string $inputLine): array
{
    $request = json_decode($inputLine, true, flags: JSON_THROW_ON_ERROR);
    if (!preg_match('~^/(?:api/|health$|admin/health$|admin/system/db_ops/page$|app/admin/(?:database/status)?$)~D', $request['path']) || !in_array($request['method'], ['GET', 'POST'], true)
        || !preg_match('~^(?:application/(?:json|x-www-form-urlencoded)(?:;\s*charset=utf-8)?|multipart/form-data;\s*boundary=[a-z0-9_-]+)$~iD', $request['contentType'])
        || preg_match('/[\r\n]/', $request['authorization'] . $request['path'])) {
        throw new RuntimeException('Invalid browser test request.');
    }
    $body = file_get_contents('http://127.0.0.1:18787' . $request['path'], context: stream_context_create([
        'http' => [
            'method' => $request['method'], 'content' => base64_decode($request['body'], true), 'ignore_errors' => true,
            'follow_location' => 0, 'timeout' => 8,
            'header' => ['Accept: application/json', 'Content-Type: ' . $request['contentType'], 'Authorization: ' . $request['authorization']],
        ],
    ]));
    if ($body === false || !preg_match('/^HTTP\/\S+ ([0-9]{3})/', $http_response_header[0], $status)) {
        throw new RuntimeException('Isolated Webman did not respond.');
    }
    return [(int)$status[1], $body];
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
