<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\model\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use app\merchant\support\TenantScope;

class LegacyFieldConfig extends BaseModel
{
    protected $table = 'legacy_field_configs';

    public static function queryScene(string $scene): Builder
    {
        $query = static::query();
        TenantScope::apply($query);
        return $query->where('scene', trim($scene));
    }

    public static function querySceneOrdered(string $scene): Builder
    {
        return static::queryScene($scene)
            ->orderBy('sort')
            ->orderBy('id');
    }

    public static function querySceneVisible(string $scene): Builder
    {
        return static::querySceneOrdered($scene)
            ->where('enabled', 1)
            ->where('list_visible', 1);
    }

    public static function findSceneField(string $scene, string $fieldKey): ?self
    {
        if ($scene === '' || $fieldKey === '') {
            return null;
        }

        return static::queryScene($scene)
            ->where('field_key', trim($fieldKey))
            ->first();
    }
}
