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
        $rows = (new DealerRebateService())->calculation((int)$form['id']);
        if ($request->path() === '/api/dealer-rebates/export') {
            return ExcelService::download('经销商返利测算.xlsx', ['经销商', '经营账套', '核销净额', '预计返利'],
                array_map(static fn (array $row): array => [$row['customer'], $row['book'], $row['net_amount'], $row['rebate_amount']], $rows));
        }
        return $this->success(['records' => $rows]);
    }
}
