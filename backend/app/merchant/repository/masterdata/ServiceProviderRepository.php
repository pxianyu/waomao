<?php

declare(strict_types=1);

namespace app\merchant\repository\masterdata;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\merchant\model\SampleOrder;
use app\merchant\model\ServiceProvider;
use app\merchant\model\ShippingOrder;
use app\merchant\repository\support\TenantScopeFilter;
use app\merchant\model\DictItem;

class ServiceProviderRepository
{
    /** 服务商类型值及其对应的查询编码。 */
    private const array TYPE_CODE_ALIASES = [
        'FREIGHT' => 'FORWARDER',
    ];

    /** 服务商列表可直接参与排序的数据库列。 */
    private const array DIRECT_SORT_COLUMNS = [
        'fuwushang_type_id' => 'type_code',
        'name' => 'name',
        'lianxiren' => 'contact_name',
        'tel' => 'phone',
        'address' => 'address',
        'beizhu' => 'remark',
        'create_time' => 'created_at',
        'update_time' => 'updated_at',
    ];

    /** 服务商列表排序键对应的扩展字段路径。 */
    private const array JSON_SORT_COLUMNS = [
        'website' => '$.website',
        'youbian' => '$.youbian',
        'fax' => '$.fax',
    ];

    public function page(PaginationDTO $pageQuery, array $filters): array
    {
        $query = ServiceProvider::queryNotDeleted();
        $this->applyFilters($query, $filters);
        $total = (int)(clone $query)->count();

        $this->applySorting($query, $pageQuery);

        $rows = $query
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get(['id', 'name', 'type_code', 'contact_name', 'phone', 'address', 'remark', 'created_at', 'updated_at', 'ext'])
            ->toArray();

        $maps = $this->typeMaps();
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
        $query = ServiceProvider::queryNotDeleted()->where('id', $id);
        $model = $query->first();
        if ($model === null) {
            return null;
        }

        $row = $model->toArray();
        $ext = $this->decodeExt($row['ext'] ?? null);
        $maps = $this->typeMaps();
        $typeId = (string)($ext['fuwushang_type_id'] ?? ($maps['code_to_id'][$this->normalizeTypeCode((string)($row['type_code'] ?? ''))] ?? ''));

        $data = [
            'id' => (int)$row['id'],
            'fuwushang_type_id' => $typeId,
            'name' => (string)($row['name'] ?? ''),
            'lianxiren' => (string)($row['contact_name'] ?? ''),
            'other2' => (string)($ext['other2'] ?? ''),
            'other3' => (string)($ext['other3'] ?? ''),
            'tel' => (string)($row['phone'] ?? ''),
            'website' => (string)($ext['website'] ?? ''),
            'youbian' => (string)($ext['youbian'] ?? ''),
            'fax' => (string)($ext['fax'] ?? ''),
            'address' => (string)($row['address'] ?? ''),
            'beizhu' => (string)($row['remark'] ?? ''),
        ];
        for ($i = 1; $i <= 10; $i++) {
            $key = 'shuxing' . $i;
            $data[$key] = (string)($ext[$key] ?? '');
        }
        return $data;
    }

    public function save(array $payload, string $username): void
    {
        $name = trim((string)($payload['name'] ?? ''));
        if ($name === '') {
            return;
        }

        $id = (int)($payload['id'] ?? 0);
        $query = ServiceProvider::queryNotDeleted()->where('id', $id);
        $model = $id > 0 ? $query->first() : null;
        $maps = $this->typeMaps();
        $ext = $this->mergeExt($this->decodeExt($model?->ext ?? null), $payload, $username, $model === null);
        $typeId = trim((string)($payload['fuwushang_type_id'] ?? ''));
        $typeCode = $this->normalizeTypeCode((string)($maps['id_to_code'][$typeId] ?? ($model?->type_code ?? '')));

        $now = ServiceProvider::nowString();
        $data = [
            'name' => $name,
            'type_code' => $typeCode === '' ? null : $typeCode,
            'contact_name' => trim((string)($payload['lianxiren'] ?? ($model?->contact_name ?? ''))),
            'phone' => trim((string)($payload['tel'] ?? ($model?->phone ?? ''))),
            'address' => trim((string)($payload['address'] ?? ($model?->address ?? ''))),
            'remark' => trim((string)($payload['beizhu'] ?? ($model?->remark ?? ''))),
            'status' => 1,
            'ext' => json_encode($ext, JSON_UNESCAPED_UNICODE),
            'updated_at' => $now,
        ];

        if ($model === null) {
            $data['created_at'] = $now;
            $created = ServiceProvider::query()->create(TenantScopeFilter::fill($data));
            $this->ensureCode((int)$created->id);
            return;
        }

        $model->fill($data)->save();
    }

    public function delete(array $ids): bool
    {
        $cleanIds = $this->cleanIds($ids);
        if ($cleanIds === []) {
            return true;
        }

        $sampleOrders = SampleOrder::query()->whereIn('service_provider_id', $cleanIds);
        TenantScopeFilter::apply($sampleOrders);
        $shippingOrders = ShippingOrder::query()->whereIn('service_provider_id', $cleanIds);
        TenantScopeFilter::apply($shippingOrders);
        if ($sampleOrders->exists() || $shippingOrders->exists()) {
            throw new BusinessException('服务商已被寄样单或出运单引用，不能删除');
        }

        $remainingQuery = ServiceProvider::queryNotDeleted()->whereNotIn('id', $cleanIds);
        $remaining = (int)$remainingQuery->count();
        if ($remaining < 1) {
            return false;
        }

        $now = ServiceProvider::nowString();
        $deleteQuery = ServiceProvider::query()->whereIn('id', $cleanIds);
        TenantScopeFilter::apply($deleteQuery);
        $deleteQuery->update(['deleted_at' => $now, 'updated_at' => $now]);
        return true;
    }

    public function setProperty(int $id, string $field, string $value): bool
    {
        if ($id <= 0 || $field === '') {
            return false;
        }
        $query = ServiceProvider::queryNotDeleted()->where('id', $id);
        $model = $query->first();
        if ($model === null) {
            return false;
        }
        $ext = $this->decodeExt($model->ext ?? null);
        $ext[$field] = $value;
        $model->fill(['ext' => json_encode($ext, JSON_UNESCAPED_UNICODE), 'updated_at' => ServiceProvider::nowString()])->save();
        return true;
    }

    public function typeOptions(): array
    {
        return $this->typeMaps()['options'];
    }

    private function applyFilters($query, array $filters): void
    {
        $typeId = trim((string)($filters['fuwushang_type_id'] ?? ''));
        $name = trim((string)($filters['name'] ?? ''));
        $contact = trim((string)($filters['lianxiren'] ?? ''));
        $tel = trim((string)($filters['tel'] ?? ''));
        $website = trim((string)($filters['website'] ?? ''));
        $bankName = trim((string)($filters['other2'] ?? ''));
        $bankAccount = trim((string)($filters['other3'] ?? ''));
        $zipCode = trim((string)($filters['youbian'] ?? ''));
        $fax = trim((string)($filters['fax'] ?? ''));
        $address = trim((string)($filters['address'] ?? ''));
        $remark = trim((string)($filters['beizhu'] ?? ''));
        if ($typeId !== '') {
            $typeCode = $this->normalizeTypeCode((string)($this->typeMaps()['id_to_code'][$typeId] ?? ''));
            if ($typeCode !== '') {
                $query->whereIn('type_code', $this->acceptedTypeCodes($typeCode));
            }
        }
        if ($name !== '') {
            $query->where('name', 'like', "%{$name}%");
        }
        if ($contact !== '') {
            $query->where('contact_name', 'like', "%{$contact}%");
        }
        if ($tel !== '') {
            $query->where('phone', 'like', "%{$tel}%");
        }
        if ($address !== '') {
            $query->where('address', 'like', "%{$address}%");
        }
        if ($remark !== '') {
            $query->where('remark', 'like', "%{$remark}%");
        }
        $this->applyJsonLikeFilter($query, 'website', $website);
        $this->applyJsonLikeFilter($query, 'other2', $bankName);
        $this->applyJsonLikeFilter($query, 'other3', $bankAccount);
        $this->applyJsonLikeFilter($query, 'youbian', $zipCode);
        $this->applyJsonLikeFilter($query, 'fax', $fax);
    }

    private function applySorting($query, PaginationDTO $pageQuery): void
    {
        $sortKey = $pageQuery->sortBy ?? '';
        $sortOrder = $pageQuery->sortOrder;

        if (isset(self::DIRECT_SORT_COLUMNS[$sortKey])) {
            $query->orderBy(self::DIRECT_SORT_COLUMNS[$sortKey], $sortOrder);
            return;
        }

        if (isset(self::JSON_SORT_COLUMNS[$sortKey])) {
            $path = self::JSON_SORT_COLUMNS[$sortKey];
            $query->orderByRaw("JSON_UNQUOTE(JSON_EXTRACT(ext, '{$path}')) {$sortOrder}");
            return;
        }

        $query->orderBy('id', 'desc');
    }

    private function applyJsonLikeFilter($query, string $field, string $value): void
    {
        if ($value === '') {
            return;
        }

        $query->whereRaw("COALESCE(JSON_UNQUOTE(JSON_EXTRACT(ext, '$.\"{$field}\"')), '') like ?", ['%' . $value . '%']);
    }

    private function mapListRow(array $row, array $maps): array
    {
        $ext = $this->decodeExt($row['ext'] ?? null);
        $typeCode = $this->normalizeTypeCode((string)($row['type_code'] ?? ''));
        $item = [
            'id' => (int)$row['id'],
            'create_time' => (string)($row['created_at'] ?? ''),
            'update_time' => (string)($row['updated_at'] ?? ''),
            'create_user' => (string)($ext['create_user'] ?? ''),
            'update_user' => (string)($ext['update_user'] ?? ''),
            'bianhao' => (string)($ext['bianhao'] ?? ('FWS' . $row['id'])),
            'fuwushang_type_id' => (string)($maps['code_to_label'][$typeCode] ?? ''),
            'name' => (string)($row['name'] ?? ''),
            'lianxiren' => (string)($row['contact_name'] ?? ''),
            'tel' => (string)($row['phone'] ?? ''),
            'website' => (string)($ext['website'] ?? ''),
            'youbian' => (string)($ext['youbian'] ?? ''),
            'fax' => (string)($ext['fax'] ?? ''),
            'address' => (string)($row['address'] ?? ''),
            'other2' => (string)($ext['other2'] ?? ''),
            'other3' => (string)($ext['other3'] ?? ''),
            'beizhu' => (string)($row['remark'] ?? ''),
        ];
        for ($i = 1; $i <= 10; $i++) {
            $key = 'shuxing' . $i;
            $item[$key] = (string)($ext[$key] ?? '');
        }

        return $item;
    }

    private function mergeExt(array $ext, array $payload, string $username, bool $isCreate): array
    {
        $keys = ['website', 'youbian', 'fax', 'other2', 'other3', 'fuwushang_type_id'];
        foreach ($keys as $key) {
            if (array_key_exists($key, $payload)) {
                $ext[$key] = trim((string)$payload[$key]);
            }
        }
        for ($i = 1; $i <= 10; $i++) {
            $key = 'shuxing' . $i;
            if (array_key_exists($key, $payload)) {
                $ext[$key] = trim((string)$payload[$key]);
            }
        }
        $ext['update_user'] = $username;
        if ($isCreate) {
            $ext['create_user'] = $username;
        }
        return $ext;
    }

    private function ensureCode(int $id): void
    {
        $query = ServiceProvider::query()->where('id', $id);
        TenantScopeFilter::apply($query);
        $model = $query->first();
        if ($model === null) {
            return;
        }
        $ext = $this->decodeExt($model->ext ?? null);
        if (($ext['bianhao'] ?? '') !== '') {
            return;
        }
        $ext['bianhao'] = 'FWS' . $id;
        $model->fill(['ext' => json_encode($ext, JSON_UNESCAPED_UNICODE), 'updated_at' => ServiceProvider::nowString()])->save();
    }

    private function typeMaps(): array
    {
        $rows = $this->dictItemsByCode('SERVICE_PROVIDER_TYPE');
        $maps = ['options' => [], 'id_to_code' => [], 'code_to_id' => [], 'code_to_label' => []];
        foreach ($rows as $row) {
            $id = (string)$row['id'];
            $label = (string)$row['item_label'];
            $code = $this->normalizeTypeCode((string)$row['item_value']);
            $maps['options'][] = ['value' => $id, 'label' => $label];
            $maps['id_to_code'][$id] = $code;
            $maps['code_to_id'][$code] = $id;
            $maps['code_to_label'][$code] = $label;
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

    private function normalizeTypeCode(string $typeCode): string
    {
        $code = strtoupper(trim($typeCode));
        if ($code === '') {
            return '';
        }

        return self::TYPE_CODE_ALIASES[$code] ?? $code;
    }

    private function acceptedTypeCodes(string $canonicalCode): array
    {
        $accepted = [$canonicalCode];
        foreach (self::TYPE_CODE_ALIASES as $legacyCode => $targetCode) {
            if ($targetCode === $canonicalCode) {
                $accepted[] = $legacyCode;
            }
        }

        return array_values(array_unique($accepted));
    }
}
