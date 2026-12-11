<?php

declare(strict_types=1);

namespace app\dealer\controller\api;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\dealer\middleware\DealerTokenAuthMiddleware;
use app\merchant\model\SalesStore;
use app\dealer\service\finance\DealerFinanceService;
use app\merchant\service\auth\CurrentUserContext;
use app\dealer\service\sales\DealerOrderService;
use support\Context;
use support\Db;
use app\merchant\controller\api\BaseController;
use Webman\Http\Request;
use Webman\Http\Response;

/** 处理订货应收、付款凭证及核销。 */
final class DealerFinanceController extends BaseController
{
    /** 按请求身份、账套和付款期间分页查询收款凭证。 */
    public function vouchers(Request $request): Response
    {
        $page = PaginationDTO::fromArray($request->all());
        $account = Context::get(DealerTokenAuthMiddleware::ACCOUNT);
        $finance = new DealerFinanceService();
        if ($account === null) {
            $query = $finance->merchantVouchers();
            if ($request->get('store_id') !== null) {
                $query->where('v.store_id', (int)$request->get('store_id'));
            }
            foreach (['from' => '>=', 'to' => '<='] as $key => $operator) {
                $day = $request->get($key);
                if ($day !== null) {
                    $date = is_string($day) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $day) : false;
                    if ($date === false || $date->format('Y-m-d') !== $day) {
                        throw new BusinessException('请选择有效的付款日期');
                    }
                    $query->where('v.payment_date', $operator, $day);
                }
            }
            if (($status = $request->get('status')) !== null) {
                if (!in_array($status, ['PENDING', 'CONFIRMED', 'REJECTED'], true)) {
                    throw new BusinessException('请选择有效的付款状态');
                }
                $query->where('v.status', $status);
            }
        } else {
            $storeId = (int)$request->get('store_id', -1);
            $channel = (new DealerOrderService())->channel($account, $storeId, 'payment');
            $accountingStoreId = $channel['mode'] === SalesStore::INDEPENDENT ? $storeId : 0;
            $query = Db::table('dealer_payment_vouchers as v')->where([
                'v.tenant_id' => $account->tenant_id, 'v.customer_id' => $account->customer_id,
                'v.accounting_store_id' => $accountingStoreId,
            ]);
            if (!$account->is_main) {
                $query->where('v.store_id', $storeId);
            }
        }
        if ($attachmentId = (int)$request->get('attachment_id')) {
            $attachment = $query->where('v.id', $attachmentId)->value('v.attachment');
            if ($attachment === null) {
                throw new BusinessException('付款凭证图片不存在或无权查看', 404);
            }
            return $this->success(['attachment' => $attachment]);
        }
        $rows = (clone $query)->orderByDesc('v.id')->offset($page->offset())->limit($page->limit)
            ->selectRaw("v.attachment IS NOT NULL AS has_attachment, IF(v.status = 'CONFIRMED', v.amount - v.allocated, NULL) AS unallocated")
            ->addSelect(['v.id', 'v.customer_id', 'v.store_id', 'v.accounting_store_id', 'v.amount', 'v.allocated',
                'v.payment_date', 'v.reference', 'v.status', 'v.reason', 'v.receipt_account'])->get()->map(static function ($row) {
                    $row->receipt_account = json_decode($row->receipt_account ?? 'null', true, flags: JSON_THROW_ON_ERROR);
                    return $row;
                })->all();
        $result = ['records' => $rows, 'total' => $query->count(), 'current' => $page->page, 'size' => $page->limit];
        if ($account !== null) {
            $result['receipt_account'] = $finance->receiptAccount($account->tenant_id, $accountingStoreId);
            $balances = $query->selectRaw("COALESCE(SUM(IF(v.status = 'CONFIRMED', v.amount - v.allocated, 0)), 0) AS unallocated,
                COALESCE(SUM(IF(v.status = 'PENDING', v.amount, 0)), 0) AS pending_amount")->first();
            $result['unallocated'] = (string)$balances->unallocated;
            $result['pending_amount'] = (string)$balances->pending_amount;
        }
        return $this->success($result);
    }

    /** 登记实际付款与凭证供后续核实。 */
    public function register(Request $request): Response
    {
        return $this->success(['id' => (new DealerFinanceService())->register(
            Context::get(DealerTokenAuthMiddleware::ACCOUNT), (int)$request->post('store_id', -1),
            (string)$request->post('amount'), (string)$request->post('payment_date'), trim((string)$request->post('reference')),
            $request->post('attachment') !== null ? (string)$request->post('attachment') : null,
            $request->post('receipt_account_key') !== null ? (string)$request->post('receipt_account_key') : null
        )], '付款已登记，等待财务核实');
    }

    /** 列出可用于核销付款的未清应收。 */
    public function receivables(Request $request): Response
    {
        $voucher = (new DealerFinanceService())->merchantVouchers()->where('v.id', (int)$request->get('voucher_id'))
            ->where('v.status', 'CONFIRMED')->first(['v.customer_id', 'v.accounting_store_id']);
        if (!$voucher) {
            throw new BusinessException('付款凭证不存在或无权核销', 403);
        }
        $tenantId = CurrentUserContext::tenantId();
        $shipments = Db::table('dealer_shipments')->where('tenant_id', $tenantId)
            ->whereIn('order_id', (new DealerOrderService())->merchantOrders()->select('id'))->select('id');
        $bills = Db::table('receivables')->where([
            'tenant_id' => $tenantId, 'customer_id' => $voucher->customer_id,
            'accounting_store_id' => $voucher->accounting_store_id, 'source_type' => 'DEALER_SHIPMENT',
        ])->whereNull('deleted_at')->whereIn('source_id', $shipments)
            ->whereColumn('received_amount', '<', 'total_amount');
        $keyword = trim((string)$request->get('keyword', ''));
        if ($keyword !== '') {
            $bills->where('receivable_no', 'like', '%' . $keyword . '%');
        }
        return $this->success(['items' => $bills->orderBy('due_date')->orderBy('id')->limit(100)
            ->get(['id', 'receivable_no', 'due_date', 'total_amount', 'received_amount'])->all()]);
    }

    /** 核实或退回收款凭证。 */
    public function review(Request $request): Response
    {
        (new DealerFinanceService())->review((int)$request->post('id'), (string)$request->post('action'), trim((string)$request->post('reason')));
        return $this->success([], '付款核实结果已保存');
    }

    /** 登记付款分配或冲正，并校验应收余额。 */
    public function allocate(Request $request): Response
    {
        return $this->success(['id' => (new DealerFinanceService())->allocate(
            (int)$request->post('id'), (int)$request->post('receivable_id'), (string)$request->post('amount'),
            (string)$request->post('request_id'), (int)$request->post('reverses_id', 0)
        )], '核销已记账');
    }
}
