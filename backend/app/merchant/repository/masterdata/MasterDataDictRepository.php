<?php

declare(strict_types=1);

namespace app\merchant\repository\masterdata;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\merchant\model\DictType;
use app\merchant\model\DictItem;
use app\merchant\model\Quotation;
use app\merchant\model\PayablePayment;
use app\merchant\model\ReceivablePayment;
use app\merchant\model\SalesOrder;
use app\merchant\model\SettlementAccount;
use app\merchant\model\ShippingOrder;
use app\merchant\model\ServiceProvider;
use app\merchant\support\TenantScope;

class MasterDataDictRepository
{
    public function page(string $dictCode, PaginationDTO $pageQuery, array $filters, array $config): array
    {
        $typeId = $this->dictTypeId($dictCode, []);
        if ($typeId === null) {
            return ['items' => [], 'total' => 0];
        }

        $query = DictItem::queryActive()->where('dict_type_id', $typeId);
        $this->applyFilters($query, $filters, $config);
        $total = (int)(clone $query)->count();

        $this->applySort($query, $pageQuery, $config);
        $rows = $query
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
        $typeId = $this->dictTypeId($dictCode, $config);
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
        $typeId = $this->dictTypeId($dictCode, $config);

        $id = (int)($payload['id'] ?? 0);
        $model = $id > 0
            ? DictItem::queryScoped()->where('dict_type_id', $typeId)->where('id', $id)->first()
            : null;
        if ($id > 0 && $model === null) {
            throw new BusinessException('字典项不存在或无权限');
        }

        $name = trim((string)($payload['name'] ?? ''));
        if ($name === '') {
            return;
        }

        $ext = $this->mergeEditableExt($this->decodeExt($model?->ext ?? null), $payload, $config);
        if (($config['with_audit'] ?? false) === true) {
            $ext['update_user'] = $username;
            if ($model === null) {
                $ext['create_user'] = $username;
            }
        }

        $sort = (int)($payload['sort'] ?? $payload['sortnumber'] ?? ($model?->sort ?? 0));
        $color = (string)($payload['color'] ?? ($model?->item_color ?? ''));
        $itemValue = $model?->item_value ?? $this->nextItemValue($typeId, $name);
        $now = DictItem::nowString();

        $data = [
            'item_label' => $name,
            'item_value' => $itemValue,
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

    public function delete(string $dictCode, array $ids): bool
    {
        $typeId = $this->dictTypeId($dictCode, []);
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        if ($typeId === null || $cleanIds === []) {
            return true;
        }

        $cleanIds = DictItem::queryActive()
            ->where('dict_type_id', $typeId)
            ->whereIn('id', $cleanIds)
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int)$id)
            ->all();
        if ($cleanIds === []) {
            return true;
        }

        if ($dictCode === 'CURRENCY' && $this->hasCurrencyReferences($typeId, $cleanIds)) {
            throw new BusinessException('币种已被结算账户、报价单或销售订单引用，不能删除');
        }
        if ($dictCode === 'SERVICE_PROVIDER_TYPE' && $this->hasServiceProviderTypeReferences($typeId, $cleanIds)) {
            throw new BusinessException('服务商类型已被服务商引用，不能删除');
        }
        if ($dictCode === 'LOADING_PORT' && $this->hasTradeDocumentReferences($typeId, $cleanIds, 'loading_port_code')) {
            throw new BusinessException('装运港口已被报价单、销售订单或出运单引用，不能删除');
        }
        if ($dictCode === 'DESTINATION_PORT' && $this->hasTradeDocumentReferences($typeId, $cleanIds, 'destination_port_code')) {
            throw new BusinessException('目的港口已被报价单、销售订单或出运单引用，不能删除');
        }
        if ($dictCode === 'RECEIPT_METHOD' && $this->hasTradeDocumentReferences($typeId, $cleanIds, 'receipt_method_code', false)) {
            throw new BusinessException('收汇方式已被报价单或销售订单引用，不能删除');
        }
        if ($dictCode === 'TRADE_TERM' && $this->hasTradeDocumentReferences($typeId, $cleanIds, 'trade_term_code', false)) {
            throw new BusinessException('价格条款已被报价单或销售订单引用，不能删除');
        }
        if ($dictCode === 'PAYMENT_TYPE' && $this->hasPaymentTypeReferences($typeId, $cleanIds)) {
            throw new BusinessException('付款类型已被销售付款记录引用，不能删除');
        }
        if ($dictCode === 'RECEIPT_TYPE' && $this->hasReceiptTypeReferences($typeId, $cleanIds)) {
            throw new BusinessException('收款类型已被销售收款记录引用，不能删除');
        }
        if ($dictCode === 'TRANSPORT_MODE' && $this->hasTransportModeReferences($typeId, $cleanIds)) {
            throw new BusinessException('运输方式已被销售订单或出运单引用，不能删除');
        }
        DictItem::queryActive()
            ->where('dict_type_id', $typeId)
            ->whereIn('id', $cleanIds)
            ->update(['status' => 0, 'updated_at' => DictItem::nowString()]);
        return true;
    }

    private function hasCurrencyReferences(int $typeId, array $ids): bool
    {
        $items = DictItem::queryScoped()
            ->where('dict_type_id', $typeId)
            ->whereIn('id', $ids)
            ->get(['id', 'item_label', 'item_value']);

        if ($items->isEmpty()) {
            return false;
        }

        $currencyIds = [];
        $currencyCodes = [];
        foreach ($items as $item) {
            $currencyIds[] = (string)$item->id;
            foreach ([$item->item_label, $item->item_value] as $value) {
                $value = trim((string)$value);
                if ($value !== '') {
                    $currencyCodes[] = $value;
                }
            }
        }
        $currencyCodes = array_values(array_unique($currencyCodes));

        if (Quotation::queryNotDeleted()->whereIn('currency_code', $currencyCodes)->exists()
            || SalesOrder::queryNotDeleted()->whereIn('currency_code', $currencyCodes)->exists()) {
            return true;
        }

        return SettlementAccount::queryNotDeleted()
            ->where(function ($query) use ($currencyIds, $currencyCodes): void {
                $query->whereIn('currency_code', $currencyCodes);
                foreach ($currencyIds as $currencyId) {
                    $query->orWhereRaw(
                        "JSON_UNQUOTE(JSON_EXTRACT(ext, '$.currency_id')) = ?",
                        [$currencyId]
                    );
                }
            })
            ->exists();
    }

    private function hasServiceProviderTypeReferences(int $typeId, array $ids): bool
    {
        $items = DictItem::queryScoped()
            ->where('dict_type_id', $typeId)
            ->whereIn('id', $ids)
            ->get(['id', 'item_value']);

        if ($items->isEmpty()) {
            return false;
        }

        $typeIds = [];
        $typeCodes = [];
        foreach ($items as $item) {
            $typeIds[] = (string)$item->id;
            $typeCodes[] = strtoupper(trim((string)$item->item_value));
        }

        return ServiceProvider::queryNotDeleted()
            ->where(function ($query) use ($typeIds, $typeCodes): void {
                $query->whereIn('type_code', $typeCodes);
                foreach ($typeIds as $typeId) {
                    $query->orWhereRaw(
                        "JSON_UNQUOTE(JSON_EXTRACT(ext, '$.fuwushang_type_id')) = ?",
                        [$typeId]
                    );
                }
            })
            ->exists();
    }

    private function hasTradeDocumentReferences(int $typeId, array $ids, string $field, bool $includeShipping = true): bool
    {
        $items = DictItem::queryScoped()
            ->where('dict_type_id', $typeId)
            ->whereIn('id', $ids)
            ->get(['item_label', 'item_value']);

        $values = [];
        foreach ($items as $item) {
            foreach ([$item->item_label, $item->item_value] as $value) {
                $value = trim((string)$value);
                if ($value !== '') {
                    $values[] = $value;
                }
            }
        }
        $values = array_values(array_unique($values));
        if ($values === []) {
            return false;
        }

        if (Quotation::queryNotDeleted()->whereIn($field, $values)->exists()
            || SalesOrder::queryNotDeleted()->whereIn($field, $values)->exists()) {
            return true;
        }

        return $includeShipping && ShippingOrder::queryNotDeleted()->whereIn($field, $values)->exists();
    }

    private function hasPaymentTypeReferences(int $typeId, array $ids): bool
    {
        $values = DictItem::queryScoped()
            ->where('dict_type_id', $typeId)
            ->whereIn('id', $ids)
            ->pluck('item_value')
            ->map(static fn ($value): string => trim((string)$value))
            ->filter(static fn (string $value): bool => $value !== '')
            ->unique()
            ->values()
            ->all();

        if ($values === []) {
            return false;
        }

        $payments = PayablePayment::query()->whereIn('payment_type_code', $values);
        TenantScope::apply($payments);
        return $payments->exists();
    }

    private function hasReceiptTypeReferences(int $typeId, array $ids): bool
    {
        $items = DictItem::queryScoped()
            ->where('dict_type_id', $typeId)
            ->whereIn('id', $ids)
            ->get(['item_label', 'item_value']);

        $values = [];
        foreach ($items as $item) {
            $label = trim((string)$item->item_label);
            foreach ([$label, $item->item_value, ...$this->legacyReceiptTypeValues($label)] as $value) {
                $value = trim((string)$value);
                if ($value !== '') {
                    $values[] = $value;
                }
            }
        }
        $values = array_values(array_unique($values));
        if ($values === []) {
            return false;
        }

        $payments = ReceivablePayment::query()->whereIn('receipt_type_code', $values);
        TenantScope::apply($payments);
        return $payments->exists();
    }

    private function legacyReceiptTypeValues(string $label): array
    {
        return match ($label) {
            '预付款' => ['ADVANCE', 'PREPAYMENT'],
            '正常付款' => ['NORMAL'],
            '尾款' => ['BALANCE'],
            '退税款' => ['REBATE', 'REFUND_TAX'],
            default => [],
        };
    }

    private function hasTransportModeReferences(int $typeId, array $ids): bool
    {
        $values = DictItem::queryScoped()
            ->where('dict_type_id', $typeId)
            ->whereIn('id', $ids)
            ->get(['item_label', 'item_value'])
            ->flatMap(static fn (DictItem $item): array => [
                trim((string)$item->item_label),
                trim((string)$item->item_value),
            ])
            ->filter(static fn (string $value): bool => $value !== '')
            ->unique()
            ->values()
            ->all();

        if ($values === []) {
            return false;
        }

        return SalesOrder::queryNotDeleted()->whereIn('transport_method_code', $values)->exists()
            || ShippingOrder::queryNotDeleted()->whereIn('transport_mode_code', $values)->exists();
    }

    public function setProperty(string $dictCode, int $id, string $field, string $value): bool
    {
        $typeId = $this->dictTypeId($dictCode, []);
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

    private function dictTypeId(string $dictCode, array $config): ?int
    {
        $row = DictType::queryScoped()->where('dict_code', $dictCode)->first(['id']);
        if ($row !== null) {
            return (int)$row->id;
        }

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

        foreach ((array)($config['dict_search_fields'] ?? []) as $field) {
            $value = trim((string)($filters[$field] ?? ''));
            if ($value === '') {
                continue;
            }
            if ($field === 'color') {
                $query->where('item_color', 'like', "%{$value}%");
                continue;
            }
            $query->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(ext, '$.\"{$field}\"')) like ?", ["%{$value}%"]);
        }
    }

    private function applySort($query, PaginationDTO $pageQuery, array $config): void
    {
        $sort = $this->sortDefinition($pageQuery, $config);
        $direction = $pageQuery->sortBy !== null && $pageQuery->sortBy !== ''
            ? $pageQuery->sortOrder
            : ($config['default_sort_order'] ?? 'desc');
        if ($sort['type'] === 'raw') {
            $query->orderByRaw($sort['value'] . ' ' . $direction);
            return;
        }
        $query->orderBy($sort['value'], $direction);
    }

    private function sortDefinition(PaginationDTO $pageQuery, array $config): array
    {
        $sortKey = trim($pageQuery->sortBy ?? '');
        if ($sortKey === '') {
            $sortKey = (string)($config['default_sort_key'] ?? '');
        }
        $map = [
            'id' => 'id',
            'name' => 'item_label',
            'sort' => 'sort',
            'color' => 'item_color',
            'create_time' => 'created_at',
            'update_time' => 'updated_at',
            'bianhao' => 'item_value',
        ];
        return match ($sortKey) {
            'ename', 'beizhu', 'create_user', 'update_user' => ['type' => 'raw', 'value' => $this->jsonSortExpression($sortKey)],
            default => ['type' => 'column', 'value' => $map[$sortKey] ?? 'id'],
        };
    }

    private function jsonSortExpression(string $field): string
    {
        return sprintf(
            "COALESCE(JSON_UNQUOTE(JSON_EXTRACT(ext, '$.\"%s\"')), '')",
            $field
        );
    }

    private function mapRow(array $row, array $config): array
    {
        $ext = $this->decodeExt($row['ext'] ?? null);
        $item = [
            'id' => (int)$row['id'],
            'name' => (string)$row['item_label'],
            'update_time' => $this->displayTimestamp($row, $ext, $config, 'updated_at', 'update_time_display'),
        ];

        if (($config['with_code'] ?? false) === true) {
            $item['bianhao'] = (string)($row['item_value'] ?? '');
        }

        foreach ((array)($config['dict_fields'] ?? []) as $field) {
            if ($field === 'sort') {
                $item[$field] = (int)($row['sort'] ?? 0);
                continue;
            }
            if ($field === 'color') {
                $item[$field] = (string)($row['item_color'] ?? '');
                continue;
            }
            if ($field === 'ename') {
                $fallbackAllowed = (bool)($config['ename_fallback_item_value'] ?? true);
                $fallback = $fallbackAllowed ? (string)($row['item_value'] ?? '') : '';
                $item[$field] = (string)($ext[$field] ?? $fallback);
                continue;
            }
            $item[$field] = (string)($ext[$field] ?? '');
        }

        if (($config['with_audit'] ?? false) === true) {
            $item['create_user'] = (string)($ext['create_user'] ?? '');
            $item['create_time'] = $this->displayTimestamp($row, $ext, $config, 'created_at', 'create_time_display');
            $item['update_user'] = (string)($ext['update_user'] ?? '');
        }

        return $item;
    }

    private function displayTimestamp(array $row, array $ext, array $config, string $column, string $displayKey): string
    {
        $display = trim((string)($ext[$displayKey] ?? ''));
        if ($display !== '') {
            return $display;
        }

        return $this->formatTimestamp($row[$column] ?? null, $config);
    }

    private function formatTimestamp(mixed $value, array $config): string
    {
        $text = (string)($value ?? '');
        $format = (string)($config['datetime_format'] ?? '');
        if ($text === '' || $format === '') {
            return $text;
        }

        $timestamp = strtotime($text);
        if ($timestamp === false) {
            return $text;
        }

        return date($format, $timestamp);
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
        foreach ((array)($config['dict_fields'] ?? []) as $field) {
            if (in_array($field, ['sort', 'color', 'bianhao'], true)) {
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
