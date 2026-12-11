<?php

declare(strict_types=1);

namespace app\platform\controller\api;

use app\common\ApiResponse;
use app\dto\PaginationDTO;
use Webman\Http\Response;

/** 提供平台 API 的 JSON 和分页响应。 */
abstract class BaseController
{
    /** 按平台接口约定返回处理结果。 */
    protected function success(array $data = [], string $msg = 'ok'): Response
    {
        return ApiResponse::success($data, $msg);
    }

    /** 用指定业务状态码生成失败响应。 */
    protected function error(string $msg, int $code = 1, array $data = []): Response
    {
        return ApiResponse::fail($msg, $code, $data);
    }

    /** 将平台分页列表适配为后台表格结构。 */
    protected function paginated(array $items, int $total, PaginationDTO $pageQuery, string $msg = 'ok'): Response
    {
        return $this->success([
            'records' => $items,
            'current' => $pageQuery->page,
            'size' => $pageQuery->limit,
            'total' => $total,
        ], $msg);
    }

}
