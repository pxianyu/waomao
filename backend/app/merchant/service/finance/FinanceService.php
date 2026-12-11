<?php

declare(strict_types=1);

namespace app\merchant\service\finance;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\service\BaseService;
use app\service\Money;
use app\merchant\model\SalesOrder;
use app\merchant\model\User;
use app\merchant\repository\finance\FinancePurchasePaidRepository;
use app\merchant\repository\finance\FinancePurchasePayableRepository;
use app\merchant\repository\finance\FinanceReceivedPaymentRepository;
use app\merchant\repository\finance\FinanceReceivableRepository;
use app\merchant\repository\finance\FinanceRepository;
use app\merchant\repository\finance\SalesPaidPageRepository;
use app\merchant\repository\finance\SalesPayablePageRepository;

class FinanceService extends BaseService
{
    /** 采购已付款查询与操作使用的商户权限。 */
    private const string PAGE_PURCHASE_PAID = 'waimao.page.cw_caigou_yifukuan_list';
    /** 销售已收款查询与操作使用的商户权限。 */
    private const string PAGE_SALES_RECEIVED = 'waimao.page.cw_xiaoshou_yishoukuan_list';
    /** 销售应付款查询与操作使用的商户权限。 */
    private const string PAGE_SALES_PAYABLE = 'waimao.page.cw_xiaoshou_yingfukuan_list';
    /** 销售已付款查询与操作使用的商户权限。 */
    private const string PAGE_SALES_PAID = 'waimao.page.cw_xiaoshou_yifukuan_list';

    public function receivablePage(PaginationDTO $pageQuery, int $currentUserId, array $filters = []): array
    {
        return (new FinanceReceivableRepository())->receivablePage($pageQuery, $this->dataScopeUserIds($currentUserId), $filters);
    }

    public function receivablePaymentPage(PaginationDTO $pageQuery, int $currentUserId, array $filters = []): array
    {
        return (new FinanceReceivedPaymentRepository())->receivablePaymentPage(
            $pageQuery,
            $this->dataScopeUserIds($currentUserId, self::PAGE_SALES_RECEIVED),
            $filters
        );
    }

    public function exportReceivableCurrent(PaginationDTO $pageQuery, array $filters, int $currentUserId): array
    {
        return (new SalesReceivableExportService())->exportCurrent($pageQuery, $filters, $currentUserId);
    }

    public function exportReceivableSelected(string $idsRaw, int $currentUserId): array
    {
        return (new SalesReceivableExportService())->exportSelected($idsRaw, $currentUserId);
    }

    public function exportReceivableAll(array $filters, int $currentUserId): array
    {
        return (new SalesReceivableExportService())->exportAll($filters, $currentUserId);
    }

    public function payablePage(PaginationDTO $pageQuery, string $sourceType, int $currentUserId, array $filters = []): array
    {
        if (strtoupper($sourceType) === 'SALES') {
            $allowedUserIds = $this->dataScopeUserIds($currentUserId, self::PAGE_SALES_PAYABLE);
            return (new SalesPayablePageRepository())->page($pageQuery, $allowedUserIds, $filters);
        }

        $allowedUserIds = $this->dataScopeUserIds($currentUserId);
        return (new FinancePurchasePayableRepository())->payablePage($pageQuery, $allowedUserIds, $filters);
    }

    public function payablePaymentPage(PaginationDTO $pageQuery, string $sourceType, int $currentUserId, array $filters = []): array
    {
        if (strtoupper($sourceType) === 'SALES') {
            $allowedUserIds = $this->dataScopeUserIds($currentUserId, self::PAGE_SALES_PAID);
            return (new SalesPaidPageRepository())->page($pageQuery, $allowedUserIds, $filters);
        }

        $allowedUserIds = $this->dataScopeUserIds($currentUserId, self::PAGE_PURCHASE_PAID);
        return (new FinancePurchasePaidRepository())->payablePaymentPage($pageQuery, $allowedUserIds, $filters);
    }

    public function profitPage(PaginationDTO $pageQuery, int $currentUserId, array $filters = []): array
    {
        return (new OrderProfitService())->page($pageQuery, $currentUserId, $filters);
    }

    public function commissionUserOptions(): array
    {
        return User::query()
            ->orderBy('id')
            ->get(['id', 'nickname', 'username'])
            ->map(static fn (User $user): array => [
                'id' => (int)$user->id,
                'name' => SalesOrder::displayName(
                    (string)$user->nickname,
                    (string)$user->username,
                    '管理员'
                ),
            ])->all();
    }

    public function createSalesReceipt(int $receivableId, string $amount, int $userId): array
    {
        $amount = Money::format($amount);
        if ($receivableId <= 0 || !Money::gt($amount, '0')) {
            throw new BusinessException('收款参数错误');
        }

        return (new FinanceRepository())->createReceipt(
            $receivableId,
            $amount,
            $userId,
            $this->dataScopeUserIds($userId, self::PAGE_SALES_RECEIVED),
            'SALES'
        );
    }

    public function createPurchasePayment(int $payableId, string $amount, int $userId): array
    {
        $amount = Money::format($amount);
        if ($payableId <= 0 || !Money::gt($amount, '0')) {
            throw new BusinessException('付款参数错误');
        }

        return (new FinanceRepository())->createPayment(
            $payableId,
            $amount,
            $userId,
            $this->dataScopeUserIds($userId, self::PAGE_PURCHASE_PAID),
            'PURCHASE'
        );
    }

    public function createSalesPayment(int $payableId, string $amount, int $userId): array
    {
        $amount = Money::format($amount);
        if ($payableId <= 0 || !Money::gt($amount, '0')) {
            throw new BusinessException('付款参数错误');
        }

        return (new FinanceRepository())->createSalesPayment(
            $payableId,
            $amount,
            $userId,
            $this->dataScopeUserIds($userId, self::PAGE_SALES_PAID)
        );
    }

    public function deletePurchasePayments(string $idsRaw, int $userId): int
    {
        return (new FinanceRepository())->deletePayablePayments(
            $this->paymentIds($idsRaw),
            $this->dataScopeUserIds($userId, self::PAGE_PURCHASE_PAID),
            'PURCHASE'
        );
    }

    public function deleteSalesPayments(string $idsRaw, int $userId): int
    {
        return (new FinanceRepository())->deletePayablePayments(
            $this->paymentIds($idsRaw),
            $this->dataScopeUserIds($userId, self::PAGE_SALES_PAID),
            'SALES'
        );
    }

    public function deleteSalesReceipts(string $idsRaw, int $userId): int
    {
        return (new FinanceRepository())->deleteReceivablePayments(
            $this->paymentIds($idsRaw),
            $this->dataScopeUserIds($userId, self::PAGE_SALES_RECEIVED),
            'SALES'
        );
    }

    private function paymentIds(string $idsRaw): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', explode(',', $idsRaw)),
            static fn (int $id): bool => $id > 0
        )));
        if ($ids === []) {
            throw new BusinessException('请先勾选记录');
        }

        return $ids;
    }

}
