<?php

declare(strict_types=1);

namespace app\dealer\validate;

use app\validate\BaseValidate;

/** 自主和代客订货共用商品行，正式下单另外校验交货资料。 */
final class DealerOrderValidate extends BaseValidate
{
    /** 四个场景均需要校验的渠道及商品字段。 */
    protected const array PREVIEW_FIELDS = ['store_id', 'quote_id', 'items', 'items.*', 'items.*.product_id', 'items.*.quantity', 'items.*.unit_code'];

    /** 提交试算结果时接收的交货和防重字段。 */
    protected const array SUBMIT_FIELDS = ['request_id', 'preview_key', 'reorder_id', 'delivery', 'recipient', 'phone', 'address', 'remark', 'requested_date', 'customer_po_no'];

    protected array $rules = [
        'store_id' => 'required|integer|min:0',
        'quote_id' => 'nullable|integer|min:0',
        'items' => 'sometimes|array|list|max:100',
        'items.*' => 'array:product_id,quantity,unit_code',
        'items.*.product_id' => 'required|integer|min:1',
        'items.*.quantity' => 'required|integer|min:1|max:999999',
        'items.*.unit_code' => 'sometimes|string|max:60',
        'customer_id' => 'required|integer|min:1',
        'text' => 'sometimes|nullable|string',
        'request_id' => 'required|string',
        'preview_key' => 'required|string',
        'reorder_id' => 'nullable|integer|min:0',
        'address_id' => 'sometimes|integer|min:1',
        'from_cart' => 'sometimes|boolean',
        'delivery' => 'required|in:DELIVERY,PICKUP',
        'recipient' => 'required|string|max:80',
        'phone' => 'required|string|max:24',
        'address' => 'nullable|string|max:255',
        'remark' => 'nullable|string|max:1000',
        'requested_date' => 'nullable|string',
        'customer_po_no' => 'nullable|string|max:120',
        'sales_shares' => 'sometimes|array',
        'exchange_return_id' => 'sometimes|integer|min:1',
    ];

    protected array $scenes = [
        'preview' => self::PREVIEW_FIELDS,
        'submit' => [...self::PREVIEW_FIELDS, ...self::SUBMIT_FIELDS, 'address_id', 'from_cart'],
        'assistedPreview' => [...self::PREVIEW_FIELDS, 'customer_id', 'sales_shares', 'exchange_return_id'],
        'assistedImport' => ['store_id', 'customer_id', 'text'],
        'assistedSubmit' => [...self::PREVIEW_FIELDS, ...self::SUBMIT_FIELDS, 'customer_id', 'sales_shares', 'exchange_return_id'],
    ];

    protected array $messages = [
        'items.*.*' => '商品和订货数量必须是有效的正整数',
        'items.*' => '商品明细格式错误',
        'customer_po_no.max' => '客户采购单号最多 120 个字',
        '*' => '请检查订货渠道、商品明细和交货资料',
    ];
}
