<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\exception\BusinessException;
use app\model\BaseModel;
use Illuminate\Database\Eloquent\Builder;

/** 商品资料属性定义及其填写规则。 */
final class ProductAttribute extends BaseModel
{
    protected $table = 'product_attributes';

    public $timestamps = false;

    protected $casts = [
        'options' => 'array', 'category_id' => 'integer', 'required' => 'boolean',
        'dealer_visible' => 'boolean', 'enabled' => 'boolean',
    ];

    /** 查询指定商户的属性，保持前后台显示顺序一致。 */
    public static function forTenant(int $tenantId): Builder
    {
        return self::query()->where('tenant_id', $tenantId)->orderBy('sort')->orderBy('id');
    }

    /** 保存适用字段的值，保留停用属性或其他分类中已填写的资料。 */
    public static function valuesForSave(int $tenantId, int $categoryId, mixed $submitted, array $existing): array
    {
        if (!is_array($submitted)) {
            throw new BusinessException('请提交有效的商品属性', 422);
        }
        $definitions = self::forTenant($tenantId)->where('enabled', true)
            ->whereIn('category_id', [0, $categoryId])->get()->keyBy('id');
        if (array_diff_key($submitted, $definitions->all()) !== []) {
            throw new BusinessException('商品属性不属于当前分类或已停用，请刷新表单', 422);
        }
        foreach ($definitions as $id => $definition) {
            $value = $submitted[$id] ?? '';
            if (!is_string($value) && !is_int($value) && !is_float($value)) {
                throw new BusinessException($definition->name . '填写格式不正确', 422);
            }
            $value = trim((string)$value);
            if ($value === '') {
                if ($definition->required) {
                    throw new BusinessException($definition->name . '为必填项', 422);
                }
                unset($existing[$id]);
                continue;
            }
            if (mb_strlen($value) > 255
                || ($definition->type === 'number' && (!is_numeric($value) || !is_finite((float)$value)))
                || ($definition->type === 'enum' && !in_array($value, $definition->options, true))) {
                throw new BusinessException($definition->name . '填写内容不符合属性定义', 422);
            }
            $existing[$id] = $value;
        }
        return $existing;
    }
}
