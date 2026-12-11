<?php

declare(strict_types=1);

namespace app\dealer\controller\api;

use app\dealer\middleware\DealerTokenAuthMiddleware;
use app\dealer\service\sales\DealerTradeDocumentService;
use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\merchant\controller\api\BaseController;
use app\validate\BaseValidate;
use support\Context;
use Webman\Http\Request;
use Webman\Http\Response;

/** 订货商务单据的员工制单及经销商查询入口。 */
final class DealerTradeDocumentController extends BaseController
{
    /** 按当前身份读取已签发单据。 */
    public function index(Request $request): Response
    {
        $query = (new DealerTradeDocumentService())->visibleDocuments(Context::get(DealerTokenAuthMiddleware::ACCOUNT));
        $keyword = trim((string)$request->get('keyword', ''));
        if ($keyword !== '') {
            $query->where(static function ($match) use ($keyword): void {
                $match->where('number', 'like', '%' . $keyword . '%')
                    ->orWhere('order_no', 'like', '%' . $keyword . '%')
                    ->orWhere('customer', 'like', '%' . $keyword . '%');
            });
        }
        $page = PaginationDTO::fromArray($request->all());
        return $this->success([
            'total' => $query->count(), 'current' => $page->page, 'size' => $page->limit,
            'records' => $query->orderByDesc('id')->offset($page->offset())->limit($page->limit)
                ->get(['id', 'number', 'type', 'order_no', 'customer', 'currency', 'created_at'])->all(),
        ]);
    }

    /** 搜索可制单订单，或查询指定订单的发货批次。 */
    public function sources(Request $request): Response
    {
        $service = new DealerTradeDocumentService();
        $query = $service->sourceOrders();
        $orderId = (int)$request->get('order_id', 0);
        if ($orderId > 0) {
            $order = $query->find($orderId);
            if ($order === null) {
                throw new BusinessException('订单不存在或无权制单', 404);
            }
            return $this->success(['shipments' => $service->shipments($order)->orderByDesc('id')
                ->get(['id', 'tracking_no', 'created_at'])->all(), 'customer_po_no' => $order->dealer_order_snapshot['customer_po_no'] ?? '']);
        }
        $keyword = trim((string)$request->get('keyword', ''));
        if ($keyword !== '') {
            $query->where(static function ($match) use ($keyword): void {
                $match->where('sales_no', 'like', '%' . $keyword . '%')
                    ->orWhere('dealer_order_snapshot->customer', 'like', '%' . $keyword . '%');
            });
        }
        return $this->success(['orders' => $query->orderByDesc('id')->limit(30)->get()
            ->map(static fn ($order) => ['id' => $order->id, 'sales_no' => $order->sales_no,
                'customer' => $order->dealer_order_snapshot['customer'], 'date' => $order->order_date])->all()]);
    }

    /** 校验制单内容并保存独立历史快照。 */
    public function issue(Request $request): Response
    {
        $form = BaseValidate::make($request->post(), [
            'order_id' => 'required|integer|min:1',
            'type' => 'required|in:PI,INV,PL',
            'shipment_id' => 'required_unless:type,PI|nullable|integer|min:1',
            'locale' => 'required|in:zh-CN,en-US',
            'currency' => 'required|in:CNY,USD,EUR,GBP,JPY,HKD,AUD,CAD',
            'exchange_rate' => 'required|numeric|gt:0|max:1000000|decimal:0,6',
            'customer_po_no' => 'nullable|string|max:120',
            'terms' => 'nullable|string|max:120',
            'note' => 'nullable|string|max:3000',
        ])->goCheck();
        return $this->success(['id' => (new DealerTradeDocumentService())->issue($form)], '商务单据已签发');
    }

    /** 详情与导出使用同一授权查询及签发快照。 */
    public function detail(Request $request): Response
    {
        $service = new DealerTradeDocumentService();
        $row = $service->visibleDocuments(Context::get(DealerTokenAuthMiddleware::ACCOUNT))
            ->where('id', (int)$request->get('id'))->first();
        if ($row === null) {
            throw new BusinessException('单据不存在或无权查看', 404);
        }
        $snapshot = json_decode($row->snapshot, true, flags: JSON_THROW_ON_ERROR);
        if ($request->get('format') === 'pdf') {
            return response($service->pdf($row, $snapshot), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="' . $row->number . '.pdf"',
            ]);
        }
        unset($row->snapshot, $row->tenant_id, $row->created_by);
        return $this->success(['document' => (array)$row + $snapshot]);
    }
}
