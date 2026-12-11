<?php

declare(strict_types=1);

namespace app\merchant\validate;

use app\validate\BaseValidate;

/** 商品品牌的保存和删除表单。 */
final class ProductBrandValidate extends BaseValidate
{
    protected array $rules = [
        'id' => 'required|integer|min:1',
        'name' => 'required|string|max:120',
        'brand_id' => 'nullable|integer|min:1',
    ];

    protected array $scenes = [
        'create' => ['name'],
        'update' => ['id', 'name'],
        'delete' => ['id'],
        'assign' => ['brand_id'],
    ];
}
