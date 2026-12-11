<?php

declare(strict_types=1);

namespace app\merchant\service\legacy;

use app\exception\BusinessException;
use app\merchant\model\LegacyFieldConfig;
use app\merchant\repository\support\TenantScopeFilter;

class LegacyFieldConfigService
{
    /** 固定字段布局需要与当前业务定义同步的场景。 */
    private const array STRICT_SYNC_SCENES = ['purchase_order_detail', 'pending_purchase_list', 'sales_receivable_list', 'shipping_order_list', 'shipping_order_detail'];
    /** 搜索配置键与实际查询字段的对应关系。 */
    private const array SEARCH_FIELD_MAP = [
        'follow_status_name' => ['query_key' => 'follow_status_code', 'type' => 'select', 'option_key' => 'follow_status_options'],
        'owner_name' => ['query_key' => 'owner_user_id', 'type' => 'select', 'option_key' => 'owner_options'],
        'name' => ['query_key' => 'name', 'type' => 'text'],
        'name_zh' => ['query_key' => 'name', 'type' => 'text'],
        'quotation_no' => ['query_key' => 'bianhao', 'type' => 'text'],
        'contact_name' => ['query_key' => 'contact_name', 'type' => 'text'],
        'phone' => ['query_key' => 'tel', 'type' => 'text'],
        'type_name' => ['query_key' => 'type_code', 'type' => 'text'],
        'email' => ['query_key' => 'email', 'type' => 'text'],
        'address' => ['query_key' => 'address', 'type' => 'text'],
        'bank_name' => ['query_key' => 'bank_name', 'type' => 'text'],
        'bank_account' => ['query_key' => 'bank_account', 'type' => 'text'],
        'taxpayer_no' => ['query_key' => 'taxpayer_no', 'type' => 'text'],
        'country_name' => ['query_key' => 'country', 'type' => 'text'],
        'remark' => ['query_key' => 'remark', 'type' => 'text'],
        'sales_no' => ['query_key' => 'bianhao', 'type' => 'text'],
        'customer_name' => ['query_key' => 'custom_key', 'type' => 'text'],
        'order_date' => ['query_key' => 'djdate', 'type' => 'date'],
        'valid_until' => ['query_key' => 'riqi', 'type' => 'date'],
    ];

    public function pagePayload(string $scene): array
    {
        $this->seedDefaults($scene);
        $config = $this->sceneConfig($scene);
        return [
            'scene' => $scene,
            'title' => (string)$config['title'],
            'note' => (string)$config['note'],
            'mode' => (string)$config['mode'],
            'rows' => $this->rows($scene),
        ];
    }

    public function meta(string $scene): array
    {
        $this->seedDefaults($scene);
        $config = $this->sceneConfig($scene);
        $rows = $this->rows($scene);

        return [
            'scene' => $scene,
            'mode' => (string)$config['mode'],
            'title' => (string)$config['title'],
            'list_fields' => array_values(array_filter($rows, static fn (array $row): bool => (int)($row['enabled'] ?? 0) === 1 && (int)($row['list_visible'] ?? 0) === 1)),
            'search_fields' => $this->searchFields($scene, $rows),
        ];
    }

    public function seedDefaults(string $scene): void
    {
        $fields = $this->sceneFields($scene);
        if (in_array($scene, self::STRICT_SYNC_SCENES, true)) {
            $this->syncSceneFields($scene, $fields);
            return;
        }

        foreach ($fields as $field) {
            $fieldKey = trim((string)($field['field_key'] ?? ''));
            if ($fieldKey === '' || LegacyFieldConfig::findSceneField($scene, $fieldKey) !== null) {
                continue;
            }

            LegacyFieldConfig::query()->create(TenantScopeFilter::fill($this->fieldPayload($scene, $fieldKey, $field)));
        }
    }

    public function updateLabel(int $id, string $label): void
    {
        $row = $this->findById($id);
        if ((int)($row->label_editable ?? 0) !== 1) {
            throw new BusinessException('当前属性名称不可修改');
        }

        $value = trim($label);
        if ($value === '') {
            throw new BusinessException('属性名称不能为空');
        }

        $exists = LegacyFieldConfig::queryScene((string)$row->scene)
            ->where('field_label_zh', $value)
            ->where('id', '<>', $row->id)
            ->exists();
        if ($exists) {
            throw new BusinessException('不能有相同的属性名');
        }

        $row->fill(['field_label_zh' => $value, 'updated_at' => LegacyFieldConfig::nowString()])->save();
    }

    public function updateWidth(int $id, int $width): void
    {
        if ($width <= 0) {
            throw new BusinessException('宽度需要输入正确的正整数');
        }

        $row = $this->findById($id);
        $row->fill(['width' => $width, 'updated_at' => LegacyFieldConfig::nowString()])->save();
    }

    public function updateToggle(int $id, string $field, bool $enabled): void
    {
        if (!in_array($field, ['enabled', 'list_visible', 'search_visible'], true)) {
            throw new BusinessException('不支持的字段切换');
        }

        $row = $this->findById($id);
        if ($field === 'search_visible' && $enabled) {
            $this->guardSearchLimit((string)$row->scene, $id);
        }

        $payload = [$field => $enabled ? 1 : 0];
        if ($field === 'enabled' && !$enabled) {
            $payload['list_visible'] = 0;
            $payload['search_visible'] = 0;
        }
        if ($field === 'list_visible' && !$enabled) {
            $payload['enabled'] = (int)($row->enabled ?? 0);
        }
        $payload['updated_at'] = LegacyFieldConfig::nowString();
        $row->fill($payload)->save();
    }

    public function move(int $id, string $direction): void
    {
        $row = $this->findById($id);
        $rows = LegacyFieldConfig::querySceneOrdered((string)$row->scene)->get(['id', 'sort'])->toArray();
        $index = $this->rowIndex($rows, $id);
        if ($index < 0) {
            throw new BusinessException('字段不存在');
        }

        $targetIndex = $direction === 'up' ? $index - 1 : $index + 1;
        if (!isset($rows[$targetIndex])) {
            return;
        }

        $currentSort = (int)($rows[$index]['sort'] ?? 0);
        $targetSort = (int)($rows[$targetIndex]['sort'] ?? 0);
        $targetId = (int)($rows[$targetIndex]['id'] ?? 0);
        $now = LegacyFieldConfig::nowString();

        $currentQuery = LegacyFieldConfig::query()->where('id', $id);
        TenantScopeFilter::apply($currentQuery);
        $currentQuery->update(['sort' => $targetSort, 'updated_at' => $now]);

        $targetQuery = LegacyFieldConfig::query()->where('id', $targetId);
        TenantScopeFilter::apply($targetQuery);
        $targetQuery->update(['sort' => $currentSort, 'updated_at' => $now]);
    }

    private function rows(string $scene): array
    {
        return LegacyFieldConfig::querySceneOrdered($scene)
            ->get()
            ->map(static function (LegacyFieldConfig $row): array {
                return [
                    'id' => (int)$row->id,
                    'scene' => (string)($row->scene ?? ''),
                    'field_key' => (string)($row->field_key ?? ''),
                    'field_type' => (string)($row->field_type ?? ''),
                    'field_label_zh' => (string)($row->field_label_zh ?? ''),
                    'field_label_en' => (string)($row->field_label_en ?? ''),
                    'width' => (int)($row->width ?? 120),
                    'enabled' => (int)($row->enabled ?? 0),
                    'list_visible' => (int)($row->list_visible ?? 0),
                    'search_visible' => (int)($row->search_visible ?? 0),
                    'sort' => (int)($row->sort ?? 0),
                    'label_editable' => (int)($row->label_editable ?? 0),
                ];
            })
            ->toArray();
    }

    private function searchFields(string $scene, array $rows): array
    {
        if (($this->sceneConfig($scene)['mode'] ?? '') !== 'full') {
            return [];
        }

        $items = [];
        foreach ($rows as $row) {
            $fieldKey = trim((string)($row['field_key'] ?? ''));
            if ((int)($row['search_visible'] ?? 0) !== 1 || !isset(self::SEARCH_FIELD_MAP[$fieldKey])) {
                continue;
            }
            $items[] = [
                'field_key' => $fieldKey,
                'label' => (string)($row['field_label_zh'] ?? $fieldKey),
                'query_key' => (string)self::SEARCH_FIELD_MAP[$fieldKey]['query_key'],
                'type' => (string)self::SEARCH_FIELD_MAP[$fieldKey]['type'],
                'option_key' => (string)(self::SEARCH_FIELD_MAP[$fieldKey]['option_key'] ?? ''),
            ];
        }
        return $items;
    }

    private function guardSearchLimit(string $scene, int $currentId): void
    {
        $limit = (int)($this->sceneConfig($scene)['max_search_visible'] ?? 0);
        if ($limit <= 0) {
            return;
        }

        $count = (int)LegacyFieldConfig::queryScene($scene)
            ->where('search_visible', 1)
            ->where('id', '<>', $currentId)
            ->count();
        if ($count >= $limit) {
            throw new BusinessException('最多设置 5 个搜索项');
        }
    }

    private function findById(int $id): LegacyFieldConfig
    {
        $query = LegacyFieldConfig::query();
        TenantScopeFilter::apply($query);
        $row = $query->find($id);
        if ($row === null) {
            throw new BusinessException('字段不存在');
        }
        return $row;
    }

    private function rowIndex(array $rows, int $id): int
    {
        foreach ($rows as $index => $row) {
            if ((int)($row['id'] ?? 0) === $id) {
                return $index;
            }
        }
        return -1;
    }

    private function sceneConfig(string $scene): array
    {
        $registry = include base_path('app/merchant/support/legacy/legacy_field_scene_registry.php');
        $masterdataRegistryFile = base_path('app/merchant/support/legacy/legacy_field_masterdata_scene_registry.php');
        if (is_file($masterdataRegistryFile)) {
            $masterdataRegistry = include $masterdataRegistryFile;
            if (is_array($masterdataRegistry) && $masterdataRegistry !== []) {
                $registry = array_replace($registry, $masterdataRegistry);
            }
        }
        $config = $registry[trim($scene)] ?? null;
        if (!is_array($config)) {
            throw new BusinessException('不支持的字段配置场景');
        }
        return $config;
    }

    private function sceneFields(string $scene): array
    {
        return (array)($this->sceneConfig($scene)['fields'] ?? []);
    }

    private function syncSceneFields(string $scene, array $fields): void
    {
        $existingRows = LegacyFieldConfig::queryScene($scene)->get()->keyBy('field_key');
        $keepKeys = [];
        foreach ($fields as $field) {
            $fieldKey = trim((string)($field['field_key'] ?? ''));
            if ($fieldKey === '') {
                continue;
            }

            $keepKeys[] = $fieldKey;
            $payload = $this->fieldPayload($scene, $fieldKey, $field);
            $existing = $existingRows->get($fieldKey);
            if ($existing instanceof LegacyFieldConfig) {
                unset($payload['created_at']);
                $existing->fill($payload)->save();
                continue;
            }

            LegacyFieldConfig::query()->create(TenantScopeFilter::fill($payload));
        }

        if ($keepKeys !== []) {
            LegacyFieldConfig::queryScene($scene)->whereNotIn('field_key', $keepKeys)->delete();
        }
    }

    private function fieldPayload(string $scene, string $fieldKey, array $field): array
    {
        $now = LegacyFieldConfig::nowString();
        return [
            'scene' => $scene,
            'field_key' => $fieldKey,
            'field_type' => (string)($field['field_type'] ?? '基本属性'),
            'field_label_zh' => (string)($field['field_label_zh'] ?? $fieldKey),
            'field_label_en' => (string)($field['field_label_en'] ?? ''),
            'width' => (int)($field['width'] ?? 120),
            'enabled' => (int)($field['enabled'] ?? 1),
            'list_visible' => (int)($field['list_visible'] ?? 1),
            'search_visible' => (int)($field['search_visible'] ?? 0),
            'sort' => (int)($field['sort'] ?? 100),
            'label_editable' => (int)($field['label_editable'] ?? 0),
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }
}
