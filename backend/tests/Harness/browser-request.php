<?php

declare(strict_types=1);

$request = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
if (!preg_match('~^/(?:api/|health$)~D', $request['path']) || !in_array($request['method'], ['GET', 'POST'], true)
    || preg_match('/[\r\n]/', $request['authorization'])) {
    throw new RuntimeException('Invalid browser test request.');
}
$body = file_get_contents('http://127.0.0.1:18787' . $request['path'], context: stream_context_create([
    'http' => [
        'method' => $request['method'], 'content' => $request['body'], 'ignore_errors' => true,
        'follow_location' => 0, 'timeout' => 8,
        'header' => ['Accept: application/json', 'Content-Type: application/json', 'Authorization: ' . $request['authorization']],
    ],
]));
if ($body === false || !preg_match('/^HTTP\/\S+ ([0-9]{3})/', $http_response_header[0], $status)) {
    throw new RuntimeException('Isolated Webman did not respond.');
}
echo $status[1], "\n", $body;
