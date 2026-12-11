<?php

declare(strict_types=1);

namespace app\merchant\validate;

use app\validate\BaseValidate;

/** 校验商品中心批量变更销售状态的请求。 */
final class ProductStatusValidate extends BaseValidate
{
    /** 仅接受商品 ID 列表与目标销售状态。 */
    protected array $rules = [
        'ids' => 'required|array|list',
        'ids.*' => 'required|integer|min:1|distinct',
        'status' => 'required|integer|in:0,1',
    ];
}
