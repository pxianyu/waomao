<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\exception\BusinessException;
use app\model\BaseModel;
use Illuminate\Database\Eloquent\Builder;

/** 规格模板与编辑器共用的规格维度。 */
final class ProductSpecTemplate extends BaseModel
{
    protected $table = 'product_spec_templates';

    public $timestamps = false;

    protected $casts = ['axes' => 'array'];

    /** 按认证商户查询模板。 */
    public static function forTenant(int $tenantId): Builder
    {
        return self::query()->where('tenant_id', $tenantId);
    }

    /** 检查维度和值的唯一性，避免生成重复或超过单次建档范围的组合。 */
    public static function parseAxes(string $input): array
    {
        $axes = [];
        $names = [];
        $combinations = 1;
        foreach (explode("\n", trim($input)) as $line) {
            if (trim($line) === '') {
                continue;
            }
            $parts = explode('=', $line);
            if (count($parts) !== 2) {
                throw new BusinessException('每行填写一个规格维度，例如：口味=原味,海盐', 422);
            }
            $name = trim($parts[0]);
            $values = array_map('trim', explode(',', str_replace('，', ',', $parts[1])));
            if ($name === '' || in_array('', $values, true)
                || in_array($name, $names, true) || count(array_unique($values)) !== count($values)) {
                throw new BusinessException('规格维度和值不能为空或重复', 422);
            }
            $combinations *= count($values);
            if ($combinations > 100) {
                throw new BusinessException('单次最多生成 100 个规格组合', 422);
            }
            $names[] = $name;
            $axes[] = ['name' => $name, 'values' => $values];
        }
        if ($axes === []) {
            throw new BusinessException('请至少填写一个规格维度', 422);
        }

        return $axes;
    }
}
