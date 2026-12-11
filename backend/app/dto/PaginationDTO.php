<?php

declare(strict_types=1);

namespace app\dto;

use app\validate\BaseValidate;

/** 列表查询的页码、页长和排序。 */
final readonly class PaginationDTO
{
    /** 供内部查询指定页长，HTTP 请求必须通过 fromArray 的限制。 */
    public function __construct(
        public int $page,
        public int $limit,
        public ?string $sortBy,
        public string $sortOrder,
    ) {
    }

    /** 读取 API 统一的分页及排序字段。 */
    public static function fromArray(array $input, int $defaultLimit = 20): self
    {
        $data = BaseValidate::make($input + [
            'page' => 1,
            'limit' => $defaultLimit,
            'sort_by' => null,
            'sort_order' => 'desc',
        ], [
            'page' => 'required|integer|min:1|max:2147483647',
            'limit' => 'required|integer|min:1|max:200',
            'sort_by' => 'nullable|string|max:80',
            'sort_order' => 'required|in:asc,desc',
        ], [
            'page.*' => '页码必须是有效的正整数',
            'limit.*' => '每页条数必须为 1 至 200 的整数',
            'sort_by.*' => '排序字段格式错误',
            'sort_order.*' => '排序方向必须为 asc 或 desc',
        ])->goCheck();

        return new self((int)$data['page'], (int)$data['limit'], $data['sort_by'], $data['sort_order']);
    }

    /** 返回当前页之前的行数。 */
    public function offset(): int
    {
        return ($this->page - 1) * $this->limit;
    }
}
