<?php

declare(strict_types=1);

namespace app\common;

use Webman\Http\Response;

final class ApiResponse
{
    public static function success(array $data = [], string $msg = 'ok'): Response
    {
        return json([
            'code' => 0,
            'msg' => $msg,
            'data' => $data,
        ]);
    }

    public static function list(array $items, int $count, string $msg = 'ok'): Response
    {
        return json([
            'code' => 0,
            'msg' => $msg,
            'data' => $items,
            'count' => $count,
        ]);
    }

    public static function fail(string $msg, int $code = 1, array $data = []): Response
    {
        return json([
            'code' => $code,
            'msg' => $msg,
            'data' => $data,
        ]);
    }
}
