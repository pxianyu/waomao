<?php

declare(strict_types=1);

namespace app\merchant\service\crm;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\service\BaseService;
use app\merchant\model\CustomerFollowLog;
use app\merchant\model\Quotation;
use app\merchant\model\SalesOrder;
use app\merchant\model\User;
use app\merchant\repository\crm\CustomerCategoryRepository;
use app\merchant\repository\crm\CustomerFollowLogRepository;
use app\merchant\repository\crm\CustomerRepository;
use app\merchant\repository\crm\DictRepository;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\support\TenantScope;
use support\Db;

class CustomerService extends BaseService
{
    /** 客户查询与操作使用的商户权限。 */
    private const string PAGE_CUSTOMER_LIST = 'waimao.page.custom_list';

    public function list(PaginationDTO $pageQuery, bool $isPublicPool, int $currentUserId, array $filters = []): array
    {
        return (new CustomerRepository())->page(
            $pageQuery,
            $isPublicPool,
            $filters,
            $this->dataScopeUserIds($currentUserId, self::PAGE_CUSTOMER_LIST)
        );
    }

    public function duplicateCheck(array $filters, bool $fuzzy, int $currentUserId): array
    {
        $normalized = $this->normalizeDuplicateFilters($filters);
        if ($normalized === []) {
            throw new BusinessException('请至少填入一项信息!');
        }

        $items = (new CustomerRepository())->duplicateCandidates(
            $normalized,
            $fuzzy,
            $this->dataScopeUserIds($currentUserId, self::PAGE_CUSTOMER_LIST)
        );
        return [
            'items' => $items,
            'message' => $items === []
                ? '未发现有重复客户信息 !'
                : $this->buildDuplicateMessage($normalized, $items, $fuzzy),
        ];
    }

    public function batchClaimFromPool(array $ids, int $userId): int
    {
        if ($ids === []) {
            throw new BusinessException('请选择要领取的客户');
        }

        return (new CustomerRepository())->batchClaimFromPool($ids, $userId);
    }

    public function addFollow(int $customerId, string $content, string $methodCode, ?string $remindAt, int $userId): void
    {
        if ($content === '') {
            throw new BusinessException('跟进内容不能为空');
        }

        $now = CustomerFollowLog::nowString();
        $this->transaction(function () use ($customerId, $content, $methodCode, $remindAt, $userId, $now): void {
            (new CustomerFollowLogRepository())->create([
                'customer_id' => $customerId,
                'follow_method_code' => $methodCode,
                'content' => $content,
                'remind_at' => $remindAt,
                'follow_at' => $now,
                'created_by' => $userId,
                'created_at' => $now,
            ]);
            (new CustomerRepository())->updateById($customerId, ['last_follow_at' => $now, 'next_follow_at' => $remindAt]);
        });
    }

    public function sourceList(): array
    {
        return (new DictRepository())->itemsByCode('CUSTOMER_SOURCE');
    }

    public function progressList(): array
    {
        return (new DictRepository())->itemsByCode('FOLLOW_STATUS');
    }

    public function followMethodList(): array
    {
        return (new DictRepository())->itemsByCode('FOLLOW_METHOD');
    }

    public function countryList(): array
    {
        return (new DictRepository())->itemsByCode('COUNTRY');
    }

    public function dictPage(string $scene, PaginationDTO $pageQuery, array $filters): array
    {
        $config = $this->dictConfig($scene);
        return (new DictRepository())->page($config['dict_code'], $pageQuery, $filters, $config);
    }

    public function dictFind(string $scene, int $id): ?array
    {
        $config = $this->dictConfig($scene);
        return (new DictRepository())->find($config['dict_code'], $id, $config);
    }

    public function dictSave(string $scene, array $payload, string $username): void
    {
        $config = $this->dictConfig($scene);
        (new DictRepository())->save($config['dict_code'], $config, $payload, $username);
    }

    public function dictDelete(string $scene, string $ids): bool
    {
        $idList = array_filter(array_map('intval', explode(',', $ids)));
        $config = $this->dictConfig($scene);
        return (new DictRepository())->delete(
            $config['dict_code'],
            $idList,
            (bool)($config['allow_empty'] ?? false)
        );
    }

    public function dictSetProperty(string $scene, int $id, string $field, string $value): bool
    {
        $config = $this->dictConfig($scene);
        return (new DictRepository())->saveCustomProperty($config['dict_code'], $id, $field, $value);
    }

    public function dictMeta(string $scene): array
    {
        return $this->dictConfig($scene);
    }

    public function customerTypeTree(): array
    {
        return (new CustomerCategoryRepository())->tree();
    }

    public function customerTypePage(PaginationDTO $pageQuery, array $filters): array
    {
        return (new CustomerCategoryRepository())->page($pageQuery, $filters);
    }

    public function customerTypeFind(int $id): ?array
    {
        return (new CustomerCategoryRepository())->find($id);
    }

    public function customerTypeOptions(): array
    {
        $rows = (new CustomerCategoryRepository())->tree();
        $result = [['value' => '0', 'label' => '顶级']];
        $walk = function (array $nodes, string $prefix = '') use (&$walk, &$result): void {
            foreach ($nodes as $node) {
                $id = (int)($node['id'] ?? 0);
                $name = trim((string)($node['name'] ?? ''));
                if ($id <= 0 || $name === '') {
                    continue;
                }
                $result[] = ['value' => (string)$id, 'label' => $prefix . $name];
                $children = is_array($node['children'] ?? null) ? $node['children'] : [];
                $walk($children, $prefix . '├─');
            }
        };
        $walk($rows);
        return $result;
    }

    public function customerTypeSave(array $payload): void
    {
        $name = trim((string)($payload['name'] ?? ''));
        if ($name === '') {
            throw new BusinessException('分类名称不能为空');
        }

        $id = (int)($payload['id'] ?? 0);
        $parentId = (int)($payload['parent_id'] ?? 0);
        if ($id > 0 && $parentId === $id) {
            throw new BusinessException('上级分类不能是自己');
        }

        (new CustomerCategoryRepository())->save($payload);
    }

    public function customerTypeDelete(string $ids): bool
    {
        $idList = array_filter(array_map('intval', explode(',', $ids)));
        if ($idList === []) {
            throw new BusinessException('请选择要删除的分类');
        }
        return (new CustomerCategoryRepository())->delete(array_values($idList));
    }

    public function overview(int $customerId, int $currentUserId): array
    {
        if ($customerId <= 0) {
            throw new BusinessException('客户不存在');
        }

        $crudService = new CustomerCrudService();
        $detail = $crudService->detail($customerId, $currentUserId);
        $updatedBy = (int)($detail['updated_by'] ?? 0);
        $detail['updated_by_name'] = $this->userNames([$updatedBy])[$updatedBy] ?? '无';
        $contacts = (new CustomerContactService())->list($customerId, $currentUserId);
        $follows = (new CustomerEngagementService())->followLogRows($customerId, $currentUserId);
        $transfers = Db::table('customer_owner_transfers')->where('customer_id', $customerId);
        TenantScope::apply($transfers);
        $transfers = $transfers->orderByDesc('id')->limit(50)->get([
            'id', 'previous_owner_id', 'owner_id', 'operator_id', 'reason', 'created_at',
        ]);
        $names = $this->userNames($transfers->pluck('previous_owner_id')
            ->merge($transfers->pluck('owner_id'))->merge($transfers->pluck('operator_id'))->all());
        foreach ($transfers as $transfer) {
            $transfer->previous_owner = $transfer->previous_owner_id === null
                ? '未分配' : ($names[$transfer->previous_owner_id] ?? '员工 #' . $transfer->previous_owner_id);
            $transfer->owner = $names[$transfer->owner_id] ?? '员工 #' . $transfer->owner_id;
            $transfer->operator = $names[$transfer->operator_id] ?? '员工 #' . $transfer->operator_id;
        }

        return [
            'detail' => $detail,
            'owner_transfers' => $transfers,
            'follows' => $follows,
            'contacts' => $contacts['items'] ?? [],
            'quotations' => $this->customerQuotations(
                $customerId,
                $this->dataScopeUserIds($currentUserId, 'waimao.page.yw_baojiadan_list')
            ),
            'sales_orders' => $this->customerSalesOrders(
                $customerId,
                $this->dataScopeUserIds($currentUserId, 'waimao.page.yw_xiaoshoudingdan_list')
            ),
        ];
    }

    private function customerQuotations(int $customerId, ?array $allowedUserIds): array
    {
        $query = Quotation::queryByCustomer($customerId);
        DataScopeFilter::apply($query, $allowedUserIds, 'q.owner_user_id');
        $rows = $query
            ->orderByDesc('q.id')
            ->limit(100)
            ->get([
                'q.id',
                'q.quotation_no',
                'q.trade_term_code',
                'q.final_amount',
                'q.owner_user_id',
                'q.created_at',
            ]);
        $userNames = $this->userNames($rows->pluck('owner_user_id')->all());

        return $rows->map(static function (Quotation $row) use ($userNames): array {
                return [
                    'id' => (int)$row->id,
                    'quotation_no' => (string)$row->quotation_no,
                    'trade_term_code' => (string)$row->trade_term_code,
                    'final_amount' => Quotation::formatMoney($row->final_amount ?? '0'),
                    'updated_by_name' => $userNames[(int)$row->owner_user_id] ?? '无',
                    'created_at' => (string)$row->created_at,
                ];
            })
            ->toArray();
    }

    private function customerSalesOrders(int $customerId, ?array $allowedUserIds): array
    {
        $query = SalesOrder::queryByCustomer($customerId);
        DataScopeFilter::apply($query, $allowedUserIds, 'so.owner_user_id');
        $rows = $query
            ->orderByDesc('so.id')
            ->limit(100)
            ->get([
                'so.id',
                'so.sales_no',
                'so.sales_status_code',
                'so.shipping_status',
                'so.payment_status',
                'so.trade_term_code',
                'so.final_amount',
                'so.owner_user_id',
                'so.created_at',
            ]);
        $userNames = $this->userNames($rows->pluck('owner_user_id')->all());

        return $rows->map(static function (SalesOrder $row) use ($userNames): array {
                return [
                    'id' => (int)$row->id,
                    'sales_no' => (string)$row->sales_no,
                    'sales_status_text' => SalesOrder::orderStageText(
                        (string)$row->sales_status_code,
                        (string)$row->shipping_status,
                        (string)$row->payment_status,
                        0,
                        0
                    ),
                    'trade_term_code' => (string)$row->trade_term_code,
                    'final_amount' => SalesOrder::formatMoney($row->final_amount ?? '0'),
                    'payment_status_text' => SalesOrder::paymentStatusText((string)$row->payment_status),
                    'updated_by_name' => $userNames[(int)$row->owner_user_id] ?? '无',
                    'created_at' => (string)$row->created_at,
                ];
            })
            ->toArray();
    }

    private function userNames(array $userIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        return User::queryNotDeleted('u')
            ->whereIn('u.id', $ids)
            ->get(['u.id', 'u.nickname', 'u.username'])
            ->mapWithKeys(static function (User $user): array {
                $name = trim((string)$user->nickname) ?: (trim((string)$user->username) ?: '无');
                return [(int)$user->id => $name];
            })
            ->all();
    }

    private function normalizeDuplicateFilters(array $filters): array
    {
        $result = [];
        foreach (['name', 'contact', 'email', 'phone', 'whatsapp'] as $field) {
            $value = trim((string)($filters[$field] ?? ''));
            if ($value !== '') {
                $result[$field] = $value;
            }
        }
        return $result;
    }

    private function buildDuplicateMessage(array $filters, array $items, bool $fuzzy): string
    {
        $labels = [
            'name' => '客户名称',
            'contact' => '联系人',
            'email' => '邮箱',
            'phone' => '电话',
            'whatsapp' => 'whatsapp',
        ];

        foreach (['name', 'contact', 'email', 'phone', 'whatsapp'] as $field) {
            $keyword = trim((string)($filters[$field] ?? ''));
            if ($keyword === '') {
                continue;
            }

            foreach ($items as $item) {
                if (!$this->duplicateFieldMatched($item, $field, $keyword, $fuzzy)) {
                    continue;
                }

                $owner = trim((string)($item['owner_name'] ?? ''));
                return $labels[$field] . '已经存在,所属人员：' . ($owner !== '' ? $owner : '无');
            }
        }

        $owner = trim((string)($items[0]['owner_name'] ?? ''));
        return '客户信息已经存在,所属人员：' . ($owner !== '' ? $owner : '无');
    }

    private function duplicateFieldMatched(array $item, string $field, string $keyword, bool $fuzzy): bool
    {
        $candidates = match ($field) {
            'name' => [(string)($item['name_zh'] ?? ''), (string)($item['name_en'] ?? '')],
            'contact' => [(string)($item['contact_name'] ?? '')],
            'email' => [(string)($item['email'] ?? '')],
            'phone' => [(string)($item['phone'] ?? ''), (string)($item['mobile'] ?? '')],
            'whatsapp' => [(string)($item['whatsapp'] ?? '')],
            default => [],
        };

        foreach ($candidates as $candidate) {
            $value = trim($candidate);
            if ($value === '') {
                continue;
            }

            if ($fuzzy) {
                if (stripos($value, $keyword) !== false) {
                    return true;
                }
                continue;
            }

            if ($value === $keyword) {
                return true;
            }
        }

        return false;
    }

    private function dictConfig(string $scene): array
    {
        return match ($scene) {
            'custom_laiyuan' => [
                'dict_code' => 'CUSTOMER_SOURCE',
                'title' => '客户来源',
                'fields' => ['beizhu'],
                'search_fields' => ['beizhu'],
                'default_sort' => ['column' => 'update_time', 'order' => 'desc'],
                'datetime_format' => 'customer_source_mixed',
                'with_audit' => true,
                'allow_empty' => false,
            ],
            'custom_jindu' => [
                'dict_code' => 'FOLLOW_STATUS',
                'title' => '跟进进度',
                'fields' => ['sort', 'color', 'beizhu'],
                'search_fields' => ['beizhu'],
                'default_sort' => ['column' => 'sort', 'order' => 'asc'],
                'datetime_format' => 'Y/n/j G:i:s',
                'with_audit' => true,
                'allow_empty' => false,
                'sort_range' => [1, 999],
                'color_required' => true,
                'max_lengths' => ['name' => 500, 'beizhu' => 500],
            ],
            'custom_genzongfangshi' => [
                'dict_code' => 'FOLLOW_METHOD',
                'title' => '跟踪方式',
                'fields' => ['beizhu'],
                'search_fields' => ['beizhu'],
                'default_sort' => ['column' => 'sort', 'order' => 'asc'],
                'datetime_format' => 'Y/n/j G:i:s',
                'with_audit' => true,
                'allow_empty' => false,
                'max_lengths' => ['name' => 500],
            ],
            'country' => [
                'dict_code' => 'COUNTRY',
                'title' => '国家',
                'fields' => ['ename', 'tel', 'time', 'beizhu'],
                'search_fields' => ['ename', 'tel', 'time', 'beizhu'],
                'default_sort' => ['column' => 'sort', 'order' => 'asc'],
                'datetime_format' => 'Y/n/j H:i:s',
                'with_audit' => false,
                'allow_empty' => false,
                'required_fields' => [
                    'ename' => '英文名称',
                    'tel' => '区号',
                    'time' => '时差',
                ],
                'field_patterns' => [
                    'tel' => ['/^\d+$/', '区号需要输入正确的数字'],
                    'time' => ['/^[+-]?\d+(?:\.\d)?$/', '时差需要输入正确的数字'],
                ],
                'max_lengths' => [
                    'name' => 500,
                    'ename' => 500,
                    'tel' => 500,
                    'time' => 500,
                    'beizhu' => 500,
                ],
            ],
            default => throw new BusinessException('不支持的字典场景'),
        };
    }
}
