<?php

declare(strict_types=1);

namespace app\merchant\validate;

use app\validate\BaseValidate;

/** 输入约束用于模板维护和商品规格建档。 */
final class ProductSpecValidate extends BaseValidate
{
    /** 模板与商品保存各自提交的字段约束。 */
    protected array $rules = [
        'id' => 'sometimes|integer|min:1',
        'name' => 'required|string|max:120',
        'axes' => 'required|string|max:3000',
        'variants' => 'sometimes|array|list|max:100',
        'variants.*' => 'required|array:sku_no,spec_zh,dealer_standard_price,suggested_retail_price,dealer_barcode,dealer_barcodes,dealer_order_units',
        'variants.*.sku_no' => 'required|string|max:60|distinct:ignore_case',
        'variants.*.spec_zh' => 'required|string|max:255|distinct',
        'variants.*.dealer_standard_price' => 'sometimes|numeric|min:0.0001',
        'variants.*.suggested_retail_price' => 'sometimes|numeric|min:0',
        'variants.*.dealer_barcode' => 'sometimes|nullable|string|max:64',
        'variants.*.dealer_barcodes' => 'sometimes|nullable|array|list|max:20',
        'variants.*.dealer_order_units' => 'sometimes|nullable|array|list|max:20',
    ];

    /** 在两个入口分别验证模板定义与追加规格。 */
    protected array $scenes = [
        'template' => ['id', 'name', 'axes'],
        'variants' => [
            'variants', 'variants.*', 'variants.*.sku_no', 'variants.*.spec_zh',
            'variants.*.dealer_standard_price', 'variants.*.suggested_retail_price',
            'variants.*.dealer_barcode', 'variants.*.dealer_barcodes', 'variants.*.dealer_order_units',
        ],
    ];
}
