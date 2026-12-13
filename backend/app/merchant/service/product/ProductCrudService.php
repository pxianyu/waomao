<?php

declare(strict_types=1);

namespace app\merchant\service\product;

use app\exception\BusinessException;
use app\service\Money;
use app\merchant\model\CustomerCategory;
use app\dealer\model\DealerPriceScheme;
use app\merchant\repository\product\ProductCategoryRepository;
use app\merchant\model\Product;
use app\merchant\model\ProductAttribute;
use app\merchant\model\ProductBrand;
use app\merchant\model\ProductCategory;
use app\merchant\model\SalesStore;
use app\merchant\model\Unit;
use app\merchant\repository\product\UnitRepository;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\crm\SalesStoreService;
use app\merchant\service\system\DocumentNumberService;
use app\merchant\repository\support\DataScopeFilter;
use Illuminate\Database\UniqueConstraintViolationException;
use support\Db;

/** 维护商户商品主档及保存时的订货价格、可售范围和阶梯配置。 */
class ProductCrudService
{
    /** 读取当前租户的商品及编辑表单所需资料。 */
    public function productFind(int $id, ?array $allowedUserIds = null): array
    {
        if ($id <= 0) {
            throw new BusinessException('产品不存在');
        }

        $query = Product::queryNotDeleted()->where('id', $id);
        DataScopeFilter::apply($query, $allowedUserIds, 'created_by');
        $row = $query->first();
        if (!$row instanceof Product) {
            throw new BusinessException('产品不存在');
        }

        $variants = Product::queryNotDeleted()->where('variant_parent_id', $row->variant_parent_id ?? $row->id)
            ->where('id', '<>', $row->id);
        DataScopeFilter::apply($variants, $allowedUserIds, 'created_by');

        return $row->toArray() + [
            'dealer_price_schemes' => $row->dealerPriceSchemes()
                ->where('tenant_id', $row->tenant_id)->orderBy('id')->get()->toArray(),
            'variants' => $variants->orderBy('id')->get([
                'id', 'sku_no', 'spec_zh', 'dealer_standard_price', 'suggested_retail_price',
                'dealer_barcode', 'dealer_barcodes', 'dealer_order_units', 'status',
            ])->toArray(),
        ];
    }

    /** 同一事务保存当前商品、订货价格方案和追加的规格商品。 */
    public function productSave(
        array $payload,
        int $currentUserId,
        array $variants = [],
        ?array $allowedUserIds = null
    ): int
    {
        $id = (int)($payload['id'] ?? 0);
        $standardPrice = Money::format($payload['dealer_standard_price'] ?? '0');
        $retailPrice = Money::format($payload['suggested_retail_price'] ?? '0');
        if (!Money::gt($standardPrice, '0')) {
            throw new BusinessException('经销商标准销售价必须大于0');
        }
        if (Money::cmp($retailPrice, '0') < 0) {
            throw new BusinessException('建议零售价不能小于0');
        }

        return Db::transaction(function () use ($id, $payload, $currentUserId, $standardPrice, $retailPrice, $variants, $allowedUserIds): int {
            $query = Product::queryNotDeleted()->whereKey($id);
            DataScopeFilter::apply($query, $allowedUserIds, 'created_by');
            $product = $id > 0 ? $query->lockForUpdate()->first() : new Product();
            if ($product === null) {
                throw new BusinessException('产品不存在', 404);
            }
            $existing = $product->getAttributes();
            $data = $this->normalizeProductPayload($payload, $existing);
            if ($data['name_zh'] === '') {
                throw new BusinessException('产品名称不能为空');
            }
            if (!ProductCategory::queryNotDeleted()->whereKey((int)$data['category_id'])->exists()) {
                throw new BusinessException('请选择有效的商品分类');
            }
            if (array_key_exists('brand_id', $payload)) {
                $brandId = $payload['brand_id'] === null ? null : (int)$payload['brand_id'];
                if ($brandId !== null && ProductBrand::forTenant(CurrentUserContext::tenantId())
                    ->whereKey($brandId)->sharedLock()->first(['id']) === null) {
                    throw new BusinessException('请选择有效的商品品牌', 422);
                }
                $data['brand_id'] = $brandId;
            }
            if ($data['unit_code'] === '') {
                throw new BusinessException('请选择单位');
            }
            if ($data['package_unit'] === '') {
                throw new BusinessException('请选择包装单位');
            }
            $data['dealer_standard_price'] = $standardPrice;
            $data['suggested_retail_price'] = $retailPrice;
            $bounds = ['options' => ['min_range' => 1, 'max_range' => 999999]];
            $data['dealer_order_multiple'] = filter_var($payload['dealer_order_multiple'] ?? 1, FILTER_VALIDATE_INT, $bounds);
            $maximum = $payload['dealer_max_quantity'] ?? null;
            $data['dealer_max_quantity'] = $maximum === null || $maximum === '' ? null : filter_var($maximum, FILTER_VALIDATE_INT, $bounds);
            if (mb_strlen($data['dealer_barcode']) > 64 || $data['dealer_min_quantity'] === false
                || $data['dealer_order_multiple'] === false || $data['dealer_max_quantity'] === false) {
                throw new BusinessException('订货条码最多 64 字，起订量、订货倍数与限购量须为 1 至 999999 的整数');
            }
            $minimumOrder = (int)ceil($data['dealer_min_quantity'] / $data['dealer_order_multiple']) * $data['dealer_order_multiple'];
            if ($minimumOrder > ($data['dealer_max_quantity'] ?? 999999)) {
                throw new BusinessException('限购量不能低于满足起订量与订货倍数的首个可订数量');
            }

            $data['dealer_barcodes'] = array_key_exists('dealer_barcodes', $payload)
                ? Product::normalizeBarcodes($payload['dealer_barcodes'], $data['dealer_barcode'])
                : Product::normalizeBarcodes($product->dealer_barcodes ?? [], $data['dealer_barcode']);
            $units = $this->normalizeOrderUnits($payload['dealer_order_units'] ?? $product->dealer_order_units ?? [], $data['unit_code']);
            $unitCodes = array_column($units, 'unit_code');
            $data['dealer_order_units'] = $units;
            $schemes = DealerPriceScheme::normalize($payload['dealer_price_schemes'] ?? [], [$data['unit_code'], ...$unitCodes]);
            $data['dealer_tiers_enabled'] = filter_var($payload['dealer_tiers_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($data['dealer_tiers_enabled'] === null) {
                throw new BusinessException('阶梯定价启停状态无效');
            }
            $tenantId = CurrentUserContext::tenantId();
            if ($id === 0 || array_key_exists('custom_attributes', $payload)) {
                $data['custom_attributes'] = ProductAttribute::valuesForSave(
                    $tenantId, (int)$data['category_id'], $payload['custom_attributes'] ?? [], $product->custom_attributes ?? []
                );
            }
            $data['dealer_sell_scope'] = $this->normalizeDealerSellScope($payload['dealer_sell_scope'] ?? $product->dealer_sell_scope, $tenantId);
            $storeIds = array_values(array_filter(array_unique(array_column($schemes, 'store_id')), static fn (int $id): bool => $id > 0));
            $stores = SalesStore::accessible()->whereIn('sales_stores.id', $storeIds)->get(['id', 'mode'])->keyBy('id');
            if ($stores->count() !== count($storeIds)) {
                throw new BusinessException('阶梯价渠道不存在或未授权', 403);
            }
            foreach ($schemes as $scheme) {
                $target = $scheme['target_id'];
                $storeId = $scheme['store_id'];
                $exists = match ($scheme['scope']) {
                    'TYPE' => CustomerCategory::queryNotDeleted()->whereKey($target)->lockForUpdate()->first(['id']),
                    'LEVEL' => Db::table('dealer_price_levels')->where(['tenant_id' => $tenantId, 'id' => $target])
                        ->where('status', 1)
                        ->when($storeId < 0, static fn ($query) => $query->where(static fn ($query) => $query->where('store_id', 0)
                            ->orWhereIn('store_id', SalesStore::accessible()->where('mode', SalesStore::INDEPENDENT)->select('sales_stores.id'))),
                            static fn ($query) => $query->where('store_id', $storeId === 0 ? 0 : $stores[$storeId]->accountingStoreId()))
                        ->lockForUpdate()->first(['id']),
                    'CUSTOMER' => (new SalesStoreService())->dealerCustomers(max(0, $storeId))->whereKey($target)
                        ->lockForUpdate()->first(['id']),
                    'STANDARD' => true,
                };
                if (!$exists) {
                    throw new BusinessException('阶梯价适用对象不存在或不属于该渠道');
                }
            }

            if ($data['product_no'] !== '') {
                $duplicateQuery = Product::query()->where('product_no', $data['product_no']);
                if ($id > 0) {
                    $duplicateQuery->where('id', '<>', $id);
                }
                if ($duplicateQuery->exists()) {
                    throw new BusinessException('产品编号已存在');
                }
            }

            $now = Product::nowString();
            $autoNumber = $data['product_no'] === '';
            $numbers = new DocumentNumberService();
            if ($autoNumber) {
                $data['product_no'] = $numbers->temporary('product', 'PN');
            }
            if ($id === 0) {
                $data['created_at'] = $now;
            } else {
                unset($data['created_by']);
            }
            $data['updated_at'] = $now;
            if (array_key_exists('created_by', $data)) {
                $data['created_by'] = $currentUserId > 0 ? $currentUserId : null;
            }
            if (array_key_exists('updated_by', $data)) {
                $data['updated_by'] = $currentUserId > 0 ? $currentUserId : null;
            }
            if (($product->variant_parent_id !== null || $variants !== []) && $data['sku_no'] !== ''
                && Product::query()->where('tenant_id', $tenantId)->where('id', '<>', $id)
                    ->where('sku_no', $data['sku_no'])->exists()) {
                throw new BusinessException('SKU 编码已存在', 409);
            }
            try {
                $product->fill($data)->save();
            } catch (UniqueConstraintViolationException) {
                throw new BusinessException('商品编号或规格组合已存在', 409);
            }
            if ($autoNumber) {
                $numbers->assign($product, 'product_no', 'product', 'PN');
            }
            $rules = $product->dealerPriceSchemes()->where('tenant_id', $tenantId);
            $stored = $rules->orderBy('id')->get()->map(static fn (DealerPriceScheme $scheme): array => $scheme->only(
                ['unit_code', 'scope', 'target_id', 'store_id', 'starts_on', 'ends_on', 'tiers']
            ))->all();
            if ($stored != $schemes) {
                $rules->delete();
                if ($schemes !== []) {
                    Db::table('dealer_price_schemes')->insert(array_map(static fn (array $scheme): array =>
                        array_replace($scheme, ['tiers' => json_encode($scheme['tiers'], JSON_THROW_ON_ERROR), 'tenant_id' => $tenantId, 'product_id' => $product->id]), $schemes));
                }
            }
            $variantUpdates = is_array($payload['variant_updates'] ?? null) ? $payload['variant_updates'] : [];
            $syncCommon = filter_var($payload['sync_common_to_variants'] ?? false, FILTER_VALIDATE_BOOLEAN);
            if ($product->variant_parent_id !== null && ($variantUpdates !== [] || $syncCommon)) {
                $siblingsQuery = Product::queryNotDeleted()
                    ->where('variant_parent_id', $product->variant_parent_id)
                    ->where('id', '<>', $product->id);
                DataScopeFilter::apply($siblingsQuery, $allowedUserIds, 'created_by');
                $siblings = $siblingsQuery->lockForUpdate()->get()->keyBy('id');

                if ($syncCommon && $siblings->isNotEmpty()) {
                    $commonFields = [
                        'name_zh' => $data['name_zh'],
                        'name_en' => $data['name_en'],
                        'category_id' => $data['category_id'],
                        'brand_id' => $product->brand_id,
                        'unit_code' => $data['unit_code'],
                        'package_unit' => $data['package_unit'],
                        'dealer_sell_scope' => $data['dealer_sell_scope'],
                        'dealer_min_quantity' => $data['dealer_min_quantity'],
                        'dealer_order_multiple' => $data['dealer_order_multiple'],
                        'dealer_max_quantity' => $data['dealer_max_quantity'],
                        'dealer_commission_enabled' => $data['dealer_commission_enabled'],
                        'pic' => $data['pic'],
                        'detail_html' => $data['detail_html'],
                        'updated_at' => $now,
                        'updated_by' => $currentUserId > 0 ? $currentUserId : null,
                    ];
                    foreach ($siblings as $sibling) {
                        if ($sibling instanceof Product) {
                            $sibling->fill($commonFields)->save();
                        }
                    }
                }

                foreach ($variantUpdates as $update) {
                    $targetId = (int)($update['id'] ?? 0);
                    $sibling = $siblings->get($targetId);
                    if (!$sibling instanceof Product) {
                        throw new BusinessException('待更新的同组规格不存在或无权编辑', 404);
                    }
                    $changes = ['updated_at' => $now, 'updated_by' => $currentUserId > 0 ? $currentUserId : null];
                    if (array_key_exists('sku_no', $update)) {
                        $skuNo = trim((string)$update['sku_no']);
                        if ($skuNo === '') {
                            throw new BusinessException('规格货号不能为空');
                        }
                        if ($skuNo !== $sibling->sku_no && Product::query()->where('tenant_id', $tenantId)
                            ->where('id', '<>', $sibling->id)->where('sku_no', $skuNo)->exists()) {
                            throw new BusinessException('SKU 编码已存在：' . $skuNo, 409);
                        }
                        $changes['sku_no'] = $skuNo;
                    }
                    if (array_key_exists('dealer_standard_price', $update)) {
                        $vPrice = Money::format((string)$update['dealer_standard_price']);
                        if (!Money::gt($vPrice, '0')) {
                            throw new BusinessException('规格订货价必须大于 0');
                        }
                        $changes['dealer_standard_price'] = $vPrice;
                    }
                    if (array_key_exists('suggested_retail_price', $update)) {
                        $vRetail = Money::format((string)($update['suggested_retail_price'] ?? '0'));
                        if (Money::cmp($vRetail, '0') < 0) {
                            throw new BusinessException('规格建议零售价不能小于 0');
                        }
                        $changes['suggested_retail_price'] = $vRetail;
                    }
                    if (array_key_exists('dealer_barcode', $update)) {
                        $vBarcode = trim((string)($update['dealer_barcode'] ?? ''));
                        if (mb_strlen($vBarcode) > 64) {
                            throw new BusinessException('订货条码最多 64 字');
                        }
                        $changes['dealer_barcode'] = $vBarcode;
                    }
                    if (array_key_exists('dealer_barcodes', $update) || array_key_exists('dealer_barcode', $update)) {
                        $primaryCode = (string)($changes['dealer_barcode'] ?? $sibling->dealer_barcode ?? '');
                        $changes['dealer_barcodes'] = Product::normalizeBarcodes(
                            $update['dealer_barcodes'] ?? $sibling->dealer_barcodes ?? [],
                            $primaryCode
                        );
                    }
                    if (array_key_exists('dealer_order_units', $update)) {
                        $changes['dealer_order_units'] = $this->normalizeOrderUnits(
                            $update['dealer_order_units'] ?? [],
                            (string)($sibling->unit_code ?: $data['unit_code'])
                        );
                    }
                    if (array_key_exists('status', $update)) {
                        $changes['status'] = (int)$update['status'];
                    }
                    try {
                        $sibling->fill($changes)->save();
                    } catch (UniqueConstraintViolationException) {
                        throw new BusinessException('同组规格货号冲突', 409);
                    }
                }
            }
            if ($variants !== []) {
                // 所有新增规格共用主档的基础设置，库存和客户价格按各自商品 ID 单独维护。
                $parentId = $product->variant_parent_id ?? $product->id;
                $codes = array_column($variants, 'sku_no');
                if (Product::query()->where('tenant_id', $tenantId)->whereIn('sku_no', $codes)->exists()) {
                    throw new BusinessException('新增规格的 SKU 编码已存在', 409);
                }
                try {
                    if ($product->variant_parent_id === null) {
                        $product->variant_parent_id = $parentId;
                        $product->save();
                    }
                    foreach ($variants as $variant) {
                        $variantStandardPrice = Money::format($variant['dealer_standard_price'] ?? $data['dealer_standard_price']);
                        $variantRetailPrice = Money::format($variant['suggested_retail_price'] ?? $data['suggested_retail_price']);
                        if (!Money::gt($variantStandardPrice, '0') || Money::cmp($variantRetailPrice, '0') < 0) {
                            throw new BusinessException('规格组合价格必须有效');
                        }
                        $variantBarcode = trim((string)($variant['dealer_barcode'] ?? ''));
                        if (mb_strlen($variantBarcode) > 64) {
                            throw new BusinessException('订货条码最多 64 字');
                        }
                        $variantBarcodes = Product::normalizeBarcodes($variant['dealer_barcodes'] ?? [], $variantBarcode);
                        $variantUnits = array_key_exists('dealer_order_units', $variant)
                            ? $this->normalizeOrderUnits($variant['dealer_order_units'] ?? [], $data['unit_code'])
                            : $data['dealer_order_units'];
                        Product::query()->create(array_replace($data, [
                            'tenant_id' => $tenantId,
                            'brand_id' => $product->brand_id,
                            'custom_attributes' => $product->custom_attributes,
                            'product_no' => $variant['sku_no'],
                            'sku_no' => $variant['sku_no'],
                            'variant_parent_id' => $parentId,
                            'spec' => $variant['spec_zh'],
                            'spec_zh' => $variant['spec_zh'],
                            'dealer_standard_price' => $variantStandardPrice,
                            'suggested_retail_price' => $variantRetailPrice,
                            'dealer_barcode' => $variantBarcode,
                            'dealer_barcodes' => $variantBarcodes,
                            'dealer_order_units' => $variantUnits,
                            'dealer_tiers_enabled' => false,
                            'created_at' => $now,
                            'created_by' => $currentUserId,
                        ]));
                    }
                } catch (UniqueConstraintViolationException) {
                    throw new BusinessException('新增规格的 SKU 编码或规格组合已存在', 409);
                }
            }
            return (int)$product->id;
        });
    }

    /** 校验并格式化辅助订货单位、换算倍数、价格与单位条码。 */
    private function normalizeOrderUnits(mixed $rawUnits, string $baseUnitCode): array
    {
        if (!is_array($rawUnits)) {
            return [];
        }
        $units = array_values($rawUnits);
        $unitCodes = array_column($units, 'unit_code');
        if (in_array($baseUnitCode, $unitCodes, true) || ($unitCodes !== []
                && Unit::queryNotDeleted()->whereIn('unit_code', $unitCodes)->distinct()->count('unit_code') !== count($unitCodes))) {
            throw new BusinessException('辅助订货单位须来自单位资料，且不能与基本单位重复', 422);
        }
        $normalized = [];
        foreach ($units as $unit) {
            if (!is_array($unit)) {
                throw new BusinessException('辅助订货单位格式无效', 422);
            }
            $factor = (int)($unit['factor'] ?? 0);
            $price = Money::format((string)($unit['price'] ?? '0'));
            if ($factor < 2 || $factor > 999999 || !Money::gt($price, '0')) {
                throw new BusinessException('请填写有效的辅助单位换算倍数（>=2）和正数订货价', 422);
            }
            $srp = isset($unit['suggested_retail_price']) && $unit['suggested_retail_price'] !== ''
                ? Money::format((string)$unit['suggested_retail_price'])
                : null;
            if ($srp !== null && Money::cmp($srp, '0') < 0) {
                throw new BusinessException('辅助单位建议零售价不能小于 0', 422);
            }
            $entry = [
                'unit_code' => (string)$unit['unit_code'],
                'factor' => $factor,
                'price' => $price,
                'suggested_retail_price' => $srp,
            ];
            $barcode = trim((string)($unit['barcode'] ?? ''));
            if ($barcode !== '') {
                if (mb_strlen($barcode) > 64) {
                    throw new BusinessException('辅助单位条码最多 64 字', 422);
                }
                $entry['barcode'] = $barcode;
            }
            $normalized[] = $entry;
        }
        return $normalized;
    }

    /** 规范可售渠道、区域及经销商限制，校验引用属于当前租户。 */
    private function normalizeDealerSellScope(mixed $scope, int $tenantId): ?array
    {
        if ($scope === null) {
            return null;
        }
        $customerScope = $scope['customer_scope'] ?? 'ALL';
        $enabled = (bool)($scope['enabled'] ?? false);
        if (!is_array($scope) || !in_array($customerScope, ['ALL', 'LEVEL', 'CUSTOMER'], true)) {
            throw new BusinessException('请选择商品可售客户范围');
        }
        if (!$enabled) {
            return [
                'enabled' => false,
                'customer_scope' => 'ALL',
                'target_ids' => [],
                'regions' => [],
                'store_ids' => [],
                'public_catalog' => false,
            ];
        }
        foreach (['target_ids', 'store_ids'] as $key) {
            $list = $scope[$key] ?? null;
            if (!is_array($list) || !array_is_list($list) || count($list) > 200) {
                throw new BusinessException('商品可售范围选项无效');
            }
            $ids = array_map(static fn ($id) => filter_var($id, FILTER_VALIDATE_INT), $list);
            if (in_array(false, $ids, true) || array_filter($ids, static fn (int $id): bool => $id < ($key === 'store_ids' ? 0 : 1))) {
                throw new BusinessException('商品可售范围选项无效');
            }
            $scope[$key] = array_values(array_unique($ids));
        }
        $targets = $scope['target_ids'];
        $regions = $scope['regions'] ?? null;
        if (!is_array($regions) || !array_is_list($regions) || count($regions) > 100) {
            throw new BusinessException('商品销售区域格式无效');
        }
        foreach ($regions as $region) {
            if (!is_string($region) || !preg_match('/^[A-Z0-9][A-Z0-9_-]{0,23}$/D', $region)) {
                throw new BusinessException('销售区域使用 1 至 24 位大写字母、数字、连字符或下划线');
            }
        }
        $stores = array_values(array_diff($scope['store_ids'], [0]));
        if (SalesStore::accessible()->whereIn('sales_stores.id', $stores)->count() !== count($stores)) {
            throw new BusinessException('可售范围含未授权渠道', 403);
        }
        if ($customerScope !== 'ALL') {
            $allowed = $customerScope === 'LEVEL'
                ? Db::table('dealer_price_levels')->where(['tenant_id' => $tenantId, 'status' => 1])->whereIn('id', $targets)
                    ->where(static fn ($query) => $query->where('store_id', 0)
                        ->orWhereIn('store_id', SalesStore::accessible()->where('mode', SalesStore::INDEPENDENT)->select('sales_stores.id')))
                : (new SalesStoreService())->dealerCustomers()->whereKey($targets);
            if ($targets === [] || $allowed->orderBy('id')->lockForUpdate()->get(['id'])->count() !== count($targets)) {
                throw new BusinessException('请选择有效且在权限内的可售客户或等级');
            }
        }

        return [
            'enabled' => true,
            'customer_scope' => $customerScope, 'target_ids' => $customerScope === 'ALL' ? [] : $targets,
            'regions' => array_values(array_unique($regions)), 'store_ids' => $scope['store_ids'],
            'public_catalog' => $customerScope === 'ALL' && $regions === [] && $scope['store_ids'] === []
                && ($scope['public_catalog'] ?? false) === true,
        ];
    }

    /** 删除有权管理的商品并保留回收站恢复所需信息。 */
    public function productDelete(string $ids, int $currentUserId, ?array $allowedUserIds = null): bool
    {
        $idList = $this->parseIds($ids);
        if ($idList === []) {
            return false;
        }
        $query = Product::queryNotDeleted()->whereIn('id', $idList);
        DataScopeFilter::apply($query, $allowedUserIds, 'created_by');
        if ($query->count() !== count($idList)) {
            throw new BusinessException('产品不存在');
        }

        $query = Product::queryNotDeleted()->whereIn('id', $idList);
        DataScopeFilter::apply($query, $allowedUserIds, 'created_by');
        $count = $query->update([
            'deleted_at' => Product::nowString(),
            'deleted_by' => $currentUserId > 0 ? $currentUserId : null,
        ]);

        return $count > 0;
    }

    /** 为商品编辑加载可用分类。 */
    public function productCategoryOptions(): array
    {
        $tree = (new ProductCategoryRepository())->tree();
        return $this->flattenTree($tree, 0);
    }

    /** 为商品编辑加载当前租户启用的计量单位。 */
    public function unitOptions(): array
    {
        $items = [];
        foreach ((new UnitRepository())->list() as $row) {
            $items[] = [
                'value' => (string)($row['unit_code'] ?? ''),
                'label' => (string)($row['unit_name'] ?? ''),
            ];
        }

        return $items;
    }

    /** 读取表单可使用的包装单位。 */
    public function packageUnitOptions(): array
    {
        return array_map(
            static fn (array $option): array => [
                'value' => (string)$option['label'],
                'label' => (string)$option['label'],
            ],
            $this->unitOptions()
        );
    }

    /** 将商品分类树转换为可选择的扁平列表。 */
    private function flattenTree(array $rows, int $depth): array
    {
        $items = [];
        foreach ($rows as $row) {
            $id = (string)($row['id'] ?? '');
            if ($id !== '') {
                $items[] = [
                    'value' => $id,
                    'label' => str_repeat('--', $depth) . ($row['name'] ?? $id),
                ];
            }

            $children = is_array($row['children'] ?? null) ? $row['children'] : [];
            if ($children !== []) {
                $items = array_merge($items, $this->flattenTree($children, $depth + 1));
            }
        }

        return $items;
    }

    /** 把可写字段转换成商品模型使用的格式。 */
    private function normalizeProductPayload(array $payload, array $existing = []): array
    {
        $length = $this->payloadFloat($payload, $existing, 'length_cm');
        $width = $this->payloadFloat($payload, $existing, 'width_cm');
        $height = $this->payloadFloat($payload, $existing, 'height_cm');
        $volume = $this->payloadFloat($payload, $existing, 'volume_m3');
        if (!array_key_exists('volume_m3', $payload) && $this->hasAnyPayloadKey($payload, ['length_cm', 'width_cm', 'height_cm'])) {
            $volume = 0.0;
        }
        if ($volume <= 0 && $length > 0 && $width > 0 && $height > 0) {
            $volume = round(($length * $width * $height) / 1000000, 6);
        }

        return [
            'product_no' => $this->payloadText($payload, $existing, 'product_no'),
            'sku_no' => $this->payloadText($payload, $existing, 'sku_no'),
            'category_id' => $this->payloadInt($payload, $existing, 'category_id') ?: null,
            'name_zh' => $this->payloadText($payload, $existing, 'name_zh'),
            'name_en' => $this->payloadText($payload, $existing, 'name_en'),
            'model' => $this->payloadText($payload, $existing, 'model'),
            'hs_code' => $this->payloadText($payload, $existing, 'hs_code'),
            'unit_code' => $this->payloadText($payload, $existing, 'unit_code'),
            'spec' => $this->payloadSpec($payload, $existing),
            'spec_zh' => $this->payloadText($payload, $existing, 'spec_zh'),
            'spec_en' => $this->payloadText($payload, $existing, 'spec_en'),
            'package_desc' => $this->payloadPackageDesc($payload, $existing),
            'package_unit' => $this->payloadText($payload, $existing, 'package_unit'),
            'inner_qty' => $this->payloadInt($payload, $existing, 'inner_qty'),
            'length_cm' => $length,
            'width_cm' => $width,
            'height_cm' => $height,
            'volume_m3' => $volume,
            'net_weight' => $this->payloadFloat($payload, $existing, 'net_weight'),
            'gross_weight' => $this->payloadFloat($payload, $existing, 'gross_weight'),
            'reference_price' => Money::format(array_key_exists('purchase_price', $payload)
                ? $payload['purchase_price']
                : (array_key_exists('reference_price', $payload) ? $payload['reference_price'] : ($existing['reference_price'] ?? '0'))),
            'purchase_price' => Money::format(array_key_exists('purchase_price', $payload) ? $payload['purchase_price'] : ($existing['purchase_price'] ?? '0')),
            'sales_price' => Money::format(array_key_exists('sales_price', $payload) ? $payload['sales_price'] : ($existing['sales_price'] ?? '0')),
            'dealer_barcode' => $this->payloadText($payload, $existing, 'dealer_barcode'),
            'dealer_min_quantity' => filter_var($payload['dealer_min_quantity'] ?? $existing['dealer_min_quantity'] ?? 1,
                FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 999999]]),
            'dealer_commission_enabled' => (int)($payload['dealer_commission_enabled'] ?? $existing['dealer_commission_enabled'] ?? 1) === 0 ? 0 : 1,
            'currency_code' => $this->payloadText($payload, $existing, 'currency_code', 'CNY'),
            'pic' => $this->payloadText($payload, $existing, 'pic'),
            'attr1' => $this->payloadText($payload, $existing, 'attr1'),
            'attr2' => $this->payloadText($payload, $existing, 'attr2'),
            'attr3' => $this->payloadText($payload, $existing, 'attr3'),
            'attr4' => $this->payloadText($payload, $existing, 'attr4'),
            'attr5' => $this->payloadText($payload, $existing, 'attr5'),
            'attr6' => $this->payloadText($payload, $existing, 'attr6'),
            'attr7' => $this->payloadText($payload, $existing, 'attr7'),
            'attr8' => $this->payloadText($payload, $existing, 'attr8'),
            'attr9' => $this->payloadText($payload, $existing, 'attr9'),
            'attr10' => $this->payloadText($payload, $existing, 'attr10'),
            'detail_html' => $this->payloadText($payload, $existing, 'detail_html'),
            'folder_path' => $this->payloadText($payload, $existing, 'folder_path'),
            'status' => $this->payloadInt($payload, $existing, 'status', 1) > 0 ? 1 : 0,
            'remark' => $this->payloadText($payload, $existing, 'remark'),
            'created_by' => null,
            'updated_by' => null,
        ];
    }

    /** 从批量操作参数提取商品 ID。 */
    private function parseIds(string $ids): array
    {
        return array_values(array_unique(array_filter(array_map('intval', explode(',', $ids)))));
    }

    /** 读取可用于持久化的文本字段。 */
    private function payloadText(array $payload, array $existing, string $key, string $default = ''): string
    {
        if (array_key_exists($key, $payload)) {
            return trim((string)$payload[$key]);
        }

        return trim((string)($existing[$key] ?? $default));
    }

    /** 读取商品表单中的整数字段。 */
    private function payloadInt(array $payload, array $existing, string $key, int $default = 0): int
    {
        if (array_key_exists($key, $payload)) {
            return (int)$payload[$key];
        }

        return (int)($existing[$key] ?? $default);
    }

    /** 读取重量、价格等需要数值转换的表单字段。 */
    private function payloadFloat(array $payload, array $existing, string $key, float $default = 0.0): float
    {
        if (array_key_exists($key, $payload)) {
            return (float)$payload[$key];
        }

        return (float)($existing[$key] ?? $default);
    }

    /** 整理商品规格字段供主档写入。 */
    private function payloadSpec(array $payload, array $existing): string
    {
        if (array_key_exists('spec_en', $payload)) {
            return trim((string)$payload['spec_en']);
        }
        if (array_key_exists('spec', $payload)) {
            return trim((string)$payload['spec']);
        }

        return trim((string)($existing['spec'] ?? ''));
    }

    /** 整理包装字段供主档写入。 */
    private function payloadPackageDesc(array $payload, array $existing): string
    {
        if (array_key_exists('package_desc', $payload)) {
            return trim((string)$payload['package_desc']);
        }
        if (array_key_exists('package_unit', $payload)) {
            return trim((string)$payload['package_unit']);
        }

        return trim((string)($existing['package_desc'] ?? ''));
    }

    /** 确保部分更新只覆盖本次提交的字段。 */
    private function hasAnyPayloadKey(array $payload, array $keys): bool
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $payload)) {
                return true;
            }
        }

        return false;
    }

}
