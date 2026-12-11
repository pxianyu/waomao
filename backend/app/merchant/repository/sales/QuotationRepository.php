<?php

declare(strict_types=1);

namespace app\merchant\repository\sales;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\merchant\model\Quotation;
use app\repository\BaseRepository;
use app\merchant\model\QuotationItem;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\repository\support\TenantScopeFilter;
use support\Db;

class QuotationRepository extends BaseRepository
{
    /** 当前列表可用的外部排序字段与查询列的映射。 */
    private const array SORT_MAP = [
        'id' => 'q.id',
        'quotation_no' => 'q.quotation_no',
        'customer_name' => 'c.name_zh',
        'trade_term_code' => 'q.trade_term_code',
        'valid_until' => 'q.valid_until',
        'currency_code' => 'q.currency_code',
        'exchange_rate' => 'q.exchange_rate',
        'receipt_method_code' => 'q.receipt_method_code',
        'loading_port_code' => 'q.loading_port_code',
        'destination_port_code' => 'q.destination_port_code',
        'other_fee_amount' => 'q.other_fee_amount',
        'discount_amount' => 'q.discount_amount',
        'created_at' => 'q.created_at',
        'total_amount' => 'q.total_amount',
        'final_amount' => 'q.final_amount',
        'shuxing1' => 'q.shuxing1',
        'created_by' => 'owner_user.nickname',
    ];

    protected function modelClass(): string
    {
        return Quotation::class;
    }

    public function page(PaginationDTO $pageQuery, ?array $allowedUserIds = null, array $filters = []): array
    {
        $query = Quotation::queryListPage($allowedUserIds);
        $this->applyFilters($query, $filters);
        $total = (int)(clone $query)->count('q.id');
        $items = $query
            ->orderBy($this->sortColumn($pageQuery->sortBy), $pageQuery->sortOrder)
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->select([
                'q.id',
                'q.folder_path',
                'q.quotation_no',
                'q.customer_id',
                'qi.total_qty',
                'qi.item_count',
                'q.trade_term_code',
                'q.valid_until',
                'q.currency_code',
                'q.exchange_rate',
                'q.receipt_method_code',
                'q.loading_port_code',
                'q.destination_port_code',
                'q.other_fee_amount',
                'q.discount_amount',
                'q.total_amount',
                'q.final_amount',
                'q.shuxing1',
                'q.shuxing2',
                'q.shuxing3',
                'q.shuxing4',
                'q.shuxing5',
                'q.shuxing6',
                'q.shuxing7',
                'q.shuxing8',
                'q.shuxing9',
                'q.shuxing10',
                'q.status',
                'q.remark',
                'q.created_at',
                'q.updated_at',
                'owner_user.nickname as owner_nickname',
                'owner_user.username as owner_username',
                'c.name_zh as customer_name',
            ])
            ->get()
            ->toArray();
        return ['items' => $this->formatRows($items), 'total' => $total];
    }

    public function cloneById(int $id, ?array $allowedUserIds = null): array
    {
        return Db::transaction(function () use ($id, $allowedUserIds): array {
            $sourceQuery = Quotation::queryNotDeleted();
            DataScopeFilter::apply($sourceQuery, $allowedUserIds, 'owner_user_id');
            $sourceModel = $sourceQuery->where('id', $id)->first();
            if ($sourceModel === null) {
                throw new BusinessException('报价单不存在');
            }

            $source = $sourceModel->toArray();
            $items = QuotationItem::queryByQuotationId($id)->get()->map(
                static function (QuotationItem $item): array {
                    $payload = $item->toArray();
                    unset($payload['id']);
                    return $payload;
                }
            )->all();

            unset($source['id']);
            $source['quotation_no'] = $source['quotation_no'] . '_R' . date('His');
            $source['status'] = 'DRAFT';
            $now = Quotation::nowString();
            $source['created_at'] = $now;
            $source['updated_at'] = $now;

            $quotation = $this->create($source);
            foreach ($items as $item) {
                $item['quotation_id'] = (int)$quotation->id;
                QuotationItem::query()->create(TenantScopeFilter::fill($item));
            }
            return $quotation->toArray();
        });
    }

    public function idRange(array $filters, ?array $allowedUserIds, int $offset, int $limit, ?string $sortBy = null, string $sortOrder = 'desc'): array
    {
        if ($limit <= 0) {
            return [];
        }

        $order = strtolower(trim($sortOrder)) === 'asc' ? 'asc' : 'desc';
        $query = Quotation::queryListPage($allowedUserIds);
        $this->applyFilters($query, $filters);

        return $query
            ->orderBy($this->sortColumn($sortBy), $order)
            ->offset(max(0, $offset))
            ->limit($limit)
            ->get(['q.id as id'])
            ->pluck('id')
            ->map(static fn ($id): int => (int)$id)
            ->all();
    }

    public function byIds(array $ids, ?array $allowedUserIds = null): array
    {
        if ($ids === []) {
            return [];
        }
        $rows = Quotation::queryListPage($allowedUserIds)
            ->whereIn('q.id', $ids)
            ->orderByDesc('q.id')
            ->select([
                'q.id',
                'q.folder_path',
                'q.quotation_no',
                'q.customer_id',
                'qi.total_qty',
                'qi.item_count',
                'q.trade_term_code',
                'q.valid_until',
                'q.currency_code',
                'q.exchange_rate',
                'q.receipt_method_code',
                'q.loading_port_code',
                'q.destination_port_code',
                'q.other_fee_amount',
                'q.discount_amount',
                'q.total_amount',
                'q.final_amount',
                'q.shuxing1',
                'q.shuxing2',
                'q.shuxing3',
                'q.shuxing4',
                'q.shuxing5',
                'q.shuxing6',
                'q.shuxing7',
                'q.shuxing8',
                'q.shuxing9',
                'q.shuxing10',
                'q.status',
                'q.remark',
                'q.created_at',
                'q.updated_at',
                'owner_user.nickname as owner_nickname',
                'owner_user.username as owner_username',
                'c.name_zh as customer_name',
            ])
            ->get()
            ->toArray();
        return $this->formatRows($rows);
    }

    public function printRowsByIds(array $ids, ?array $allowedUserIds = null): array
    {
        $rows = $this->byIds($ids, $allowedUserIds);
        if ($rows === []) {
            return [];
        }

        $items = QuotationItem::query()
            ->from('quotation_items as qi')
            ->leftJoin('products as p', 'p.id', '=', 'qi.product_id')
            ->whereIn('qi.quotation_id', array_column($rows, 'id'))
            ->orderBy('qi.quotation_id')
            ->orderBy('qi.id')
            ->get([
                'qi.quotation_id',
                'p.product_no',
                'p.sku_no',
                'p.name_en',
                'qi.unit_code',
                'qi.spec_en',
                'qi.unit_price',
                'qi.quantity',
                'qi.amount',
                'qi.remark',
            ])
            ->groupBy('quotation_id')
            ->map(static fn ($group): array => $group->toArray())
            ->all();

        return array_map(function (array $row) use ($items): array {
            $row['items'] = $items[$row['id']] ?? [];
            return $row;
        }, $rows);
    }

    private function formatRows(array $items): array
    {
        foreach ($items as &$item) {
            $ownerName = $this->displayName(
                (string)($item['owner_nickname'] ?? ''),
                (string)($item['owner_username'] ?? ''),
                '管理员'
            );
            $item['product_summary'] = Quotation::productSummaryText(
                (float)($item['total_qty'] ?? 0),
                (int)($item['item_count'] ?? 0)
            );
            $item['status_text'] = Quotation::statusText((string)($item['status'] ?? ''));
            $item['exchange_rate'] = Quotation::formatNumber((float)($item['exchange_rate'] ?? 0));
            $item['other_fee_amount'] = Quotation::formatMoney($item['other_fee_amount'] ?? '0');
            $item['discount_amount'] = Quotation::formatMoney($item['discount_amount'] ?? '0');
            $item['total_amount'] = Quotation::formatMoney($item['total_amount'] ?? '0');
            $item['final_amount'] = Quotation::formatMoney($item['final_amount'] ?? '0');
            $item['created_by'] = $ownerName;
            $item['updated_by'] = $ownerName;
            $item['operation_text'] = '编辑';
        }
        unset($item);
        return $items;
    }

    private function applyFilters($query, array $filters): void
    {
        $quotationNo = trim((string)($filters['bianhao'] ?? ''));
        if ($quotationNo !== '') {
            $query->where('q.quotation_no', 'like', '%' . $quotationNo . '%');
        }

        $customerKeyword = trim((string)($filters['custom_key'] ?? ''));
        if ($customerKeyword !== '') {
            $query->where(function ($builder) use ($customerKeyword): void {
                $builder->where('c.customer_no', 'like', '%' . $customerKeyword . '%')
                    ->orWhere('c.name_zh', 'like', '%' . $customerKeyword . '%');
            });
        }

        $validUntil = trim((string)($filters['riqi'] ?? ''));
        if ($validUntil !== '') {
            $query->whereDate('q.valid_until', $validUntil);
        }
    }

    private function displayName(string $nickname, string $username, string $fallback): string
    {
        $name = trim($nickname);
        if ($name !== '') {
            return $name;
        }

        $name = trim($username);
        return $name !== '' ? $name : $fallback;
    }

    private function sortColumn(?string $sortBy): string
    {
        $key = trim((string)$sortBy);
        return self::SORT_MAP[$key] ?? 'q.id';
    }
}
