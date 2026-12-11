<?php

declare(strict_types=1);

namespace app\merchant\controller\api;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\finance\FinanceExportService;
use app\merchant\service\finance\FinanceService;
use app\merchant\service\finance\OrderProfitService;
use app\merchant\support\finance\FinancePageRegistry;
use Webman\Http\Request;
use Webman\Http\Response;

final class FinanceController extends BaseController
{
    /**
     * 获取采购应付款页面结构。
     */
    public function purchasePayableMeta(Request $request): Response
    {
        $meta = FinancePageRegistry::scene('cw_yingfukuan_list');

        return $this->success([
            'title' => (string)($meta['title'] ?? '采购订单应付款'),
            'searchFields' => $this->pageSearchFields((array)($meta['filters'] ?? []), true),
            'columns' => $this->pageColumns((array)($meta['columns'] ?? [])),
        ]);
    }

    /**
     * 获取采购应付款列表。
     */
    public function purchasePayableList(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new FinanceService())->payablePage(
            $pageQuery,
            'PURCHASE',
            CurrentUserContext::userId(),
            $this->purchasePayableFilters($request)
        );

        return $this->financePage($result, $pageQuery);
    }

    /**
     * 登记采购应付款付款。
     */
    public function createPayment(Request $request): Response
    {
        return $this->success((new FinanceService())->createPurchasePayment(
            (int)$request->post('payable_id', 0),
            trim((string)$request->post('amount', '0')),
            CurrentUserContext::userId()
        ), '付款登记成功');
    }

    /**
     * 获取采购已付款页面结构。
     */
    public function purchasePaidMeta(Request $request): Response
    {
        $meta = FinancePageRegistry::scene('cw_caigou_yifukuan_list');

        return $this->success([
            'title' => (string)($meta['title'] ?? '采购订单已付款'),
            'searchFields' => $this->pageSearchFields((array)($meta['filters'] ?? []), true),
            'columns' => $this->pageColumns((array)($meta['columns'] ?? [])),
        ]);
    }

    /**
     * 获取采购已付款列表。
     */
    public function purchasePaidList(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new FinanceService())->payablePaymentPage(
            $pageQuery,
            'PURCHASE',
            CurrentUserContext::userId(),
            $this->purchasePaidFilters($request)
        );

        return $this->financePage($result, $pageQuery);
    }

    /**
     * 删除采购付款记录。
     */
    public function deletePayablePayment(Request $request): Response
    {
        return $this->success([
            'deleted_count' => (new FinanceService())->deletePurchasePayments(
                implode(',', $this->parseIds($request->post('ids', ''))),
                CurrentUserContext::userId()
            ),
        ], '删除成功');
    }

    /**
     * 获取销售应收款页面结构。
     */
    public function salesReceivableMeta(Request $request): Response
    {
        $meta = FinancePageRegistry::scene('cw_yingshoukuan_list');

        return $this->success([
            'title' => (string)($meta['title'] ?? '销售订单应收款'),
            'searchFields' => $this->pageSearchFields((array)($meta['filters'] ?? []), true),
            'columns' => $this->pageColumns((array)($meta['columns'] ?? [])),
        ]);
    }

    /**
     * 获取销售应收款列表。
     */
    public function salesReceivableList(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new FinanceService())->receivablePage(
            $pageQuery,
            CurrentUserContext::userId(),
            $this->salesReceivableFilters($request)
        );

        return $this->financePage($result, $pageQuery);
    }

    /**
     * 登记销售应收款收款。
     */
    public function createReceipt(Request $request): Response
    {
        return $this->success((new FinanceService())->createSalesReceipt(
            (int)$request->post('receivable_id', 0),
            trim((string)$request->post('amount', '0')),
            CurrentUserContext::userId()
        ), '收款登记成功');
    }

    /**
     * 获取销售已收款页面结构。
     */
    public function salesReceivedMeta(Request $request): Response
    {
        $meta = FinancePageRegistry::scene('cw_xiaoshou_yishoukuan_list');

        return $this->success([
            'title' => (string)($meta['title'] ?? '销售订单已收款'),
            'searchFields' => $this->pageSearchFields((array)($meta['filters'] ?? []), true),
            'columns' => $this->pageColumns((array)($meta['columns'] ?? [])),
        ]);
    }

    /**
     * 获取销售已收款列表。
     */
    public function salesReceivedList(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new FinanceService())->receivablePaymentPage(
            $pageQuery,
            CurrentUserContext::userId(),
            $this->salesReceivedFilters($request)
        );

        return $this->financePage($result, $pageQuery);
    }

    /**
     * 删除销售收款记录。
     */
    public function deleteReceivablePayment(Request $request): Response
    {
        return $this->success([
            'deleted_count' => (new FinanceService())->deleteSalesReceipts(
                implode(',', $this->parseIds($request->post('ids', ''))),
                CurrentUserContext::userId()
            ),
        ], '删除成功');
    }

    /**
     * 获取销售应付款页面结构。
     */
    public function salesPayableMeta(Request $request): Response
    {
        $meta = FinancePageRegistry::scene('cw_xiaoshou_yingfukuan_list');

        return $this->success([
            'title' => (string)($meta['title'] ?? '销售订单应付款'),
            'searchFields' => $this->pageSearchFields((array)($meta['filters'] ?? []), true),
            'columns' => $this->pageColumns((array)($meta['columns'] ?? [])),
        ]);
    }

    /**
     * 获取销售应付款列表。
     */
    public function salesPayableList(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new FinanceService())->payablePage(
            $pageQuery,
            'SALES',
            CurrentUserContext::userId(),
            $this->salesPayableFilters($request)
        );

        return $this->financePage($result, $pageQuery);
    }

    /**
     * 登记销售应付款付款。
     */
    public function createSalesPayment(Request $request): Response
    {
        return $this->success((new FinanceService())->createSalesPayment(
            (int)$request->post('payable_id', 0),
            trim((string)$request->post('amount', '0')),
            CurrentUserContext::userId()
        ), '付款登记成功');
    }

    /**
     * 获取销售已付款页面结构。
     */
    public function salesPaymentMeta(Request $request): Response
    {
        $meta = FinancePageRegistry::scene('cw_xiaoshou_yifukuan_list');

        return $this->success([
            'title' => (string)($meta['title'] ?? '销售订单已付款'),
            'searchFields' => $this->pageSearchFields((array)($meta['filters'] ?? []), true),
            'columns' => $this->pageColumns((array)($meta['columns'] ?? [])),
        ]);
    }

    /**
     * 获取销售已付款列表。
     */
    public function salesPaymentList(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new FinanceService())->payablePaymentPage(
            $pageQuery,
            'SALES',
            CurrentUserContext::userId(),
            $this->salesPaymentFilters($request)
        );

        return $this->financePage($result, $pageQuery);
    }

    /**
     * 删除销售付款记录。
     */
    public function deleteSalesPayment(Request $request): Response
    {
        return $this->success([
            'deleted_count' => (new FinanceService())->deleteSalesPayments(
                implode(',', $this->parseIds($request->post('ids', ''))),
                CurrentUserContext::userId()
            ),
        ], '删除成功');
    }

    /**
     * 获取订单利润页面结构。
     */
    public function orderProfitMeta(Request $request): Response
    {
        $meta = FinancePageRegistry::scene('cw_lirun_list');

        return $this->success([
            'title' => (string)($meta['title'] ?? '订单利润'),
            'searchFields' => $this->pageSearchFields((array)($meta['filters'] ?? []), true),
            'columns' => $this->pageColumns((array)($meta['columns'] ?? [])),
        ]);
    }

    /**
     * 获取订单利润列表。
     */
    public function orderProfitList(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new FinanceService())->profitPage(
            $pageQuery,
            CurrentUserContext::userId(),
            $this->orderProfitFilters($request)
        );

        return $this->financePage($result, $pageQuery);
    }

    /**
     * 获取订单提成人员选项。
     */
    public function orderProfitUsers(Request $request): Response
    {
        return $this->success([
            'users' => (new FinanceService())->commissionUserOptions(),
        ]);
    }

    /**
     * 获取订单利润详情数据。
     */
    public function orderProfitDetail(Request $request): Response
    {
        return $this->success((new OrderProfitService())->detailData(
            (int)$request->input('id', 0),
            CurrentUserContext::userId()
        ));
    }

    /**
     * 获取订单利润提成列表。
     */
    public function orderProfitCommissionList(Request $request): Response
    {
        return $this->success((new OrderProfitService())->commissionListData(
            (int)$request->input('snapshot_id', 0),
            CurrentUserContext::userId()
        ));
    }

    /**
     * 保存订单利润提成记录。
     */
    public function saveOrderProfitCommission(Request $request): Response
    {
        return $this->success((new OrderProfitService())->saveCommission(
            [
                'snapshot_id' => (int)$request->post('snapshot_id', 0),
                'record_id' => (int)$request->post('record_id', 0),
                'user_id' => (int)$request->post('user_id', 0),
                'other_name' => trim((string)$request->post('other_name', '')),
                'commission_rate' => trim((string)$request->post('commission_rate', '0')),
                'commission_amount' => trim((string)$request->post('commission_amount', '0')),
                'remark' => trim((string)$request->post('remark', '')),
            ],
            CurrentUserContext::userId()
        ), '提成保存成功');
    }

    /**
     * 删除订单利润提成记录。
     */
    public function deleteOrderProfitCommission(Request $request): Response
    {
        return $this->success([
            'deleted' => (new OrderProfitService())->deleteCommission(
                (int)$request->post('snapshot_id', 0),
                $this->selectedFinanceExportIds($request),
                CurrentUserContext::userId()
            ),
        ], '提成记录已删除');
    }

    /**
     * 导出订单利润提成记录。
     */
    public function exportOrderProfitCommission(Request $request): Response
    {
        try {
            $export = (new OrderProfitService())->commissionExport(
                (int)$request->input('snapshot_id', 0),
                CurrentUserContext::userId()
            );

            return response((string)$export['content'])->withHeaders([
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="' . rawurlencode((string)$export['filename']) . '"; filename*=UTF-8' . "''" . rawurlencode((string)$export['filename']),
            ]);
        } catch (BusinessException $exception) {
            return response($exception->getMessage(), 400);
        }
    }

    /**
     * 导出财务列表文件。
     */
    public function export(Request $request): Response
    {
        try {
            $scene = trim((string)$request->input('scene', ''));
            $scope = trim((string)$request->input('scope', ''));
            $payload = (new FinanceExportService())->exportPayload(
                $scene,
                $scope,
                PaginationDTO::fromArray($request->all()),
                $this->financeExportFilters($scene, $request),
                $scope === 'selected' ? $this->selectedFinanceExportIds($request) : [],
                CurrentUserContext::userId(),
                trim((string)$request->input('num1', '')),
                trim((string)$request->input('num2', ''))
            );

            return $this->financeExportDownloadResponse($payload);
        } catch (BusinessException $exception) {
            return response($exception->getMessage(), 400);
        }
    }

    private function financePage(array $result, PaginationDTO $pageQuery): Response
    {
        return $this->success([
            'records' => $result['items'] ?? [],
            'current' => $pageQuery->page,
            'size' => $pageQuery->limit,
            'total' => (int)($result['total'] ?? 0),
            'summary' => $result['summary'] ?? null,
            'footerSummary' => $result['footer_summary'] ?? null,
        ]);
    }

    private function purchasePayableFilters(Request $request): array
    {
        return [
            'source_order_no' => trim((string)$request->input('source_order_no', '')),
            'order_date' => trim((string)$request->input('order_date', '')),
            'order_date_start' => trim((string)$request->input('order_date_start', '')),
            'order_date_end' => trim((string)$request->input('order_date_end', '')),
            'supplier_keyword' => trim((string)$request->input('supplier_keyword', '')),
            'owner_name' => trim((string)$request->input('owner_name', '')),
            'keyword' => trim((string)$request->input('keyword', '')),
        ];
    }

    private function purchasePaidFilters(Request $request): array
    {
        return [
            'source_order_no' => trim((string)$request->input('source_order_no', '')),
            'payment_date' => trim((string)$request->input('payment_date', '')),
            'payment_date_start' => trim((string)$request->input('payment_date_start', '')),
            'payment_date_end' => trim((string)$request->input('payment_date_end', '')),
            'supplier_keyword' => trim((string)$request->input('supplier_keyword', '')),
            'remark' => trim((string)$request->input('remark', '')),
            'keyword' => trim((string)$request->input('keyword', '')),
        ];
    }

    private function salesReceivableFilters(Request $request): array
    {
        return [
            'source_order_no' => trim((string)$request->input('source_order_no', '')),
            'order_date' => trim((string)$request->input('order_date', '')),
            'order_date_start' => trim((string)$request->input('order_date_start', '')),
            'order_date_end' => trim((string)$request->input('order_date_end', '')),
            'customer_keyword' => trim((string)$request->input('customer_keyword', '')),
            'owner_name' => trim((string)$request->input('owner_name', '')),
            'keyword' => trim((string)$request->input('keyword', '')),
        ];
    }

    private function salesReceivedFilters(Request $request): array
    {
        return [
            'source_order_no' => trim((string)$request->input('source_order_no', '')),
            'payment_date' => trim((string)$request->input('payment_date', '')),
            'payment_date_start' => trim((string)$request->input('payment_date_start', '')),
            'payment_date_end' => trim((string)$request->input('payment_date_end', '')),
            'customer_keyword' => trim((string)$request->input('customer_keyword', '')),
            'remark' => trim((string)$request->input('remark', '')),
            'keyword' => trim((string)$request->input('keyword', '')),
        ];
    }

    private function salesPayableFilters(Request $request): array
    {
        return [
            'source_order_no' => trim((string)$request->input('source_order_no', '')),
            'payment_date' => trim((string)$request->input('payment_date', '')),
            'payment_date_start' => trim((string)$request->input('payment_date_start', '')),
            'payment_date_end' => trim((string)$request->input('payment_date_end', '')),
            'payee_name' => trim((string)$request->input('payee_name', '')),
            'payment_type_code' => trim((string)$request->input('payment_type_code', '')),
            'remark' => trim((string)$request->input('remark', '')),
            'keyword' => trim((string)$request->input('keyword', '')),
        ];
    }

    private function salesPaymentFilters(Request $request): array
    {
        return [
            'source_order_no' => trim((string)$request->input('source_order_no', '')),
            'payment_date' => trim((string)$request->input('payment_date', '')),
            'payment_date_start' => trim((string)$request->input('payment_date_start', '')),
            'payment_date_end' => trim((string)$request->input('payment_date_end', '')),
            'payee_name' => trim((string)$request->input('payee_name', '')),
            'payment_type_code' => trim((string)$request->input('payment_type_code', '')),
            'remark' => trim((string)$request->input('remark', '')),
            'keyword' => trim((string)$request->input('keyword', '')),
        ];
    }

    private function orderProfitFilters(Request $request): array
    {
        return [
            'sales_no' => trim((string)$request->input('sales_no', '')),
            'order_date' => trim((string)$request->input('order_date', '')),
            'order_date_start' => trim((string)$request->input('order_date_start', '')),
            'order_date_end' => trim((string)$request->input('order_date_end', '')),
            'customer_keyword' => trim((string)$request->input('customer_keyword', '')),
            'owner_name' => trim((string)$request->input('owner_name', '')),
        ];
    }

    private function financeExportFilters(string $scene, Request $request): array
    {
        return match ($scene) {
            'purchase-payables' => $this->purchasePayableFilters($request),
            'purchase-paid' => $this->purchasePaidFilters($request),
            'sales-receivables' => $this->salesReceivableFilters($request),
            'sales-receipts' => $this->salesReceivedFilters($request),
            'sales-payables' => $this->salesPayableFilters($request),
            'sales-payments' => $this->salesPaymentFilters($request),
            'order-profits' => $this->orderProfitFilters($request),
            default => [],
        };
    }

    private function selectedFinanceExportIds(Request $request): array
    {
        $ids = $this->parseIds($request->input('ids', ''));
        if ($ids === []) {
            throw new BusinessException('请先勾选记录');
        }

        return $ids;
    }

    private function financeExportDownloadResponse(array $payload): Response
    {
        $path = trim((string)($payload['file_path'] ?? ''));
        if ($path === '' || !is_file($path)) {
            throw new BusinessException('财务导出文件不存在');
        }

        $content = file_get_contents($path);
        if ($content === false) {
            throw new BusinessException('财务导出文件读取失败');
        }

        $filename = trim((string)($payload['file_name'] ?? basename($path)));
        if ($filename === '') {
            $filename = basename($path);
        }

        return response($content)->withHeaders([
            'Content-Type' => match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
                'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'xls' => 'application/vnd.ms-excel',
                default => 'text/csv; charset=UTF-8',
            },
            'Content-Disposition' => 'attachment; filename="' . rawurlencode($filename) . '"; filename*=UTF-8' . "''" . rawurlencode($filename),
        ]);
    }
}
