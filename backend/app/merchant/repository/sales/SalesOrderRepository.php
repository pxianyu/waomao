<?php

declare(strict_types=1);

namespace app\merchant\repository\sales;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\merchant\model\SalesOrder;
use app\merchant\model\SalesOrderItem;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\repository\support\LegacySortSql;
use app\merchant\repository\support\TenantScopeFilter;
use app\repository\BaseRepository;
use support\Db;

class SalesOrderRepository extends BaseRepository
{
    /** 当前列表可用的外部排序字段与查询列的映射。 */
    private const array SORT_MAP = [
        'id' => 'so.id',
        'sales_no' => 'so.sales_no',
        'customer_name' => 'c.name_zh',
        'sales_status_text' => 'so.sales_status_code',
        'shipping_status_text' => 'so.shipping_status',
        'receipt_status_text' => 'so.receipt_status',
        'trade_term_code' => 'so.trade_term_code',
        'order_date' => 'so.order_date',
        'delivery_date' => 'so.delivery_date',
        'currency_code' => 'so.currency_code',
        'receipt_method_code' => 'so.receipt_method_code',
        'loading_port_code' => 'so.loading_port_code',
        'destination_port_code' => 'so.destination_port_code',
        'transport_method_code' => 'so.transport_method_code',
        'other_fee_amount' => 'so.other_fee_amount',
        'discount_amount' => 'so.discount_amount',
        'updated_at' => 'so.updated_at',
        'maitou' => 'so.maitou',
        'created_by_name' => 'owner_user.nickname',
        'updated_by_name' => 'owner_user.nickname',
        'total_amount' => 'so.total_amount',
        'final_amount' => 'so.final_amount',
    ];

    protected function modelClass(): string
    {
        return SalesOrder::class;
    }

    public function page(PaginationDTO $pageQuery, ?array $allowedUserIds = null, array $filters = []): array
    {
        $query = SalesOrder::queryListPage($filters, $allowedUserIds);
        $total = (int)(clone $query)->count('so.id');
        $sortColumn = $this->sortColumn($pageQuery->sortBy);
        $items = $query
            ->when(
                $this->isRawSortExpression($sortColumn),
                static fn ($builder) => $builder->orderByRaw($sortColumn . ' ' . $pageQuery->sortOrder),
                static fn ($builder) => $builder->orderBy($sortColumn, $pageQuery->sortOrder)
            )
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get([
                'so.id',
                'so.sales_no',
                'so.customer_id',
                'so.owner_user_id',
                'so.folder_path',
                'so.order_date',
                'so.delivery_date',
                'so.updated_at',
                'so.trade_term_code',
                'so.currency_code',
                'so.receipt_method_code',
                'so.loading_port_code',
                'so.destination_port_code',
                'so.transport_method_code',
                'so.other_fee_amount',
                'so.discount_amount',
                'so.total_amount',
                'so.maitou',
                'so.sales_status_code',
                'so.shipping_status',
                'so.receipt_status',
                'so.payment_status',
                'so.procurement_status_override',
                'so.final_amount',
                'so.remark',
                'soi.total_qty',
                'soi.item_count',
                'po.purchase_count',
                'poq.purchase_total_qty',
                'sho.shipping_order_count',
                'c.name_zh as customer_name',
                'owner_user.nickname as owner_nickname',
                'owner_user.username as owner_username',
            ])
            ->toArray();

        foreach ($items as &$item) {
            $totalQty = (float)($item['total_qty'] ?? 0);
            $itemCount = (int)($item['item_count'] ?? 0);
            $purchaseCount = (int)($item['purchase_count'] ?? 0);
            $purchaseTotalQty = (float)($item['purchase_total_qty'] ?? 0);
            $shippingOrderCount = (int)($item['shipping_order_count'] ?? 0);
            $ownerName = SalesOrder::displayName(
                (string)($item['owner_nickname'] ?? ''),
                (string)($item['owner_username'] ?? ''),
                '管理员'
            );

            $item['sales_status_text'] = SalesOrder::orderStageText(
                (string)($item['sales_status_code'] ?? ''),
                (string)($item['shipping_status'] ?? ''),
                (string)($item['payment_status'] ?? ''),
                $purchaseCount,
                $shippingOrderCount
            );
            $item['status_text'] = $item['sales_status_text'];
            $item['product_summary'] = SalesOrder::productSummaryText($totalQty, $itemCount);
            $item['shipping_status_text'] = SalesOrder::shippingStatusText((string)($item['shipping_status'] ?? ''));
            $item['receipt_status_text'] = SalesOrder::receiptStatusText((string)($item['receipt_status'] ?? ''));
            $item['payment_status_text'] = SalesOrder::paymentStatusText((string)($item['payment_status'] ?? ''));
            $item['procurement_status_text'] = SalesOrder::procurementStatusText(
                $purchaseCount,
                $purchaseTotalQty,
                $totalQty,
                (string)($item['procurement_status_override'] ?? '')
            );
            $item['owner_name'] = $ownerName;
            $item['created_by_name'] = $ownerName;
            $item['updated_by_name'] = $ownerName;
        }
        unset($item);

        return ['items' => $items, 'total' => $total];
    }

    public function idRange(array $filters, ?array $allowedUserIds, int $offset, int $limit, ?string $sortBy = null, string $sortOrder = 'asc'): array
    {
        if ($limit <= 0) {
            return [];
        }

        $order = strtolower(trim($sortOrder)) === 'desc' ? 'desc' : 'asc';

        return SalesOrder::queryListPage($filters, $allowedUserIds)
            ->when(
                $this->isRawSortExpression($this->sortColumn($sortBy)),
                fn ($builder) => $builder->orderByRaw($this->sortColumn($sortBy) . ' ' . $order),
                fn ($builder) => $builder->orderBy($this->sortColumn($sortBy), $order)
            )
            ->offset(max(0, $offset))
            ->limit($limit)
            ->get(['so.id as id'])
            ->pluck('id')
            ->map(static fn ($id): int => (int)$id)
            ->all();
    }

    private function sortColumn(?string $sortBy): string
    {
        $key = trim((string)$sortBy);
        if ($key === '') {
            return LegacySortSql::numericCode('so.sales_no');
        }

        return self::SORT_MAP[$key] ?? LegacySortSql::numericCode('so.sales_no');
    }

    private function isRawSortExpression(string $column): bool
    {
        return str_contains($column, '(') || str_contains($column, ' ');
    }

    public function cloneById(int $id, ?array $allowedUserIds = null): array
    {
        return Db::transaction(function () use ($id, $allowedUserIds): array {
            $sourceQuery = SalesOrder::queryNotDeleted();
            DataScopeFilter::apply($sourceQuery, $allowedUserIds, 'owner_user_id');
            $sourceModel = $sourceQuery->where('id', $id)->first();
            if ($sourceModel === null) {
                throw new BusinessException('销售订单不存在');
            }

            $source = $sourceModel->toArray();
            $items = SalesOrderItem::queryBySalesOrderId($id)->get()->map(
                static function (SalesOrderItem $item): array {
                    $payload = $item->toArray();
                    unset($payload['id']);
                    return $payload;
                }
            )->all();

            unset($source['id']);
            $source['sales_no'] = $source['sales_no'] . '_R' . date('His');
            $source['sales_status_code'] = 'DRAFT';
            $now = SalesOrder::nowString();
            $source['created_at'] = $now;
            $source['updated_at'] = $now;

            $order = $this->create($source);
            foreach ($items as $item) {
                $item['sales_order_id'] = (int)$order->id;
                SalesOrderItem::query()->create(TenantScopeFilter::fill($item));
            }
            return $order->toArray();
        });
    }

    public function updateRemark(int $id, string $remark): void
    {
        $order = $this->query()->find($id);
        if (!$order instanceof SalesOrder) {
            throw new BusinessException('销售订单不存在');
        }

        $order->remark = $remark;
        $order->updated_at = SalesOrder::nowString();
        $order->save();
    }

}
