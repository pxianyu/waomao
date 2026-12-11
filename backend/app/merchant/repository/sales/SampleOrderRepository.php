<?php

declare(strict_types=1);

namespace app\merchant\repository\sales;

use app\dto\PaginationDTO;
use app\repository\BaseRepository;
use app\merchant\model\Warehouse;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\model\SampleOrder;
use app\merchant\support\TenantScope;

class SampleOrderRepository extends BaseRepository
{
    protected function modelClass(): string
    {
        return SampleOrder::class;
    }

    public function page(PaginationDTO $pageQuery, ?array $allowedUserIds = null, array $filters = []): array
    {
        $tenantId = TenantScope::currentTenantId();
        $query = SampleOrder::queryNotDeleted('so')
            ->leftJoin('customers as c', function ($join) use ($tenantId): void {
                $join->on('c.id', '=', 'so.customer_id');
                if ($tenantId > 0) {
                    $join->where('c.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('service_providers as sp', function ($join) use ($tenantId): void {
                $join->on('sp.id', '=', 'so.service_provider_id');
                if ($tenantId > 0) {
                    $join->where('sp.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('users as owner_user', function ($join) use ($tenantId): void {
                $join->on('owner_user.id', '=', 'so.owner_user_id');
                if ($tenantId > 0) {
                    $join->where('owner_user.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('sample_order_items as soi', function ($join) use ($tenantId): void {
                $join->on('soi.sample_order_id', '=', 'so.id');
                if ($tenantId > 0) {
                    $join->where('soi.tenant_id', '=', $tenantId);
                }
            });
        DataScopeFilter::apply($query, $allowedUserIds, 'so.owner_user_id');
        $this->applyFilters($query, $filters);

        $total = (int)(clone $query)->distinct()->count('so.id');
        $items = $query
            ->groupBy('so.id')
            ->orderBy($this->sortColumn($pageQuery->sortBy), $pageQuery->sortOrder)
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->select([
                'so.id',
                'so.sample_no',
                'so.customer_id',
                'so.sample_date',
                'so.logistics_company',
                'so.logistics_no',
                'so.customer_fee',
                'so.exchange_rate',
                'so.rmb_amount',
                'so.sample_fee_amount',
                'so.self_shipping_fee',
                'so.status',
                'so.receiver_name',
                'so.receiver_country',
                'so.receiver_phone',
                'so.receiver_zip_code',
                'so.receiver_address',
                'so.remark',
                'so.created_at',
                'so.updated_at',
                'c.name_zh as customer_name',
                'sp.name as service_provider_name',
                'owner_user.nickname as owner_nickname',
                'owner_user.username as owner_username',
            ])
            ->selectRaw('COALESCE(SUM(soi.quantity), 0) as total_qty')
            ->selectRaw('COUNT(soi.id) as item_count')
            ->get()
            ->toArray();

        foreach ($items as &$item) {
            $ownerName = Warehouse::displayName(
                (string)($item['owner_nickname'] ?? ''),
                (string)($item['owner_username'] ?? ''),
                '管理员'
            );
            $item['customer_id'] = (string)($item['customer_name'] ?? $item['customer_id'] ?? '');
            $item['status_text'] = $this->statusText((string)($item['status'] ?? ''));
            $item['sample_summary'] = $this->sampleSummary((float)($item['total_qty'] ?? 0), (int)($item['item_count'] ?? 0));
            $item['sample_note'] = trim((string)($item['remark'] ?? ''));
            $item['sample_date'] = (string)($item['sample_date'] ?? '');
            $item['service_company'] = trim((string)($item['service_provider_name'] ?? $item['logistics_company'] ?? ''));
            $item['country_name'] = trim((string)($item['receiver_country'] ?? ''));
            $item['zip_code'] = trim((string)($item['receiver_zip_code'] ?? ''));
            $item['customer_fee'] = $item['customer_fee'] ?? '0';
            $item['exchange_rate'] = $item['exchange_rate'] ?? '0';
            $item['rmb_amount'] = $item['rmb_amount'] ?? '0';
            $item['sample_fee_amount'] = $item['sample_fee_amount'] ?? '0';
            $item['self_shipping_fee'] = $item['self_shipping_fee'] ?? '0';
            $item['created_by_name'] = $ownerName;
            $item['updated_by_name'] = $ownerName;
            $item['operation_text'] = '生成订单|一键导出单据';
        }
        unset($item);

        return ['items' => $items, 'total' => $total];
    }

    private function applyFilters($query, array $filters): void
    {
        $sampleNo = trim((string)($filters['sample_no'] ?? ''));
        if ($sampleNo !== '') {
            $query->where('so.sample_no', 'like', '%' . $sampleNo . '%');
        }

        $sampleDate = trim((string)($filters['sample_date'] ?? ''));
        if ($sampleDate !== '') {
            $query->where('so.sample_date', 'like', '%' . $sampleDate . '%');
        }

        $customerKeyword = trim((string)($filters['customer_keyword'] ?? ''));
        if ($customerKeyword !== '') {
            $query->where(function ($builder) use ($customerKeyword) {
                $builder->where('c.customer_no', 'like', '%' . $customerKeyword . '%')
                    ->orWhere('c.name_zh', 'like', '%' . $customerKeyword . '%')
                    ->orWhere('c.name_en', 'like', '%' . $customerKeyword . '%');
            });
        }

        $logisticsNo = trim((string)($filters['logistics_no'] ?? ''));
        if ($logisticsNo !== '') {
            $query->where('so.logistics_no', 'like', '%' . $logisticsNo . '%');
        }

        $receiverInfo = trim((string)($filters['receiver_info'] ?? ''));
        if ($receiverInfo !== '') {
            $query->where(function ($builder) use ($receiverInfo) {
                $builder->where('so.receiver_name', 'like', '%' . $receiverInfo . '%')
                    ->orWhere('so.receiver_country', 'like', '%' . $receiverInfo . '%')
                    ->orWhere('so.receiver_phone', 'like', '%' . $receiverInfo . '%')
                    ->orWhere('so.receiver_zip_code', 'like', '%' . $receiverInfo . '%')
                    ->orWhere('so.receiver_address', 'like', '%' . $receiverInfo . '%');
            });
        }

        $remarkKeyword = trim((string)($filters['remark_keyword'] ?? ''));
        if ($remarkKeyword !== '') {
            $query->where(function ($builder) use ($remarkKeyword) {
                $builder->where('so.remark', 'like', '%' . $remarkKeyword . '%');
                for ($index = 1; $index <= 10; $index++) {
                    $builder->orWhere('so.shuxing' . $index, 'like', '%' . $remarkKeyword . '%');
                }
            });
        }

        $statusView = strtoupper(trim((string)($filters['status_view'] ?? '')));
        if ($statusView === '' || $statusView === 'ALL') {
            return;
        }

        $query->where('so.status', $statusView);
    }

    private function sortColumn(?string $sortBy): string
    {
        return match (trim((string)$sortBy)) {
            'sample_no' => 'so.sample_no',
            'customer_id' => 'c.name_zh',
            'sample_date' => 'so.sample_date',
            default => 'so.id',
        };
    }

    private function statusText(string $status): string
    {
        return match (strtoupper(trim($status))) {
            'CREATED' => '备样中',
            'SHIPPED' => '已发出',
            'DONE' => '已签收',
            'EXCEPTION' => '异常备注',
            default => $status,
        };
    }

    private function sampleSummary(float $totalQty, int $itemCount): string
    {
        if ($totalQty <= 0 || $itemCount <= 0) {
            return '0/0';
        }
        return (string)(int)round($totalQty) . '/' . (string)$itemCount;
    }
}
