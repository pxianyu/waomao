<?php

declare(strict_types=1);

namespace app\merchant\repository\masterdata;

use app\exception\BusinessException;
use app\dto\PaginationDTO;
use app\merchant\model\SettlementAccount;
use app\merchant\model\PayablePayment;
use app\merchant\model\ReceivablePayment;
use app\merchant\repository\support\TenantScopeFilter;
use app\merchant\model\DictItem;

class SettlementAccountRepository
{
    public function page(PaginationDTO $pageQuery, array $filters): array
    {
        $query = SettlementAccount::queryNotDeleted();
        $this->applyFilters($query, $filters);
        $total = (int)(clone $query)->count();

        $this->applySort($query, $pageQuery);
        $rows = $query
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get(['id', 'account_no', 'account_name', 'bank_name', 'currency_code', 'created_at', 'updated_at', 'ext'])
            ->toArray();

        $maps = $this->currencyMaps();
        $items = [];
        foreach ($rows as $row) {
            $items[] = $this->mapListRow($row, $maps);
        }

        return ['items' => $items, 'total' => $total];
    }

    public function find(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $query = SettlementAccount::queryNotDeleted()->where('id', $id);
        $model = $query->first();
        if ($model === null) {
            return null;
        }

        $row = $model->toArray();
        $ext = $this->decodeExt($row['ext'] ?? null);
        $maps = $this->currencyMaps();

        return [
            'id' => (int)$row['id'],
            'name' => (string)($row['account_name'] ?? ''),
            'zhanghu' => (string)($row['account_no'] ?? ''),
            'yw_zbase_bizhong_id' => $this->resolveCurrencyId((string)($row['currency_code'] ?? ''), $ext, $maps),
            'bankname' => (string)($row['bank_name'] ?? ''),
            'wangdian' => (string)($ext['wangdian'] ?? ''),
            'swiftcode' => (string)($ext['swiftcode'] ?? ''),
            'address' => (string)($ext['address'] ?? ''),
            'moren_flg' => (string)($ext['moren_flg'] ?? '否'),
            'beizhu' => (string)($ext['beizhu'] ?? ''),
        ];
    }

    public function save(array $payload, string $username): void
    {
        $name = trim((string)($payload['name'] ?? ''));
        if ($name === '') {
            return;
        }

        $id = (int)($payload['id'] ?? 0);
        $query = SettlementAccount::queryNotDeleted()->where('id', $id);
        $model = $id > 0 ? $query->first() : null;
        $maps = $this->currencyMaps();
        $ext = $this->mergeExt($this->decodeExt($model?->ext ?? null), $payload, $username, $model === null);
        $currencyCode = $this->resolveCurrencyCode((string)($payload['yw_zbase_bizhong_id'] ?? ''), $maps, (string)($model?->currency_code ?? ''));

        if (($ext['moren_flg'] ?? '否') === '是') {
            $this->clearOtherDefaultAccounts($id);
        }

        $now = SettlementAccount::nowString();
        $data = [
            'account_name' => $name,
            'account_no' => trim((string)($payload['zhanghu'] ?? ($model?->account_no ?? ''))),
            'bank_name' => trim((string)($payload['bankname'] ?? ($model?->bank_name ?? ''))),
            'currency_code' => $currencyCode,
            'ext' => json_encode($ext, JSON_UNESCAPED_UNICODE),
            'updated_at' => $now,
        ];

        if ($model === null) {
            $data['account_no'] = $data['account_no'] === '' ? 'BANK_' . date('YmdHis') : $data['account_no'];
            $data['status'] = 1;
            $data['created_at'] = $now;
            $created = SettlementAccount::query()->create(TenantScopeFilter::fill($data));
            $this->ensureCode((int)$created->id);
            return;
        }

        $model->fill($data)->save();
    }

    private function clearOtherDefaultAccounts(int $exceptId): void
    {
        $query = SettlementAccount::queryNotDeleted();
        if ($exceptId > 0) {
            $query->where('id', '<>', $exceptId);
        }

        foreach ($query->get(['id', 'ext']) as $model) {
            $ext = $this->decodeExt($model->ext ?? null);
            if (($ext['moren_flg'] ?? '否') !== '是') {
                continue;
            }

            $ext['moren_flg'] = '否';
            $model->fill([
                'ext' => json_encode($ext, JSON_UNESCAPED_UNICODE),
                'updated_at' => SettlementAccount::nowString(),
            ])->save();
        }
    }

    public function delete(array $ids): bool
    {
        $cleanIds = $this->cleanIds($ids);
        if ($cleanIds === []) {
            return true;
        }

        $receivablePayments = ReceivablePayment::query()->whereIn('settlement_account_id', $cleanIds);
        TenantScopeFilter::apply($receivablePayments);
        $payablePayments = PayablePayment::query()->whereIn('settlement_account_id', $cleanIds);
        TenantScopeFilter::apply($payablePayments);
        if ($receivablePayments->exists() || $payablePayments->exists()) {
            throw new BusinessException('结算账户已被收付款记录引用，不能删除');
        }

        $now = SettlementAccount::nowString();
        $deleteQuery = SettlementAccount::query()->whereIn('id', $cleanIds);
        TenantScopeFilter::apply($deleteQuery);
        $deleteQuery->update(['deleted_at' => $now, 'updated_at' => $now]);
        return true;
    }

    public function setProperty(int $id, string $field, string $value): bool
    {
        if ($id <= 0 || $field === '') {
            return false;
        }
        $query = SettlementAccount::queryNotDeleted()->where('id', $id);
        $model = $query->first();
        if ($model === null) {
            return false;
        }
        $ext = $this->decodeExt($model->ext ?? null);
        $ext[$field] = $value;
        $model->fill(['ext' => json_encode($ext, JSON_UNESCAPED_UNICODE), 'updated_at' => SettlementAccount::nowString()])->save();
        return true;
    }

    public function currencyOptions(): array
    {
        return $this->currencyMaps()['options'];
    }

    private function applyFilters($query, array $filters): void
    {
        $name = trim((string)($filters['name'] ?? ''));
        $accountNo = trim((string)($filters['zhanghu'] ?? ''));
        $bankName = trim((string)($filters['bankname'] ?? ''));
        $currencyId = trim((string)($filters['yw_zbase_bizhong_id'] ?? ''));
        $branch = trim((string)($filters['wangdian'] ?? ''));
        $swiftCode = trim((string)($filters['swiftcode'] ?? ''));
        $address = trim((string)($filters['address'] ?? ''));
        $isDefault = trim((string)($filters['moren_flg'] ?? ''));
        $remark = trim((string)($filters['beizhu'] ?? ''));
        if ($name !== '') {
            $query->where('account_name', 'like', "%{$name}%");
        }
        if ($accountNo !== '') {
            $query->where('account_no', 'like', "%{$accountNo}%");
        }
        if ($bankName !== '') {
            $query->where('bank_name', 'like', "%{$bankName}%");
        }
        if ($currencyId !== '') {
            $currencyCode = $this->resolveCurrencyCode($currencyId, $this->currencyMaps(), '');
            $query->where('currency_code', $currencyCode);
        }
        $this->applyJsonLikeFilter($query, 'wangdian', $branch);
        $this->applyJsonLikeFilter($query, 'swiftcode', $swiftCode);
        $this->applyJsonLikeFilter($query, 'address', $address);
        $this->applyJsonLikeFilter($query, 'beizhu', $remark);
        if ($isDefault !== '') {
            $query->whereRaw($this->jsonSortExpression('moren_flg') . ' = ?', [$isDefault]);
        }
    }

    private function applySort($query, PaginationDTO $pageQuery): void
    {
        $sort = $this->sortDefinition($pageQuery);
        $direction = ($pageQuery->sortBy === null || $pageQuery->sortBy === '') ? 'asc' : $pageQuery->sortOrder;
        if ($sort['type'] === 'raw') {
            $query->orderByRaw($sort['value'] . ' ' . $direction);
            return;
        }
        $query->orderBy($sort['value'], $direction);
    }

    private function sortDefinition(PaginationDTO $pageQuery): array
    {
        $sortKey = $pageQuery->sortBy ?? '';
        $map = [
            'name' => 'account_name',
            'zhanghu' => 'account_no',
            'yw_zbase_bizhong_id' => 'currency_code',
            'bankname' => 'bank_name',
            'create_time' => 'created_at',
            'update_time' => 'updated_at',
        ];
        return match ($sortKey) {
            'moren_flg' => ['type' => 'raw', 'value' => $this->yesNoSortExpression('moren_flg')],
            'wangdian', 'swiftcode', 'address', 'beizhu', 'update_user' => ['type' => 'raw', 'value' => $this->jsonSortExpression($sortKey)],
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

    private function applyJsonLikeFilter($query, string $field, string $value): void
    {
        if ($value === '') {
            return;
        }

        $query->whereRaw($this->jsonSortExpression($field) . ' like ?', ['%' . $value . '%']);
    }

    private function yesNoSortExpression(string $field): string
    {
        return sprintf(
            "CASE WHEN COALESCE(JSON_UNQUOTE(JSON_EXTRACT(ext, '$.\"%s\"')), '否') = '是' THEN 1 ELSE 0 END",
            $field
        );
    }

    private function mapListRow(array $row, array $maps): array
    {
        $ext = $this->decodeExt($row['ext'] ?? null);
        return [
            'id' => (int)$row['id'],
            'create_time' => $this->formatDisplayTime($row['created_at'] ?? null),
            'update_time' => $this->formatDisplayTime($row['updated_at'] ?? null),
            'create_user' => (string)($ext['create_user'] ?? ''),
            'update_user' => (string)($ext['update_user'] ?? ''),
            'bianhao' => (string)($ext['bianhao'] ?? ('BANK' . $row['id'])),
            'name' => (string)($row['account_name'] ?? ''),
            'zhanghu' => (string)($row['account_no'] ?? ''),
            'yw_zbase_bizhong_id' => $this->resolveCurrencyLabel((string)($row['currency_code'] ?? ''), $ext, $maps),
            'bankname' => (string)($row['bank_name'] ?? ''),
            'wangdian' => (string)($ext['wangdian'] ?? ''),
            'swiftcode' => (string)($ext['swiftcode'] ?? ''),
            'address' => (string)($ext['address'] ?? ''),
            'moren_flg' => (string)($ext['moren_flg'] ?? '否'),
            'beizhu' => (string)($ext['beizhu'] ?? ''),
        ];
    }

    private function mergeExt(array $ext, array $payload, string $username, bool $isCreate): array
    {
        $keys = ['wangdian', 'swiftcode', 'address', 'moren_flg', 'beizhu'];
        foreach ($keys as $key) {
            if (array_key_exists($key, $payload)) {
                $ext[$key] = trim((string)$payload[$key]);
            }
        }
        if (array_key_exists('yw_zbase_bizhong_id', $payload)) {
            $ext['currency_id'] = trim((string)$payload['yw_zbase_bizhong_id']);
        }
        $ext['update_user'] = $username;
        if ($isCreate) {
            $ext['create_user'] = $username;
        }
        return $ext;
    }

    private function ensureCode(int $id): void
    {
        $query = SettlementAccount::query()->where('id', $id);
        TenantScopeFilter::apply($query);
        $model = $query->first();
        if ($model === null) {
            return;
        }
        $ext = $this->decodeExt($model->ext ?? null);
        if (($ext['bianhao'] ?? '') !== '') {
            return;
        }
        $ext['bianhao'] = 'BANK' . $id;
        $model->fill(['ext' => json_encode($ext, JSON_UNESCAPED_UNICODE), 'updated_at' => SettlementAccount::nowString()])->save();
    }

    private function resolveCurrencyCode(string $input, array $maps, string $fallback): string
    {
        if (isset($maps['id_to_code'][$input])) {
            return (string)$maps['id_to_code'][$input];
        }
        if (isset($maps['label_to_code'][$input])) {
            return (string)$maps['label_to_code'][$input];
        }
        if (isset($maps['code_to_label'][$input])) {
            return $input;
        }
        return $fallback !== '' ? $fallback : 'CNY';
    }

    private function resolveCurrencyLabel(string $currencyCode, array $ext, array $maps): string
    {
        $id = (string)($ext['currency_id'] ?? '');
        if ($id !== '' && isset($maps['id_to_label'][$id])) {
            return (string)$maps['id_to_label'][$id];
        }
        return (string)($maps['code_to_label'][$currencyCode] ?? $currencyCode);
    }

    private function resolveCurrencyId(string $currencyCode, array $ext, array $maps): string
    {
        $id = (string)($ext['currency_id'] ?? '');
        if ($id !== '') {
            return $id;
        }
        return (string)($maps['code_to_id'][$currencyCode] ?? '');
    }

    private function currencyMaps(): array
    {
        $rows = $this->dictItemsByCode('CURRENCY');
        $maps = ['options' => [], 'id_to_label' => [], 'id_to_code' => [], 'code_to_label' => [], 'code_to_id' => [], 'label_to_code' => []];
        foreach ($rows as $row) {
            $id = (string)$row['id'];
            $label = (string)$row['item_label'];
            $code = (string)$row['item_value'];
            $maps['options'][] = ['value' => $id, 'label' => $label];
            $maps['id_to_label'][$id] = $label;
            $maps['id_to_code'][$id] = $code;
            $maps['code_to_label'][$code] = $label;
            $maps['code_to_id'][$code] = $id;
            $maps['label_to_code'][$label] = $code;
        }

        if (isset($maps['code_to_label']['RMB'])) {
            $maps['code_to_label']['CNY'] = $maps['code_to_label']['RMB'];
            $maps['code_to_id']['CNY'] = $maps['code_to_id']['RMB'];
        }
        if (isset($maps['code_to_label']['CNY'])) {
            $maps['code_to_label']['RMB'] = $maps['code_to_label']['CNY'];
            $maps['code_to_id']['RMB'] = $maps['code_to_id']['CNY'];
        }

        return $maps;
    }

    private function dictItemsByCode(string $dictCode): array
    {
        return DictItem::query()
            ->from('dict_items as di')
            ->join('dict_types as dt', 'dt.id', '=', 'di.dict_type_id')
            ->where('dt.dict_code', $dictCode)
            ->where('di.status', 1)
            ->orderBy('di.sort')
            ->orderBy('di.id')
            ->get(['di.id', 'di.item_label', 'di.item_value'])
            ->toArray();
    }

    private function cleanIds(array $ids): array
    {
        return array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
    }

    private function decodeExt(mixed $ext): array
    {
        if (!is_string($ext) || $ext === '') {
            return [];
        }
        $data = json_decode($ext, true);
        return is_array($data) ? $data : [];
    }

    private function formatDisplayTime(mixed $value): string
    {
        $text = trim((string)($value ?? ''));
        if ($text === '') {
            return '';
        }

        $timestamp = strtotime($text);
        if ($timestamp === false) {
            return $text;
        }

        return date('Y/n/j H:i:s', $timestamp);
    }
}
