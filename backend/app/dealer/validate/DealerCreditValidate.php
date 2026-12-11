<?php

declare(strict_types=1);

namespace app\dealer\validate;

use app\validate\BaseValidate;

/** 校验授信政策变更的账套、额度和逾期规则。 */
final class DealerCreditValidate extends BaseValidate
{
    protected array $rules = [
        'store_id' => 'required|integer|min:0',
        'customer_id' => 'required|integer|gt:0',
        'enabled' => 'required|integer|in:0,1',
        'credit_limit' => 'required|string',
        'payment_terms_days' => 'required|integer|gt:0|max:65535',
        'block_overdue' => 'required|integer|in:0,1',
    ];

    protected array $scenes = [
        'save' => ['store_id', 'customer_id', 'enabled', 'credit_limit', 'payment_terms_days', 'block_overdue'],
    ];

    /** 授信金额和账期错误应明确反馈到政策表单。 */
    public function messages(): array
    {
        return ['*' => '请填写有效的授信额度、账期和逾期规则'];
    }
}
