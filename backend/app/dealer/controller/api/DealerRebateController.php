<?php

declare(strict_types=1);

namespace app\dealer\controller\api;

use app\dealer\service\finance\DealerRebateService;
use app\dto\PaginationDTO;
use app\merchant\controller\api\BaseController;
use app\service\ExcelService;
use app\validate\BaseValidate;
use Webman\Http\Request;
use Webman\Http\Response;

/** 提供政策设置、返利试算和 Excel 下载。 */
final class DealerRebateController extends BaseController
{
    /** 读取政策列表与表单等级选项。 */
    public function index(Request $request): Response
    {
        $page = PaginationDTO::fromArray($request->get());
        $service = new DealerRebateService();
        $query = $service->policies();
        $keyword = trim((string)$request->get('keyword'));
        if ($keyword !== '') {
            $query->where('name', 'like', '%' . $keyword . '%');
        }
        return $this->success([
            'records' => (clone $query)->orderByDesc('id')->offset($page->offset())->limit($page->limit)->get()->all(),
            'total' => $query->count(),
            'levels' => $service->levels()->orderBy('l.store_id')->orderBy('l.sort')->orderBy('l.id')->get()->all(),
        ]);
    }

    /** 按新增或编辑动作校验授权并保存政策。 */
    public function save(Request $request): Response
    {
        $form = BaseValidate::make($request->post(), [
            'id' => 'nullable|integer|min:0',
            'name' => 'required|string|max:120',
            'level_id' => 'nullable|integer|min:1',
            'start_date' => 'required|date_format:Y-m-d',
            'end_date' => 'required|date_format:Y-m-d|after_or_equal:start_date',
            'minimum_amount' => ['required', 'regex:/^\d{1,14}(?:\.\d{1,4})?$/D'],
            'rate' => ['required', 'numeric', 'gt:0', 'lte:100', 'regex:/^\d{1,3}(?:\.\d{1,4})?$/D'],
        ], ['*' => '请填写有效的名称、等级、日期、金额门槛和返利比例'])->goCheck();
        return $this->success(['id' => (new DealerRebateService())->save($form)], '返利政策已保存');
    }

    /** 预览与导出使用同一测算结果。 */
    public function calculate(Request $request): Response
    {
        $form = BaseValidate::make($request->get(), ['id' => 'required|integer|min:1'])->goCheck();
        $service = new DealerRebateService();
        $policy = $service->policy((int)$form['id'], lock: false);
        $rows = $service->calculation($policy, null, null);
        if ($request->path() === '/api/dealer-rebates/export') {
            $statusMap = ['SETTLED' => '已结算', 'PENDING' => '待结算', 'INELIGIBLE' => '未达门槛'];
            return ExcelService::download(
                '经销商返利测算.xlsx',
                ['经销商', '经营账套', '核销净额', '预计返利', '结算状态', '已冲减应收', '结算流水号', '实际结算金额'],
                array_map(static fn (array $row): array => [
                    $row['customer'],
                    $row['book'],
                    $row['net_amount'],
                    $row['rebate_amount'],
                    $statusMap[$row['settlement_status']] ?? $row['settlement_status'],
                    $row['allocated_amount'] ?? '0.00',
                    $row['payout_reference'] ?? '',
                    $row['settled_amount'] ?? '',
                ], $rows)
            );
        }
        return $this->success(['records' => $rows, 'policy' => $policy]);
    }

    /** 确认执行返利冲减应收或线下兑付结算。 */
    public function settle(Request $request): Response
    {
        $form = BaseValidate::make($request->post(), [
            'policy_id' => 'required|integer|min:1',
            'customer_id' => 'required|integer|min:1',
            'accounting_store_id' => 'required|integer|min:0',
            'expected_rebate_amount' => 'required|string|regex:/^\d{1,16}(?:\.\d{1,2})?$/D',
            'mode' => 'required|in:CREDIT_OFFSET,CASH_PAYOUT',
            'payout_reference' => 'nullable|string|max:120',
            'remark' => 'nullable|string|max:500',
        ], [
            'expected_rebate_amount.*' => '请刷新测算并确认返利金额',
            '*' => '请选择有效的返利政策、经销商、账套与结算方式',
        ])->goCheck();

        $result = (new DealerRebateService())->settle(
            (int)$form['policy_id'],
            (int)$form['customer_id'],
            (int)$form['accounting_store_id'],
            $form['expected_rebate_amount'],
            (string)$form['mode'],
            (string)($form['payout_reference'] ?? ''),
            (string)($form['remark'] ?? '')
        );
        return $this->success($result, $form['mode'] === DealerRebateService::MODE_CREDIT_OFFSET ? '返利已生成冲账凭证并自动核销未清应收' : '返利兑付已登记');
    }

    /** 分页读取返利结算历史记录。 */
    public function settlements(Request $request): Response
    {
        $page = PaginationDTO::fromArray($request->get());
        $policyId = (int)$request->get('policy_id', 0);
        $keyword = trim((string)$request->get('keyword', ''));
        $query = (new DealerRebateService())->settlementsQuery($policyId > 0 ? $policyId : null, $keyword);
        $total = (clone $query)->count();
        $records = $query->orderByDesc('s.id')->offset($page->offset())->limit($page->limit)->get()->map(static fn ($row): array => [
            'id' => (int)$row->id,
            'policy_id' => (int)$row->policy_id,
            'policy_name' => $row->policy_name,
            'customer_id' => (int)$row->customer_id,
            'customer' => $row->customer,
            'accounting_store_id' => (int)$row->accounting_store_id,
            'book' => $row->book ?? '厂家统一账套',
            'net_amount' => \app\service\Money::format($row->net_amount, 2),
            'rebate_amount' => \app\service\Money::format($row->rebate_amount, 2),
            'settled_amount' => \app\service\Money::format($row->settled_amount, 2),
            'allocated_amount' => \app\service\Money::format($row->allocated_amount, 2),
            'mode' => $row->mode,
            'voucher_id' => $row->voucher_id !== null ? (int)$row->voucher_id : null,
            'payout_reference' => $row->payout_reference,
            'remark' => $row->remark,
            'operator' => $row->operator_name ?: $row->operator_username ?: '-',
            'settled_at' => $row->settled_at,
        ])->all();
        return $this->success(['records' => $records, 'total' => $total]);
    }
}
