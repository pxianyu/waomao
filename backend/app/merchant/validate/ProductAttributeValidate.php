<?php

declare(strict_types=1);

namespace app\merchant\validate;

use app\validate\BaseValidate;

/** 商品属性定义表单的输入约束。 */
final class ProductAttributeValidate extends BaseValidate
{
    protected array $rules = [
        'id' => 'required|integer|min:0',
        'name' => 'required|string|max:80',
        'code' => 'required|regex:/^[a-z][a-z0-9_]{1,39}$/D',
        'type' => 'required|in:text,number,enum',
        'options' => 'present|array|list|max:50|required_if:type,enum',
        'options.*' => 'required|string|max:80|distinct',
        'category_id' => 'required|integer|min:0',
        'required' => 'required|boolean',
        'dealer_visible' => 'required|boolean',
        'enabled' => 'required|boolean',
        'sort' => 'required|integer|between:0,999999',
    ];
}
