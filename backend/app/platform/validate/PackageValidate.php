<?php

declare(strict_types=1);

namespace app\platform\validate;

use app\validate\BaseValidate;

/** 套餐编辑和菜单授权的输入规则。 */
final class PackageValidate extends BaseValidate
{
    protected array $rules = [
        'id' => 'sometimes|integer|min:0',
        'name' => 'required|string|max:100',
        'code' => 'required|string|max:64',
        'description' => 'nullable|string|max:500',
        'durationDays' => 'sometimes|integer|min:0',
        'isTrial' => 'sometimes|integer|in:0,1',
        'status' => 'sometimes|integer|in:0,1',
        'sort' => 'sometimes|integer',
        'price' => 'sometimes|numeric|min:0',
        'packageId' => 'required|integer|min:1',
        'permissions' => 'present|array|list',
        'permissions.*' => 'required|string|max:150',
        'actions' => 'present|array|list',
        'actions.*' => 'required|string|max:150',
    ];

    protected array $scenes = [
        'save' => ['id', 'name', 'code', 'description', 'durationDays', 'isTrial', 'status', 'sort', 'price'],
        'savePermissions' => ['packageId', 'permissions', 'permissions.*', 'actions', 'actions.*'],
    ];

    /** 保存空菜单列表是有效操作，缺少列表则提示补全表单。 */
    public function messages(): array
    {
        return $this->scene() === 'savePermissions'
            ? ['*' => '请选择套餐并提交有效的菜单列表']
            : [
                'name.required' => '请输入套餐名称和编码',
                'code.required' => '请输入套餐名称和编码',
                '*' => '请检查套餐字段的格式和取值',
            ];
    }
}
