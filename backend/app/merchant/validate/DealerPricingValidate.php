<?php

declare(strict_types=1);

namespace app\merchant\validate;

use app\validate\BaseValidate;

/** 渠道价格等级、商品价和价格审批的输入规则。 */
final class DealerPricingValidate extends BaseValidate
{
    protected array $rules = [
        'id' => 'sometimes|integer|min:0',
        'store_id' => 'sometimes|integer|min:0',
        'level_id' => 'sometimes|integer|min:0',
        'customer_id' => 'sometimes|integer|min:0',
        'name' => 'required|string|max:80',
        'sort' => 'sometimes|integer|min:0',
        'status' => 'sometimes|integer|in:0,1',
        'items' => 'required|array|list',
        'items.*' => 'required|array',
        'decision' => 'required|in:approve,reject',
        'reason' => 'required|string|max:500',
    ];

    protected array $scenes = [
        'saveLevel' => ['id', 'store_id', 'name', 'sort', 'status'],
        'savePrices' => ['store_id', 'level_id', 'customer_id', 'items', 'items.*'],
        'reviewPrice' => ['id', 'decision', 'reason'],
    ];

    /** 等级可以新增，审批必须指定已有申请。 */
    public function rules(): array
    {
        $rules = parent::rules();
        if ($this->scene() === 'reviewPrice') {
            $rules['id'] = 'required|integer|min:1';
        }
        return $rules;
    }

    /** 错误消息使用当前业务动作的术语。 */
    public function messages(): array
    {
        return ['*' => match ($this->scene()) {
            'saveLevel' => '请输入等级名称并检查等级配置',
            'savePrices' => '请提交有效的经销商价格明细',
            'reviewPrice' => '请选择审批单、审核结果并填写说明',
        }];
    }
}
