<?php

declare(strict_types=1);

namespace app\merchant\service\finance;

use app\service\ExcelService;
use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\merchant\repository\support\TenantScopeFilter;
use app\merchant\service\finance\FinanceService;

final class FinanceExportService
{
    /** 本导出入口单批处理的最大记录数。 */
    private const int EXPORT_LIMIT = 200;

    public function exportPayload(
        string $scene,
        string $scope,
        PaginationDTO $pageQuery,
        array $filters,
        array $selectedIds,
        int $currentUserId,
        string $num1 = '',
        string $num2 = ''
    ): array {
        if (!in_array($scene, [
            'purchase-payables',
            'purchase-paid',
            'sales-receivables',
            'sales-receipts',
            'sales-payables',
            'sales-payments',
            'order-profits',
        ], true)) {
            throw new BusinessException('导出场景无效');
        }
        if (!in_array($scope, ['current', 'selected', 'all'], true)) {
            throw new BusinessException('导出范围无效');
        }

        return match ($scene) {
            'purchase-payables' => match ($scope) {
                'current' => $this->exportCurrent($pageQuery, $filters, $currentUserId),
                'selected' => $this->exportSelected($selectedIds, $filters, $currentUserId),
                'all' => $this->exportAll($filters, $currentUserId, $num1, $num2),
            },
            'purchase-paid' => match ($scope) {
                'current' => $this->exportPaidCurrent($pageQuery, $filters, $currentUserId),
                'selected' => $this->exportPaidSelected($selectedIds, $filters, $currentUserId),
                'all' => $this->exportPaidAll($filters, $currentUserId, $num1, $num2),
            },
            'sales-receivables' => match ($scope) {
                'current' => (new FinanceService())->exportReceivableCurrent($pageQuery, $filters, $currentUserId),
                'selected' => (new FinanceService())->exportReceivableSelected(implode(',', $selectedIds), $currentUserId),
                'all' => (new FinanceService())->exportReceivableAll($filters, $currentUserId),
            },
            'sales-receipts' => match ($scope) {
                'current' => $this->exportReceivedCurrent($pageQuery, $filters, $currentUserId),
                'selected' => $this->exportReceivedSelected($selectedIds, $filters, $currentUserId),
                'all' => $this->exportReceivedAll($filters, $currentUserId, $num1, $num2),
            },
            'sales-payables' => match ($scope) {
                'current' => $this->exportSalesPayableCurrent($pageQuery, $filters, $currentUserId),
                'selected' => $this->exportSalesPayableSelected($selectedIds, $filters, $currentUserId),
                'all' => $this->exportSalesPayableAll($filters, $currentUserId, $num1, $num2),
            },
            'sales-payments' => match ($scope) {
                'current' => $this->exportSalesPaidCurrent($pageQuery, $filters, $currentUserId),
                'selected' => $this->exportSalesPaidSelected($selectedIds, $filters, $currentUserId),
                'all' => $this->exportSalesPaidAll($filters, $currentUserId, $num1, $num2),
            },
            'order-profits' => match ($scope) {
                'current' => $this->exportProfitCurrent($pageQuery, $filters, $currentUserId),
                'selected' => $this->exportProfitSelected($selectedIds, $filters, $currentUserId),
                'all' => $this->exportProfitAll($filters, $currentUserId),
            },
        };
    }

    public function exportCurrent(PaginationDTO $pageQuery, array $filters, int $currentUserId): array
    {
        $result = (new FinanceService())->payablePage($pageQuery, 'PURCHASE', $currentUserId, $filters);
        return $this->writeFile('purchase_payable_current', $result['items'] ?? []);
    }

    public function exportSelected(array $ids, array $filters, int $currentUserId): array
    {
        $selected = array_values(array_filter(array_map('intval', $ids)));
        if ($selected === []) {
            throw new BusinessException('请先选择后导出 !');
        }

        $result = (new FinanceService())->payablePage(new PaginationDTO(1, 5000, 'id', 'desc'), 'PURCHASE', $currentUserId, $filters);
        $rows = array_values(array_filter($result['items'] ?? [], static fn (array $item): bool => in_array((int)($item['id'] ?? 0), $selected, true)));
        if ($rows === []) {
            throw new BusinessException('未找到可导出的记录');
        }

        return $this->writeFile('purchase_payable_selected', $rows);
    }

    public function exportAll(array $filters, int $currentUserId, string $num1 = '', string $num2 = ''): array
    {
        $result = (new FinanceService())->payablePage(new PaginationDTO(1, 5000, 'id', 'desc'), 'PURCHASE', $currentUserId, $filters);
        $rows = $this->sliceRowsForExport((array)($result['items'] ?? []), $num1, $num2);
        return $this->writeFile('purchase_payable_all', $rows);
    }

    public function exportPaidCurrent(PaginationDTO $pageQuery, array $filters, int $currentUserId): array
    {
        $result = (new FinanceService())->payablePaymentPage($pageQuery, 'PURCHASE', $currentUserId, $filters);
        return $this->writePaidFile('purchase_paid_current', $result['items'] ?? []);
    }

    public function exportPaidSelected(array $ids, array $filters, int $currentUserId): array
    {
        $selected = array_values(array_filter(array_map('intval', $ids)));
        if ($selected === []) {
            throw new BusinessException('请先勾选记录');
        }

        $result = (new FinanceService())->payablePaymentPage(new PaginationDTO(1, 5000, 'id', 'desc'), 'PURCHASE', $currentUserId, $filters);
        $rows = array_values(array_filter($result['items'] ?? [], static fn (array $item): bool => in_array((int)($item['id'] ?? 0), $selected, true)));
        if ($rows === []) {
            throw new BusinessException('未找到可导出的记录');
        }

        return $this->writePaidFile('purchase_paid_selected', $rows);
    }

    public function exportPaidAll(array $filters, int $currentUserId, string $num1 = '', string $num2 = ''): array
    {
        $result = (new FinanceService())->payablePaymentPage(new PaginationDTO(1, 5000, 'id', 'desc'), 'PURCHASE', $currentUserId, $filters);
        $rows = $this->sliceRowsForExport((array)($result['items'] ?? []), $num1, $num2);
        return $this->writePaidFile('purchase_paid_all', $rows);
    }

    public function exportReceivedCurrent(PaginationDTO $pageQuery, array $filters, int $currentUserId): array
    {
        $result = (new FinanceService())->receivablePaymentPage($pageQuery, $currentUserId, $filters);
        return $this->writeReceivedFile('sales_received_current', $result['items'] ?? []);
    }

    public function exportReceivedSelected(array $ids, array $filters, int $currentUserId): array
    {
        $selected = array_values(array_filter(array_map('intval', $ids)));
        if ($selected === []) {
            throw new BusinessException('请先选择后导出 !');
        }

        $result = (new FinanceService())->receivablePaymentPage(new PaginationDTO(1, 5000, 'id', 'desc'), $currentUserId, $filters);
        $rows = array_values(array_filter($result['items'] ?? [], static fn (array $item): bool => in_array((int)($item['id'] ?? 0), $selected, true)));
        if ($rows === []) {
            throw new BusinessException('未找到可导出的记录');
        }

        return $this->writeReceivedFile('sales_received_selected', $rows);
    }

    public function exportReceivedAll(array $filters, int $currentUserId, string $num1 = '', string $num2 = ''): array
    {
        $result = (new FinanceService())->receivablePaymentPage(new PaginationDTO(1, 5000, 'id', 'desc'), $currentUserId, $filters);
        $rows = $this->sliceRowsForExport((array)($result['items'] ?? []), $num1, $num2);
        return $this->writeReceivedFile('sales_received_all', $rows);
    }

    public function exportSalesPayableCurrent(PaginationDTO $pageQuery, array $filters, int $currentUserId): array
    {
        $result = (new FinanceService())->payablePage($pageQuery, 'SALES', $currentUserId, $filters);
        return $this->writeSalesPayableFile('sales_payable_current', $result['items'] ?? []);
    }

    public function exportSalesPayableSelected(array $ids, array $filters, int $currentUserId): array
    {
        $selected = array_values(array_filter(array_map('intval', $ids)));
        if ($selected === []) {
            throw new BusinessException('请先选择后导出 !');
        }

        $result = (new FinanceService())->payablePage(new PaginationDTO(1, 5000, 'id', 'desc'), 'SALES', $currentUserId, $filters);
        $rows = array_values(array_filter($result['items'] ?? [], static fn (array $item): bool => in_array((int)($item['id'] ?? 0), $selected, true)));
        if ($rows === []) {
            throw new BusinessException('未找到可导出的记录');
        }

        return $this->writeSalesPayableFile('sales_payable_selected', $rows);
    }

    public function exportSalesPayableAll(array $filters, int $currentUserId, string $num1 = '', string $num2 = ''): array
    {
        $result = (new FinanceService())->payablePage(new PaginationDTO(1, 5000, 'id', 'desc'), 'SALES', $currentUserId, $filters);
        $rows = $this->sliceRowsForExport((array)($result['items'] ?? []), $num1, $num2);
        return $this->writeSalesPayableFile('sales_payable_all', $rows);
    }

    public function exportSalesPaidCurrent(PaginationDTO $pageQuery, array $filters, int $currentUserId): array
    {
        $result = (new FinanceService())->payablePaymentPage($pageQuery, 'SALES', $currentUserId, $filters);
        return $this->writeSalesPaidFile('sales_paid_current', $result['items'] ?? []);
    }

    public function exportSalesPaidSelected(array $ids, array $filters, int $currentUserId): array
    {
        $selected = array_values(array_filter(array_map('intval', $ids)));
        if ($selected === []) {
            throw new BusinessException('请先选择后导出 !');
        }

        $result = (new FinanceService())->payablePaymentPage(new PaginationDTO(1, 5000, 'id', 'desc'), 'SALES', $currentUserId, $filters);
        $rows = array_values(array_filter($result['items'] ?? [], static fn (array $item): bool => in_array((int)($item['id'] ?? 0), $selected, true)));
        if ($rows === []) {
            throw new BusinessException('未找到可导出的记录');
        }

        return $this->writeSalesPaidFile('sales_paid_selected', $rows);
    }

    public function exportSalesPaidAll(array $filters, int $currentUserId, string $num1 = '', string $num2 = ''): array
    {
        $result = (new FinanceService())->payablePaymentPage(new PaginationDTO(1, 5000, 'id', 'desc'), 'SALES', $currentUserId, $filters);
        $rows = $this->sliceRowsForExport((array)($result['items'] ?? []), $num1, $num2);
        return $this->writeSalesPaidFile('sales_paid_all', $rows);
    }

    public function exportProfitCurrent(PaginationDTO $pageQuery, array $filters, int $currentUserId): array
    {
        $result = (new FinanceService())->profitPage($pageQuery, $currentUserId, $filters);
        return $this->writeProfitFile('profit_current', $result['items'] ?? []);
    }

    public function exportProfitSelected(array $ids, array $filters, int $currentUserId): array
    {
        $selected = array_values(array_filter(array_map('intval', $ids)));
        if ($selected === []) {
            throw new BusinessException('请先勾选记录');
        }

        $result = (new FinanceService())->profitPage(new PaginationDTO(1, 5000, 'id', 'desc'), $currentUserId, $filters);
        $rows = array_values(array_filter($result['items'] ?? [], static fn (array $item): bool => in_array((int)($item['id'] ?? 0), $selected, true)));
        if ($rows === []) {
            throw new BusinessException('未找到可导出的记录');
        }

        return $this->writeProfitFile('profit_selected', $rows);
    }

    public function exportProfitAll(array $filters, int $currentUserId): array
    {
        $result = (new FinanceService())->profitPage(new PaginationDTO(1, 5000, 'id', 'desc'), $currentUserId, $filters);
        return $this->writeProfitFile('profit_all', $result['items'] ?? []);
    }

    private function writeFile(string $prefix, array $rows): array
    {
        if ($rows === []) {
            throw new BusinessException('没有可导出的数据');
        }

        $directory = $this->tenantExportDirectory();
        if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
            throw new BusinessException('导出目录创建失败');
        }

        $fileName = $prefix . '_' . date('YmdHis') . '_' . random_int(1000, 9999) . '.csv';
        $path = $directory . DIRECTORY_SEPARATOR . $fileName;
        $lines = (static function () use ($rows): \Generator {
            foreach ($rows as $row) {
                yield [
                    (string)($row['source_order_no'] ?? ''),
                    (string)($row['total_amount'] ?? ''),
                    (string)($row['paid_amount'] ?? ''),
                    (string)($row['pending_amount'] ?? ''),
                    (string)($row['supplier_name'] ?? ''),
                    (string)($row['status_text'] ?? ''),
                    (string)($row['order_date'] ?? ''),
                    (string)($row['expected_delivery_date'] ?? ''),
                    (string)($row['created_by_name'] ?? ''),
                    (string)($row['created_at'] ?? ''),
                ];
            }
        })();
        ExcelService::csv(['采购订单编号', '订单金额', '已付款金额', '应付款金额', '供应商名称', '订单状态', '单据日期', '预计交货日期', '创建人', '创建时间'], $lines, $path);

        return [
            'file_name' => $fileName,
            'file_path' => $path,
            'download_path' => $this->tenantDownloadUrl($fileName),
            'download_url' => $this->tenantDownloadUrl($fileName),
            'count' => count($rows),
        ];
    }

    private function writePaidFile(string $prefix, array $rows): array
    {
        if ($rows === []) {
            throw new BusinessException('没有可导出的数据');
        }

        $directory = $this->tenantExportDirectory();
        if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
            throw new BusinessException('导出目录创建失败');
        }

        $fileName = $prefix . '_' . date('YmdHis') . '_' . random_int(1000, 9999) . '.csv';
        $path = $directory . DIRECTORY_SEPARATOR . $fileName;
        $lines = (static function () use ($rows): \Generator {
            foreach ($rows as $row) {
                yield [
                    (string)($row['source_order_no'] ?? ''),
                    (string)($row['payment_date'] ?? ''),
                    (string)($row['supplier_name'] ?? ''),
                    (string)($row['bank_name'] ?? ''),
                    (string)($row['account_no'] ?? ''),
                    (string)($row['settlement_account_name'] ?? ''),
                    (string)($row['payment_type_text'] ?? ''),
                    (string)($row['amount'] ?? ''),
                    (string)($row['remark'] ?? ''),
                    (string)($row['supplier_name'] ?? ''),
                    (string)($row['status_text'] ?? ''),
                    (string)($row['order_date'] ?? ''),
                    (string)($row['expected_delivery_date'] ?? ''),
                    (string)($row['created_by_name'] ?? ''),
                    (string)($row['created_at'] ?? ''),
                    (string)($row['updated_by_name'] ?? ''),
                    (string)($row['updated_at'] ?? ''),
                ];
            }
        })();
        ExcelService::csv(['采购订单编号', '付款日期', '账户名', '开户行', '银行账户', '结算账户', '付款类型', '付款金额', '备注', '供应商名称', '订单状态', '单据日期', '预计交货日期', '创建人', '创建时间', '更新人', '更新时间'], $lines, $path);

        return [
            'file_name' => $fileName,
            'file_path' => $path,
            'download_path' => $this->tenantDownloadUrl($fileName),
            'download_url' => $this->tenantDownloadUrl($fileName),
            'count' => count($rows),
        ];
    }

    private function writeReceivedFile(string $prefix, array $rows): array
    {
        if ($rows === []) {
            throw new BusinessException('没有可导出的数据');
        }

        $directory = $this->tenantExportDirectory();
        if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
            throw new BusinessException('导出目录创建失败');
        }

        $fileName = $prefix . '_' . date('YmdHis') . '_' . random_int(1000, 9999) . '.csv';
        $path = $directory . DIRECTORY_SEPARATOR . $fileName;
        $lines = (static function () use ($rows): \Generator {
            foreach ($rows as $row) {
                yield [
                    (string)($row['source_order_no'] ?? ''),
                    (string)($row['payment_date'] ?? ''),
                    (string)($row['settlement_account_name'] ?? ''),
                    (string)($row['receipt_type_code'] ?? ''),
                    (string)($row['amount'] ?? ''),
                    (string)($row['exchange_rate'] ?? ''),
                    (string)($row['amount_cny'] ?? ''),
                    (string)($row['remark'] ?? ''),
                    (string)($row['customer_name'] ?? ''),
                    (string)($row['status_text'] ?? ''),
                    (string)($row['trade_term_code'] ?? ''),
                    (string)($row['order_date'] ?? ''),
                    (string)($row['delivery_date'] ?? ''),
                    (string)($row['currency_code'] ?? ''),
                    (string)($row['receipt_method_code'] ?? ''),
                    (string)($row['created_by_name'] ?? ''),
                    (string)($row['created_at'] ?? ''),
                    (string)($row['updated_by_name'] ?? ''),
                    (string)($row['updated_at'] ?? ''),
                ];
            }
        })();
        ExcelService::csv(['销售订单编号', '收款日期', '结算账户', '收款类型', '收款金额', '汇率', '兑人民币金额', '备注', '客户名称', '订单状态', '价格条款', '单据日期', '交货日期', '币种', '收汇方式', '创建人', '创建时间', '更新人', '更新时间'], $lines, $path);

        return [
            'file_name' => $fileName,
            'file_path' => $path,
            'download_path' => $this->tenantDownloadUrl($fileName),
            'download_url' => $this->tenantDownloadUrl($fileName),
            'count' => count($rows),
        ];
    }

    private function writeSalesPayableFile(string $prefix, array $rows): array
    {
        if ($rows === []) {
            throw new BusinessException('没有可导出的数据');
        }

        $directory = $this->tenantExportDirectory();
        if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
            throw new BusinessException('导出目录创建失败');
        }

        $fileName = $prefix . '_' . date('YmdHis') . '_' . random_int(1000, 9999) . '.csv';
        $path = $directory . DIRECTORY_SEPARATOR . $fileName;
        $lines = (static function () use ($rows): \Generator {
            foreach ($rows as $row) {
                yield [
                    (string)($row['source_order_no'] ?? ''),
                    (string)($row['payee_name'] ?? ''),
                    (string)($row['account_name'] ?? ''),
                    (string)($row['bank_name'] ?? ''),
                    (string)($row['account_no'] ?? ''),
                    (string)($row['settlement_account_name'] ?? ''),
                    (string)($row['payment_date'] ?? ''),
                    (string)($row['amount'] ?? ''),
                    (string)($row['payment_type_code'] ?? ''),
                    (string)($row['remark'] ?? ''),
                    (string)($row['customer_name'] ?? ''),
                    (string)($row['status_text'] ?? ''),
                    (string)($row['trade_term_code'] ?? ''),
                    (string)($row['order_date'] ?? ''),
                    (string)($row['delivery_date'] ?? ''),
                    (string)($row['currency_code'] ?? ''),
                    (string)($row['receipt_method_code'] ?? ''),
                    (string)($row['created_by_name'] ?? ''),
                    (string)($row['created_at'] ?? ''),
                    (string)($row['updated_by_name'] ?? ''),
                    (string)($row['updated_at'] ?? ''),
                ];
            }
        })();
        ExcelService::csv(['销售订单编号', '收款方', '账户名', '开户行', '银行账户', '结算账户', '付款日期', '付款金额', '付款类型', '备注', '客户名称', '订单状态', '价格条款', '单据日期', '交货日期', '币种', '收汇方式', '创建人', '创建时间', '更新人', '更新时间'], $lines, $path);

        return [
            'file_name' => $fileName,
            'file_path' => $path,
            'download_path' => $this->tenantDownloadUrl($fileName),
            'download_url' => $this->tenantDownloadUrl($fileName),
            'count' => count($rows),
        ];
    }

    private function writeSalesPaidFile(string $prefix, array $rows): array
    {
        if ($rows === []) {
            throw new BusinessException('没有可导出的数据');
        }

        $directory = $this->tenantExportDirectory();
        if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
            throw new BusinessException('导出目录创建失败');
        }

        $fileName = $prefix . '_' . date('YmdHis') . '_' . random_int(1000, 9999) . '.csv';
        $path = $directory . DIRECTORY_SEPARATOR . $fileName;
        $lines = (static function () use ($rows): \Generator {
            foreach ($rows as $row) {
                yield [
                    (string)($row['source_order_no'] ?? ''),
                    (string)($row['payee_name'] ?? ''),
                    (string)($row['account_name'] ?? ''),
                    (string)($row['bank_name'] ?? ''),
                    (string)($row['account_no'] ?? ''),
                    (string)($row['settlement_account_name'] ?? ''),
                    (string)($row['payment_date'] ?? ''),
                    (string)($row['amount'] ?? ''),
                    (string)($row['payment_type_code'] ?? ''),
                    (string)($row['remark'] ?? ''),
                    (string)($row['customer_name'] ?? ''),
                    (string)($row['status_text'] ?? ''),
                    (string)($row['trade_term_code'] ?? ''),
                    (string)($row['order_date'] ?? ''),
                    (string)($row['delivery_date'] ?? ''),
                    (string)($row['currency_code'] ?? ''),
                    (string)($row['receipt_method_code'] ?? ''),
                    (string)($row['created_by_name'] ?? ''),
                    (string)($row['created_at'] ?? ''),
                    (string)($row['updated_by_name'] ?? ''),
                    (string)($row['updated_at'] ?? ''),
                ];
            }
        })();
        ExcelService::csv(['销售订单编号', '收款方', '账户名', '开户行', '银行账户', '结算账户', '付款日期', '付款金额', '付款类型', '备注', '客户名称', '订单状态', '价格条款', '单据日期', '交货日期', '币种', '收汇方式', '创建人', '创建时间', '更新人', '更新时间'], $lines, $path);

        return [
            'file_name' => $fileName,
            'file_path' => $path,
            'download_path' => $this->tenantDownloadUrl($fileName),
            'download_url' => $this->tenantDownloadUrl($fileName),
            'count' => count($rows),
        ];
    }

    private function writeProfitFile(string $prefix, array $rows): array
    {
        if ($rows === []) {
            throw new BusinessException('没有可导出的数据');
        }

        $directory = $this->tenantExportDirectory();
        if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
            throw new BusinessException('导出目录创建失败');
        }

        $fileName = $prefix . '_' . date('YmdHis') . '_' . random_int(1000, 9999) . '.csv';
        $path = $directory . DIRECTORY_SEPARATOR . $fileName;
        $lines = (static function () use ($rows): \Generator {
            foreach ($rows as $row) {
                yield [
                    (string)($row['sales_no'] ?? ''),
                    (string)($row['order_date'] ?? ''),
                    (string)($row['customer_name'] ?? ''),
                    (string)($row['order_amount'] ?? ''),
                    (string)($row['order_amount_cny'] ?? ''),
                    (string)($row['purchase_total_amount'] ?? ''),
                    (string)($row['estimated_profit_amount'] ?? ''),
                    (string)($row['received_total_amount'] ?? ''),
                    (string)($row['received_total_amount_cny'] ?? ''),
                    (string)($row['order_paid_amount'] ?? ''),
                    (string)($row['actual_purchase_cost_amount'] ?? ''),
                    (string)($row['realtime_profit_amount'] ?? ''),
                    (string)($row['tax_rebate_amount'] ?? ''),
                    (string)($row['profit_with_rebate'] ?? ''),
                    (string)($row['commission_total_amount'] ?? ''),
                    (string)($row['realtime_profit_after_commission'] ?? ''),
                    (string)($row['profit_with_rebate_after_commission'] ?? ''),
                    (string)($row['owner_user_name'] ?? ''),
                ];
            }
        })();
        ExcelService::csv(['订单编号', '单据日期', '客户名称', '订单金额', '订单金额(兑RMB)', '采购总金额', '预估利润', '已收款总金额', '已收款总金额(兑RMB)', '订单已付金额', '实际采购成本金额', '实时利润金额', '退税金额', '含退税利润', '提成总金额', '实时利润金额(扣除提成)', '含退税利润(扣除提成)', '订单所属人'], $lines, $path);

        return [
            'file_name' => $fileName,
            'file_path' => $path,
            'download_path' => $this->tenantDownloadUrl($fileName),
            'download_url' => $this->tenantDownloadUrl($fileName),
            'count' => count($rows),
        ];
    }

    private function tenantExportDirectory(): string
    {
        $tenantId = TenantScopeFilter::currentTenantId();
        if ($tenantId <= 0) {
            throw new BusinessException('导出任务租户上下文缺失');
        }

        return public_path('exports/finance/tenant_' . $tenantId);
    }

    private function tenantDownloadUrl(string $fileName): string
    {
        $tenantId = TenantScopeFilter::currentTenantId();
        if ($tenantId <= 0) {
            throw new BusinessException('导出任务租户上下文缺失');
        }

        return '/exports/finance/tenant_' . $tenantId . '/' . basename($fileName);
    }

    private function sliceRowsForExport(array $rows, string $num1, string $num2): array
    {
        if ($num1 === '' && $num2 === '') {
            return $rows;
        }

        if ($num1 === '') {
            throw new BusinessException('起始条不能为空 !');
        }
        if ($num2 === '') {
            throw new BusinessException('结束条不能为空 !');
        }
        if (!preg_match('/^[1-9]\d*$/', $num1)) {
            throw new BusinessException('起始条输入错误 !');
        }
        if (!preg_match('/^[1-9]\d*$/', $num2)) {
            throw new BusinessException('结束条输入错误 !');
        }

        $start = (int)$num1;
        $end = (int)$num2;
        if ($start >= $end) {
            throw new BusinessException('结束条不能小于开始条数 !');
        }
        if (($end - $start) > self::EXPORT_LIMIT) {
            throw new BusinessException('超出最大导出数量,请分批次导出 !');
        }

        $sliced = array_values(array_slice($rows, $start - 1, $end - $start + 1));
        if ($sliced === []) {
            throw new BusinessException('当前范围没有可导出的数据');
        }

        return $sliced;
    }

}
