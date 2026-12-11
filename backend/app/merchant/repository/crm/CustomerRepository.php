<?php

declare(strict_types=1);

namespace app\merchant\repository\crm;

use app\dealer\service\sales\DealerOrderService;
use app\dto\PaginationDTO;
use app\merchant\model\Receivable;
use app\merchant\service\auth\CurrentUserContext;
use Illuminate\Database\Eloquent\Builder;
use app\repository\BaseRepository;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\model\Customer;
use app\merchant\support\TenantScope;
use support\Db;

class CustomerRepository extends BaseRepository
{
    /** 快捷跟进日期筛选支持的时间范围，单位为天。 */
    private const array QUICK_FOLLOW_DAYS = [
        '1' => 3,
        '2' => 7,
        '3' => 30,
    ];

    /** 列表允许使用的排序键及对应数据库列。 */
    private const array SORT_COLUMN_MAP = [
        'id' => 'c.id',
        'customer_no' => 'c.customer_no',
        'follow_status_name' => 'progress_dict.dict_label',
        'name_zh' => 'c.name_zh',
        'country_name' => 'country_dict.dict_label',
        'current_time' => 'current_time_sort',
        'current_time_text' => 'current_time_sort',
        'email' => 'c.email',
        'created_at' => 'c.created_at',
        'contact_name' => 'c.contact_name',
        'source_name' => 'source_dict.dict_label',
        'category_name' => 'cc.name',
        'last_follow_at' => 'lfd.follow_at',
        'phone' => 'phone_sort',
        'whatsapp' => 'whatsapp_sort',
        'owner_name' => 'owner_sort',
        'updated_by_name' => 'updated_by_sort',
        'updated_at' => 'c.updated_at',
        'latest_follow_at' => 'lfd.follow_at',
    ];

    protected function modelClass(): string
    {
        return Customer::class;
    }

    /** 分页查询客户。经营数据按订单与收款权限独立投影。 */
    public function page(PaginationDTO $pageQuery, bool $isPublicPool, array $filters = [], ?array $allowedUserIds = null): array
    {
        $query = Customer::queryListBase($isPublicPool);
        if (!$isPublicPool) {
            DataScopeFilter::apply($query, $allowedUserIds, 'c.owner_user_id');
        }
        $this->applyFilters($query, $filters);
        $query->select($this->listSelectColumns());
        if (!empty($filters['dealer_view'])) {
            $this->applyDealerActivity($query, $filters['dealer_focus']);
        }
        $total = (int)(clone $query)->distinct('c.id')->count('c.id');
        $sortColumn = self::SORT_COLUMN_MAP[trim((string)$pageQuery->sortBy)] ?? 'c.customer_no';
        $items = $query
            ->orderBy($sortColumn, $pageQuery->sortOrder)
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get()
            ->toArray();

        return ['items' => $this->mapRows($items), 'total' => $total];
    }

    /** 经营列和快捷筛选沿用订单列表及收款页面的授权。 */
    public static function dealerActivityAccess(): array
    {
        return [
            'orders' => CurrentUserContext::canAny(['waimao.page.dealer_orders.view'])
                && CurrentUserContext::canAny(['waimao.menu.DmsOrders']),
            'balances' => CurrentUserContext::canAny(['waimao.page.dealer_orders.settle'])
                && CurrentUserContext::canAny(['waimao.menu.DmsPayments']),
        ];
    }

    /** 列表统计与快捷筛选使用相同订单范围，待回款只认已记账应收。 */
    public function applyDealerActivity(Builder $query, string $focus): void
    {
        $tenantId = CurrentUserContext::tenantId();
        if ($focus === 'follow') {
            $query->where('c.owner_user_id', CurrentUserContext::userId())
                ->where(static function ($follow): void {
                    $follow->whereNull('lfd.id')->orWhere('cr.remind_at', '<=', date('Y-m-d 23:59:59'));
                });
        }
        if (in_array($focus, ['pending', 'active', 'disabled'], true)) {
            $query->where('c.dealer_status', strtoupper($focus));
        }
        $access = self::dealerActivityAccess();
        if (($focus === 'inactive' && !$access['orders']) || ($focus === 'unpaid' && !$access['balances'])) {
            $query->whereIn('c.id', []);
        }
        if (!$access['orders'] && !$access['balances']) {
            return;
        }
        $orders = (new DealerOrderService())->merchantOrders();
        if ($access['orders']) {
            $active = (clone $orders)->whereColumn('sales_orders.customer_id', 'c.id')
                ->whereNotIn('sales_status_code', ['DEALER_CANCELLED', 'DEALER_REJECTED']);
            $query->addSelect([
                'dealer_last_order_date' => (clone $active)->selectRaw('MAX(order_date)'),
                'dealer_month_amount' => (clone $active)->whereBetween('order_date', [date('Y-m-01'), date('Y-m-t')])
                    ->selectRaw('COALESCE(SUM(final_amount), 0)'),
            ]);
            if ($focus === 'inactive') {
                $query->whereNotExists($active->where('order_date', '>=', date('Y-m-d', strtotime('-30 days')))->select('id')->toBase());
            }
        }
        if ($access['balances']) {
            $shipments = Db::table('dealer_shipments')->where('tenant_id', $tenantId)
                ->whereIn('order_id', $orders->select('sales_orders.id'))->select('id');
            $unpaid = Receivable::query()->where([
                'receivables.tenant_id' => $tenantId, 'source_type' => 'DEALER_SHIPMENT',
            ])->whereColumn('receivables.customer_id', 'c.id')->whereNull('receivables.deleted_at')
                ->whereColumn('received_amount', '<', 'total_amount')->whereIn('source_id', $shipments);
            $query->addSelect(['dealer_unpaid_amount' => (clone $unpaid)->selectRaw('COALESCE(SUM(total_amount - received_amount), 0)')]);
            if ($focus === 'unpaid') {
                $query->whereExists($unpaid->select('id')->toBase());
            }
        }
    }

    public function duplicateCandidates(array $filters, bool $fuzzy, ?array $allowedUserIds = null): array
    {
        $query = Customer::queryDuplicateCandidates($filters, $fuzzy);
        DataScopeFilter::apply($query, $allowedUserIds, 'c.owner_user_id');

        return $query
            ->orderByDesc('c.updated_at')
            ->orderByDesc('c.id')
            ->limit(50)
            ->get([
                'c.id',
                'c.customer_no',
                'c.name_zh',
                'c.name_en',
                'c.contact_name',
                'c.email',
                'c.phone',
                'c.mobile',
                'c.whatsapp',
                'c.owner_user_id',
                'owner_user.nickname as owner_nickname',
                'owner_user.username as owner_username',
            ])
            ->map(static fn(Customer $customer): array => CustomerRowFormatter::mapDuplicateRow($customer->toArray()))
            ->toArray();
    }

    public function batchClaimFromPool(array $ids, int $userId): int
    {
        $now = Customer::nowString();

        return (int)$this->query()
            ->whereIn('id', $ids)
            ->where('is_public_pool', 1)
            ->update([
                'is_public_pool' => 0,
                'owner_user_id' => $userId,
                'updated_by' => $userId,
                'updated_at' => $now,
            ]);
    }

    public function exportRows(array $filters, ?PaginationDTO $pageQuery, ?array $allowedUserIds = null): array
    {
        $query = Customer::queryListBase(false);
        DataScopeFilter::apply($query, $allowedUserIds, 'c.owner_user_id');
        $this->applyFilters($query, $filters);
        $query->select($this->listSelectColumns());
        if (!empty($filters['dealer_view'])) {
            $this->applyDealerActivity($query, $filters['dealer_focus']);
        }

        if ($pageQuery !== null) {
            $sortColumn = self::SORT_COLUMN_MAP[trim((string)$pageQuery->sortBy)] ?? 'c.customer_no';
            $query->orderBy($sortColumn, $pageQuery->sortOrder)
                ->offset($pageQuery->offset())
                ->limit($pageQuery->limit);
        } else {
            $query->orderByDesc('c.id');
        }

        return $this->mapRows($query->get()->toArray());
    }

    public function byIds(array $ids, ?array $allowedUserIds = null): array
    {
        if ($ids === []) {
            return [];
        }

        $query = Customer::queryListBase(false)->whereIn('c.id', $ids);
        DataScopeFilter::apply($query, $allowedUserIds, 'c.owner_user_id');
        $rows = $this->mapRows($query->orderByDesc('c.id')->get($this->listSelectColumns())->toArray());
        $map = [];
        foreach ($rows as $row) {
            $map[(int)($row['id'] ?? 0)] = $row;
        }

        $result = [];
        foreach ($ids as $id) {
            if (isset($map[$id])) {
                $result[] = $map[$id];
            }
        }
        return $result;
    }

    private function applyFilters($query, array $filters): void
    {
        $keyword = trim((string)($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            $this->applyKeywordFilter($query, $keyword);
        }

        $this->applyExactFilter($query, 'c.follow_status_code', $filters['follow_status_code'] ?? $filters['jindu'] ?? '');
        $this->applyExactFilter($query, 'c.dealer_status', $filters['dealer_status'] ?? '');
        if (($filters['dealer_price_level_id'] ?? '') === '0') {
            $query->whereNull('c.dealer_price_level_id');
        } else {
            $this->applyExactFilter($query, 'c.dealer_price_level_id', $filters['dealer_price_level_id'] ?? '');
        }
        $this->applyExactFilter($query, 'c.owner_user_id', $filters['owner_user_id'] ?? $filters['suoshuren'] ?? '');
        $this->applyExactFilter($query, 'c.category_id', $filters['type_id'] ?? '');
        $this->applyLikeFilter($query, 'c.name_zh', $filters['name'] ?? '');
        $this->applyLikeFilter($query, 'c.customer_no', $filters['customer_no'] ?? '');
        $this->applyCustomerOrContactFilter($query, 'name', $filters['contact'] ?? '');
        $this->applyCustomerOrContactFilter($query, 'email', $filters['email'] ?? '');
        $this->applyCustomerOrContactFilter($query, 'phone', $filters['phone'] ?? $filters['tel'] ?? '');
        $this->applyLikeFilter($query, 'c.address', $filters['address'] ?? '');
        $this->applyExactFilter($query, 'c.source_code', $filters['source_code'] ?? '');
        $this->applyExactFilter($query, 'c.country_code', $filters['country_code'] ?? '');
        $this->applyLikeFilter($query, 'c.whatsapp', $filters['whatsapp'] ?? '');
        $this->applyLikeFilter($query, 'c.remark', $filters['remark'] ?? '');
        $this->applyLikeFilter($query, 'progress_dict.dict_label', $filters['follow_status_name'] ?? '');
        $this->applyLikeFilter($query, 'country_dict.dict_label', $filters['country'] ?? '');
        $this->applyOwnerNameFilter($query, $filters['owner_name'] ?? '');
        $this->applyCreatedAtFilter($query, $filters['created_start'] ?? '', $filters['created_end'] ?? '');
        $this->applyQuickFollowFilter($query, (string)($filters['newgenzongtime'] ?? ''));
    }

    private function applyKeywordFilter($query, string $keyword): void
    {
        $query->where(static function ($builder) use ($keyword): void {
            $like = '%' . $keyword . '%';
            $builder->where('c.customer_no', 'like', $like)
                ->orWhere('c.name_zh', 'like', $like)
                ->orWhere('c.name_en', 'like', $like)
                ->orWhere('c.email', 'like', $like)
                ->orWhere('c.phone', 'like', $like)
                ->orWhere('c.mobile', 'like', $like)
                ->orWhere('c.contact_name', 'like', $like);
        });
    }

    private function applyQuickFollowFilter($query, string $quickType): void
    {
        $days = self::QUICK_FOLLOW_DAYS[$quickType] ?? 0;
        if ($days <= 0) {
            return;
        }

        $cutoff = date('Y-m-d H:i:s', strtotime('-' . $days . ' days'));
        $query->whereRaw('COALESCE(lfd.follow_at, c.last_follow_at, c.created_at) <= ?', [$cutoff]);
    }

    private function applyCustomerOrContactFilter($query, string $field, mixed $value): void
    {
        $text = trim((string)$value);
        if ($text === '') {
            return;
        }

        $customerColumns = match ($field) {
            'name' => ['c.contact_name'],
            'email' => ['c.email'],
            'phone' => ['c.phone', 'c.mobile'],
            default => [],
        };
        $contactColumn = match ($field) {
            'name' => 'contact_search.name',
            'email' => 'contact_search.email',
            'phone' => 'contact_search.phone',
            default => '',
        };
        if ($contactColumn === '') {
            return;
        }

        $like = '%' . $text . '%';
        $query->where(static function ($builder) use ($customerColumns, $contactColumn, $like): void {
            foreach ($customerColumns as $index => $column) {
                $index === 0 ? $builder->where($column, 'like', $like) : $builder->orWhere($column, 'like', $like);
            }
            $builder->orWhereExists(static function ($contactQuery) use ($contactColumn, $like): void {
                $contactQuery->selectRaw('1')
                    ->from('customer_contacts as contact_search')
                    ->whereColumn('contact_search.customer_id', 'c.id')
                    ->whereNull('contact_search.deleted_at')
                    ->where($contactColumn, 'like', $like);
                TenantScope::apply($contactQuery, 'contact_search.tenant_id');
            });
        });
    }

    private function applyCreatedAtFilter($query, mixed $start, mixed $end): void
    {
        $startText = trim((string)$start);
        $endText = trim((string)$end);
        if ($startText !== '') {
            $query->where('c.created_at', '>=', $startText . (strlen($startText) <= 10 ? ' 00:00:00' : ''));
        }
        if ($endText !== '') {
            $query->where('c.created_at', '<=', $endText . (strlen($endText) <= 10 ? ' 23:59:59' : ''));
        }
    }

    private function applyExactFilter($query, string $column, mixed $value): void
    {
        $text = trim((string)$value);
        if ($text === '') {
            return;
        }

        $query->where($column, $text);
    }

    private function applyLikeFilter($query, string $column, mixed $value): void
    {
        $text = trim((string)$value);
        if ($text === '') {
            return;
        }

        $query->where($column, 'like', '%' . $text . '%');
    }

    private function applyOwnerNameFilter($query, mixed $value): void
    {
        $text = trim((string)$value);
        if ($text === '') {
            return;
        }

        $query->where(static function ($builder) use ($text): void {
            $like = '%' . $text . '%';
            $builder->where('owner_user.nickname', 'like', $like)
                ->orWhere('owner_user.username', 'like', $like);
        });
    }

    private function listSelectColumns(): array
    {
        return [
            'c.id',
            'c.customer_no',
            'c.dealer_status',
            'dealer_level.name as dealer_price_level_name',
            'c.dealer_sales_region',
            'c.name_zh',
            'c.country_code',
            'country_dict.dict_label as country_name',
            'country_dict.country_time_offset',
            'c.source_code',
            'source_dict.dict_label as source_name',
            'c.follow_status_code',
            'progress_dict.dict_label as follow_status_name',
            'c.category_id',
            'cc.name as category_name',
            'c.contact_name',
            'c.phone',
            'c.mobile',
            'c.whatsapp',
            'c.email',
            'c.website',
            'c.folder_path',
            'c.is_public_pool',
            'c.owner_user_id',
            'owner_user.nickname as owner_nickname',
            'owner_user.username as owner_username',
            Db::raw("COALESCE(NULLIF(owner_user.nickname, ''), owner_user.username, '') as owner_sort"),
            'c.remark',
            'c.address',
            'lfd.follow_at as latest_follow_at',
            'lfd.content as latest_follow_content',
            'c.last_follow_at',
            'c.next_follow_at',
            'cr.remind_at as reminder_at',
            'cr.content as reminder_content',
            'c.created_at',
            'c.updated_by',
            'updated_user.nickname as updated_nickname',
            'updated_user.username as updated_username',
            Db::raw("COALESCE(NULLIF(updated_user.nickname, ''), updated_user.username, '') as updated_by_sort"),
            'c.updated_at',
            Db::raw("CAST(COALESCE(country_dict.country_time_offset, '0') AS DECIMAL(5,2)) as current_time_sort"),
            Db::raw("COALESCE(NULLIF(c.phone, ''), c.mobile, '') as phone_sort"),
            Db::raw("COALESCE(NULLIF(c.whatsapp, ''), NULLIF(c.phone, ''), c.mobile, '') as whatsapp_sort"),
        ];
    }

    private function mapRows(array $rows): array
    {
        return CustomerRowFormatter::mapListRows($rows);
    }
}
