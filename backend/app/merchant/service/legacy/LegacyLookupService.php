<?php

declare(strict_types=1);

namespace app\merchant\service\legacy;

use app\merchant\repository\support\TenantScopeFilter;
use app\merchant\service\system\seeder\MasterDataLegacyParityData;
use app\merchant\support\legacy\LegacySceneHeaderHints;
use support\Db;

class LegacyLookupService
{
    public function resolve(string $type, array $ids, array $options = []): array
    {
        $type = strtolower(trim($type));
        if ($type === '') {
            return [];
        }

        return match ($type) {
            'user' => $this->resolveUser($this->normalizeNumericIds($ids)),
            'customer' => $this->resolveSimple('customers', 'id', ['name_zh', 'customer_no'], $this->normalizeNumericIds($ids)),
            'supplier' => $this->resolveSimple('suppliers', 'id', ['name', 'supplier_no'], $this->normalizeNumericIds($ids)),
            'product' => $this->resolveSimple('products', 'id', ['name_zh', 'product_no'], $this->normalizeNumericIds($ids)),
            'warehouse' => $this->resolveSimple('warehouses', 'id', ['name', 'warehouse_no'], $this->normalizeNumericIds($ids)),
            'sales_order' => $this->resolveSimple('sales_orders', 'id', ['sales_no'], $this->normalizeNumericIds($ids)),
            'purchase_order' => $this->resolveSimple('purchase_orders', 'id', ['purchase_no'], $this->normalizeNumericIds($ids)),
            'shipping_order' => $this->resolveSimple('shipping_orders', 'id', ['shipping_no'], $this->normalizeNumericIds($ids)),
            'payable' => $this->resolveSimple('payables', 'id', ['payable_no'], $this->normalizeNumericIds($ids)),
            'receivable' => $this->resolveSimple('receivables', 'id', ['receivable_no'], $this->normalizeNumericIds($ids)),
            'customer_category' => $this->resolveSimple('customer_categories', 'id', ['name'], $this->normalizeNumericIds($ids)),
            'product_category' => $this->resolveSimple('product_categories', 'id', ['name'], $this->normalizeNumericIds($ids)),
            'service_provider' => $this->resolveSimple('service_providers', 'id', ['name'], $this->normalizeNumericIds($ids)),
            'service_provider_type' => $this->resolveSimple('service_provider_types', 'id', ['name'], $this->normalizeNumericIds($ids)),
            'settlement_account' => $this->resolveSimple('settlement_accounts', 'id', ['account_name', 'account_no'], $this->normalizeNumericIds($ids)),
            'department' => $this->resolveSimple('departments', 'id', ['name'], $this->normalizeNumericIds($ids)),
            'role' => $this->resolveSimple('roles', 'id', ['name'], $this->normalizeNumericIds($ids)),
            'dict' => $this->resolveDict($this->normalizeCodes($ids), (string)($options['dict_code'] ?? '')),
            'dict_id' => $this->resolveDictById($this->normalizeNumericIds($ids), (string)($options['dict_code'] ?? '')),
            default => [],
        };
    }

    public function headerHints(string $scene): array
    {
        return LegacySceneHeaderHints::forScene($scene);
    }

    private function normalizeNumericIds(array $ids): array
    {
        $result = [];
        foreach ($ids as $id) {
            $value = (int)$id;
            if ($value > 0) {
                $result[] = $value;
            }
        }
        return array_values(array_unique($result));
    }

    private function normalizeCodes(array $ids): array
    {
        $result = [];
        foreach ($ids as $id) {
            $value = trim((string)$id);
            if ($value !== '') {
                $result[] = $value;
            }
        }
        return array_values(array_unique($result));
    }

    private function resolveUser(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $query = Db::table('users')
            ->whereIn('id', $ids);
        TenantScopeFilter::apply($query);
        $rows = $query
            ->select(['id', 'nickname', 'username'])
            ->get()
            ->toArray();
        $result = [];
        foreach ($rows as $row) {
            $item = (array)$row;
            $id = (int)($item['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $nickname = trim((string)($item['nickname'] ?? ''));
            $username = trim((string)($item['username'] ?? ''));
            $label = $nickname !== '' ? $nickname : $username;
            $result[(string)$id] = $label !== '' ? $label : (string)$id;
        }
        return $result;
    }

    private function resolveSimple(string $table, string $idColumn, array $labelColumns, array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $query = Db::table($table)
            ->whereIn($idColumn, $ids);
        TenantScopeFilter::apply($query);
        $rows = $query
            ->select(array_merge([$idColumn], $labelColumns))
            ->get()
            ->toArray();

        $result = [];
        foreach ($rows as $row) {
            $item = (array)$row;
            $id = (int)($item[$idColumn] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $label = $this->composeLabel($item, $labelColumns, (string)$id);
            $result[(string)$id] = $label;
        }
        return $result;
    }

    private function resolveDict(array $values, string $dictCode): array
    {
        $dictCode = trim($dictCode);
        if ($values === [] || $dictCode === '') {
            return [];
        }
        $lookupValues = $this->expandDictValues($values, $dictCode);
        $query = Db::table('dict_items as di')
            ->join('dict_types as dt', 'dt.id', '=', 'di.dict_type_id')
            ->where('dt.dict_code', $dictCode)
            ->whereIn('di.item_value', $lookupValues);
        TenantScopeFilter::apply($query, 'di.tenant_id');
        TenantScopeFilter::apply($query, 'dt.tenant_id');
        $rows = $query
            ->select(['di.item_value', 'di.item_label'])
            ->get()
            ->toArray();

        $result = [];
        foreach ($rows as $row) {
            $item = (array)$row;
            $code = trim((string)($item['item_value'] ?? ''));
            $label = trim((string)($item['item_label'] ?? ''));
            if ($code === '') {
                continue;
            }
            $result[$code] = $label !== '' ? $label : $code;
        }
        foreach ($lookupValues as $value) {
            if (isset($result[$value])) {
                continue;
            }
            $fallback = $this->parityDictLabel($dictCode, $value);
            if ($fallback !== null) {
                $result[$value] = $fallback;
            }
        }
        if ($dictCode === 'CURRENCY') {
            if (isset($result['RMB']) && !isset($result['CNY'])) {
                $result['CNY'] = $result['RMB'];
            }
            if (isset($result['CNY']) && !isset($result['RMB'])) {
                $result['RMB'] = $result['CNY'];
            }
        }
        return $result;
    }

    private function parityDictLabel(string $dictCode, string $value): ?string
    {
        $needle = trim($value);
        if ($needle === '') {
            return null;
        }

        foreach (MasterDataLegacyParityData::dictConfigs() as $config) {
            if (trim((string)($config['dict_code'] ?? '')) !== $dictCode) {
                continue;
            }
            foreach ((array)($config['rows'] ?? []) as $row) {
                $code = trim((string)($row['value'] ?? ''));
                if ($code !== $needle) {
                    continue;
                }
                $label = trim((string)($row['label'] ?? ''));
                return $label !== '' ? $label : $code;
            }
        }

        return null;
    }

    private function expandDictValues(array $values, string $dictCode): array
    {
        if ($dictCode !== 'CURRENCY') {
            return $values;
        }
        $expanded = $values;
        if (in_array('CNY', $values, true) && !in_array('RMB', $expanded, true)) {
            $expanded[] = 'RMB';
        }
        if (in_array('RMB', $values, true) && !in_array('CNY', $expanded, true)) {
            $expanded[] = 'CNY';
        }
        return $expanded;
    }

    private function resolveDictById(array $ids, string $dictCode): array
    {
        $dictCode = trim($dictCode);
        if ($ids === [] || $dictCode === '') {
            return [];
        }
        $query = Db::table('dict_items as di')
            ->join('dict_types as dt', 'dt.id', '=', 'di.dict_type_id')
            ->where('dt.dict_code', $dictCode)
            ->whereIn('di.id', $ids);
        TenantScopeFilter::apply($query, 'di.tenant_id');
        TenantScopeFilter::apply($query, 'dt.tenant_id');
        $rows = $query
            ->select(['di.id', 'di.item_label'])
            ->get()
            ->toArray();
        $result = [];
        foreach ($rows as $row) {
            $item = (array)$row;
            $id = (int)($item['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $label = trim((string)($item['item_label'] ?? ''));
            $result[(string)$id] = $label !== '' ? $label : (string)$id;
        }
        return $result;
    }

    private function composeLabel(array $item, array $columns, string $fallback): string
    {
        foreach ($columns as $column) {
            $value = trim((string)($item[$column] ?? ''));
            if ($value !== '') {
                return $value;
            }
        }
        return $fallback;
    }
}
