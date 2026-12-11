<?php

declare(strict_types=1);

namespace app\merchant\repository\crm;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use Carbon\Carbon;
use app\merchant\model\Customer;
use app\merchant\model\CustomerFollowLog;
use app\merchant\model\DictItem;
use app\merchant\model\DictType;
use app\merchant\support\TenantScope;
use support\Db;

class DictRepository
{
    public function itemsByCode(string $dictCode): array
    {
        return DictItem::queryScoped('di')
            ->join('dict_types as dt', 'dt.id', '=', 'di.dict_type_id')
            ->where('dt.dict_code', $dictCode)
            ->where('di.status', 1)
            ->orderBy('di.sort')
            ->orderBy('di.id')
            ->get(['di.id', 'di.item_label', 'di.item_value', 'di.item_color'])
            ->toArray();
    }

    public function page(string $dictCode, PaginationDTO $pageQuery, array $filters, array $config): array
    {
        $typeId = $this->dictTypeId($dictCode);
        if ($typeId === null) {
            return ['items' => [], 'total' => 0];
        }

        $query = DictItem::queryActive()->where('dict_type_id', $typeId);
        $this->applyFilters($query, $filters, $config);
        $total = (int)(clone $query)->count();
        $sortColumn = $this->resolveSortColumn($pageQuery, $config);
        $sortOrder = $pageQuery->sortBy !== null && $pageQuery->sortBy !== ''
            ? $pageQuery->sortOrder
            : ($config['default_sort']['order'] ?? 'desc');
        $orderedQuery = $query->orderBy($sortColumn, $sortOrder);
        if ($sortColumn !== 'id') {
            $orderedQuery->orderBy('id', $sortOrder);
        }

        $rows = $orderedQuery
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get(['id', 'item_label', 'item_value', 'item_color', 'sort', 'ext', 'created_at', 'updated_at'])
            ->toArray();

        $items = [];
        foreach ($rows as $row) {
            $items[] = $this->mapRow($row, $config);
        }

        return ['items' => $items, 'total' => $total];
    }

    public function find(string $dictCode, int $id, array $config): ?array
    {
        $typeId = $this->dictTypeId($dictCode);
        if ($typeId === null || $id <= 0) {
            return null;
        }

        $model = DictItem::queryActive()
            ->where('dict_type_id', $typeId)
            ->where('id', $id)
            ->first(['id', 'item_label', 'item_value', 'item_color', 'sort', 'ext', 'created_at', 'updated_at']);
        if ($model === null) {
            return null;
        }

        return $this->mapRow($model->toArray(), $config);
    }

    public function save(string $dictCode, array $config, array $payload, string $username): void
    {
        $typeId = $this->dictTypeId($dictCode);
        if ($typeId === null) {
            $typeId = $this->createDictType($dictCode, $config);
        }

        $id = (int)($payload['id'] ?? 0);
        $model = $id > 0
            ? DictItem::queryScoped()->where('dict_type_id', $typeId)->where('id', $id)->first()
            : null;
        if ($id > 0 && $model === null) {
            throw new BusinessException('字典项不存在或无权限');
        }
        $name = trim((string)($payload['name'] ?? ''));
        if ($name === '') {
            if (($config['allow_empty'] ?? false) === false) {
                throw new BusinessException((string)($config['title'] ?? '字典项') . '不能为空');
            }
            return;
        }

        foreach (($config['max_lengths'] ?? []) as $field => $maxLength) {
            if (mb_strlen((string)($payload[$field] ?? '')) > (int)$maxLength) {
                throw new BusinessException((string)($config['title'] ?? '字典项') . '字段长度不能超过' . (int)$maxLength);
            }
        }

        foreach (($config['required_fields'] ?? []) as $field => $label) {
            if (trim((string)($payload[$field] ?? '')) === '') {
                throw new BusinessException((string)$label . '不能为空');
            }
        }

        foreach (($config['field_patterns'] ?? []) as $field => [$pattern, $message]) {
            if (!preg_match((string)$pattern, trim((string)($payload[$field] ?? '')))) {
                throw new BusinessException((string)$message);
            }
        }

        $sort = (int)($payload['sort'] ?? ($model?->sort ?? 0));
        if (isset($config['sort_range'])) {
            [$sortMin, $sortMax] = array_map('intval', $config['sort_range']);
            if ($sort < $sortMin || $sort > $sortMax) {
                throw new BusinessException("顺序必须是 {$sortMin}-{$sortMax} 的整数");
            }
        }

        $color = trim((string)($payload['color'] ?? ($model?->item_color ?? '')));
        if (($config['color_required'] ?? false) === true && !preg_match('/^#[0-9a-f]{6}$/i', $color)) {
            throw new BusinessException('颜色标识必须是 #RRGGBB 格式');
        }

        $ext = $this->decodeExt($model?->ext ?? null);
        $ext = $this->mergeEditableExt($ext, $payload, $config);
        if (($config['with_audit'] ?? false) === true) {
            $ext['update_user'] = $username;
            if ($model === null) {
                $ext['create_user'] = $username;
            }
        }

        $now = DictItem::nowString();
        $data = [
            'item_label' => $name,
            'item_value' => $model?->item_value ?? $this->nextItemValue($typeId, $name),
            'item_color' => $color,
            'sort' => $sort,
            'ext' => json_encode($ext, JSON_UNESCAPED_UNICODE),
            'updated_at' => $now,
        ];

        if ($model === null) {
            $data['dict_type_id'] = $typeId;
            $data['status'] = 1;
            $data['created_at'] = $now;
            DictItem::queryScoped()->create($data);
            return;
        }

        $model->fill($data)->save();
    }

    public function delete(string $dictCode, array $ids, bool $allowEmpty = false): bool
    {
        $typeId = $this->dictTypeId($dictCode);
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0)));
        if ($typeId === null || $cleanIds === []) {
            return true;
        }

        $remainingCount = (int)DictItem::queryActive()
            ->where('dict_type_id', $typeId)
            ->whereNotIn('id', $cleanIds)
            ->count();
        if (!$allowEmpty && $remainingCount < 1) {
            return false;
        }

        $referenceMessage = $this->customerDictReferenceMessage($dictCode, $typeId, $cleanIds);
        if ($referenceMessage !== null) {
            throw new BusinessException($referenceMessage);
        }

        DictItem::queryScoped()
            ->where('dict_type_id', $typeId)
            ->whereIn('id', $cleanIds)
            ->update(['status' => 0, 'updated_at' => DictItem::nowString()]);
        return true;
    }

    private function customerDictReferenceMessage(string $dictCode, int $typeId, array $ids): ?string
    {
        $messages = [
            'CUSTOMER_SOURCE' => ['source_code', '客户来源已被客户引用，不能删除'],
            'FOLLOW_STATUS' => ['follow_status_code', '跟进进度已被客户引用，不能删除'],
            'COUNTRY' => ['country_code', '国家已被客户引用，不能删除'],
        ];

        $field = $messages[$dictCode][0] ?? null;
        if ($field === null && $dictCode !== 'FOLLOW_METHOD') {
            return null;
        }

        $values = DictItem::queryScoped()
            ->where('dict_type_id', $typeId)
            ->whereIn('id', $ids)
            ->pluck('item_value')
            ->map(static fn (mixed $value): string => (string)$value)
            ->filter(static fn (string $value): bool => $value !== '')
            ->values()
            ->all();
        if ($values === []) {
            return null;
        }

        if ($dictCode === 'FOLLOW_METHOD') {
            $query = CustomerFollowLog::query();
            TenantScope::apply($query);
            if ($query->whereIn('follow_method_code', $values)->exists()) {
                return '跟踪方式已被跟进记录引用，不能删除';
            }

            return null;
        }

        if (Customer::queryNotDeleted()->whereIn($field, $values)->exists()) {
            return $messages[$dictCode][1];
        }

        return null;
    }

    public function saveCustomProperty(string $dictCode, int $id, string $field, string $value): bool
    {
        $typeId = $this->dictTypeId($dictCode);
        if ($typeId === null || $id <= 0 || $field === '') {
            return false;
        }

        $model = DictItem::queryActive()
            ->where('dict_type_id', $typeId)
            ->where('id', $id)
            ->first();
        if ($model === null) {
            return false;
        }

        $ext = $this->decodeExt($model->ext ?? null);
        $ext[$field] = $value;
        $model->fill([
            'ext' => json_encode($ext, JSON_UNESCAPED_UNICODE),
            'updated_at' => DictItem::nowString(),
        ])->save();
        return true;
    }

    private function dictTypeId(string $dictCode): ?int
    {
        $row = DictType::queryScoped()->where('dict_code', $dictCode)->first(['id']);
        return $row === null ? null : (int)$row->id;
    }

    private function createDictType(string $dictCode, array $config): int
    {
        $now = DictType::nowString();
        $created = DictType::query()->create([
            'dict_code' => $dictCode,
            'dict_name' => (string)($config['title'] ?? $dictCode),
            'remark' => '',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return (int)$created->id;
    }

    private function applyFilters($query, array $filters, array $config): void
    {
        $name = trim((string)($filters['name'] ?? ''));
        if ($name !== '') {
            $query->where('item_label', 'like', "%{$name}%");
        }

        foreach ((array)($config['search_fields'] ?? []) as $field) {
            $value = trim((string)($filters[$field] ?? ''));
            if ($value === '') {
                continue;
            }
            $query->whereRaw(
                "JSON_UNQUOTE(JSON_EXTRACT(ext, '$.\"{$field}\"')) like ?",
                ["%{$value}%"]
            );
        }
    }

    private function resolveSortColumn(PaginationDTO $pageQuery, array $config): mixed
    {
        $sortKey = trim($pageQuery->sortBy ?? '');
        if ($sortKey === '') {
            $sortKey = (string)($config['default_sort']['column'] ?? '');
        }
        $sortMap = [
            'name' => 'item_label',
            'beizhu' => Db::raw("JSON_UNQUOTE(JSON_EXTRACT(ext, '$.beizhu'))"),
            'create_user' => Db::raw("JSON_UNQUOTE(JSON_EXTRACT(ext, '$.create_user'))"),
            'create_time' => 'created_at',
            'ename' => Db::raw("JSON_UNQUOTE(JSON_EXTRACT(ext, '$.ename'))"),
            'tel' => Db::raw("JSON_UNQUOTE(JSON_EXTRACT(ext, '$.tel'))"),
            'time' => Db::raw("JSON_UNQUOTE(JSON_EXTRACT(ext, '$.time'))"),
            'update_user' => Db::raw("JSON_UNQUOTE(JSON_EXTRACT(ext, '$.update_user'))"),
            'update_time' => 'updated_at',
            'sort' => 'sort',
            'color' => 'item_color',
        ];
        return $sortMap[$sortKey] ?? 'id';
    }

    private function mapRow(array $row, array $config): array
    {
        $ext = $this->decodeExt($row['ext'] ?? null);
        $dateTimeFormat = isset($config['datetime_format']) ? (string)$config['datetime_format'] : '';
        $item = [
            'id' => (int)$row['id'],
            'name' => (string)$row['item_label'],
            'update_time' => $this->formatDateTime($row['updated_at'] ?? '', $dateTimeFormat),
        ];

        foreach ((array)($config['fields'] ?? []) as $field) {
            if ($field === 'sort') {
                $item[$field] = (int)($row['sort'] ?? 0);
                continue;
            }
            if ($field === 'color') {
                $item[$field] = (string)($row['item_color'] ?? '');
                continue;
            }
            if ($field === 'ename') {
                $item[$field] = (string)($ext[$field] ?? ($row['item_value'] ?? ''));
                continue;
            }
            $item[$field] = (string)($ext[$field] ?? '');
        }

        if (($config['with_audit'] ?? false) === true) {
            $item['create_user'] = (string)($ext['create_user'] ?? '');
            $item['create_time'] = $this->formatDateTime($row['created_at'] ?? '', $dateTimeFormat);
            $item['update_user'] = (string)($ext['update_user'] ?? '');
        }

        return $item;
    }

    private function formatDateTime(mixed $value, string $format): string
    {
        $text = is_string($value) ? trim($value) : '';
        if ($text === '') {
            return '';
        }
        if ($format === '') {
            return $text;
        }

        try {
            $date = Carbon::parse($text);
            if ($format === 'customer_source_mixed') {
                return $date->year >= 2024 ? $date->format('Y-m-d H:i:s') : $date->format('Y/n/j G:i:s');
            }
            return $date->format($format);
        } catch (\Throwable) {
            return $text;
        }
    }

    private function decodeExt(mixed $ext): array
    {
        if (!is_string($ext) || $ext === '') {
            return [];
        }
        $data = json_decode($ext, true);
        return is_array($data) ? $data : [];
    }

    private function mergeEditableExt(array $ext, array $payload, array $config): array
    {
        foreach ((array)($config['fields'] ?? []) as $field) {
            if (in_array($field, ['sort', 'color'], true)) {
                continue;
            }
            if (!array_key_exists($field, $payload)) {
                continue;
            }
            $ext[$field] = trim((string)$payload[$field]);
        }
        return $ext;
    }

    private function nextItemValue(int $typeId, string $name): string
    {
        $base = strtoupper(trim(preg_replace('/[^A-Za-z0-9]+/', '_', $name) ?? ''));
        if ($base === '') {
            $base = 'ITEM';
        }

        $candidate = $base;
        $index = 1;
        while (DictItem::queryScoped()->where('dict_type_id', $typeId)->where('item_value', $candidate)->exists()) {
            $candidate = "{$base}_{$index}";
            $index++;
        }

        return $candidate;
    }
}
