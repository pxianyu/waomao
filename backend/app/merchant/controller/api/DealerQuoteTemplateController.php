<?php

declare(strict_types=1);

namespace app\merchant\controller\api;

use app\dealer\service\sales\DealerQuotationTemplateService;
use app\dto\PaginationDTO;
use app\merchant\model\DocTemplate;
use app\merchant\service\auth\CurrentUserContext;
use app\validate\BaseValidate;
use support\Db;
use Webman\Http\Request;
use Webman\Http\Response;

/** 提供商户报价模板列表、维护和默认设置。 */
final class DealerQuoteTemplateController extends BaseController
{
    /** 标准模板单列展示，自定义模板按页查询。 */
    public function index(Request $request): Response
    {
        $page = PaginationDTO::fromArray($request->get());
        $service = new DealerQuotationTemplateService();
        $templates = $service->templates();
        $company = Db::table('waimao_tenants')->where('id', CurrentUserContext::tenantId())->value('name');
        $standard = $service->standard($company, true) + ['is_default' => !(clone $templates)->where('dealer_quote_default', true)->exists()];
        $keyword = trim((string)$request->get('keyword', ''));
        if ($keyword !== '') {
            $templates->where('template_name', 'like', '%' . $keyword . '%');
        }
        $standardMatches = $keyword === '' || mb_stripos($standard['name'], $keyword) !== false;
        $total = (clone $templates)->count() + (int)$standardMatches;
        $limit = $page->limit - (int)($standardMatches && $page->page === 1);
        $records = $templates->orderByDesc('id')->offset(max(0, $page->offset() - (int)$standardMatches))->limit($limit)
            ->get()->map(static fn (DocTemplate $template): array => $service->view($template))->all();
        if ($standardMatches && $page->page === 1) {
            array_unshift($records, $standard);
        }
        return $this->success([
            'standard' => $standard, 'total' => $total, 'records' => $records,
        ]);
    }

    /** 校验模板表单后保存新建或编辑的模板。 */
    public function save(Request $request): Response
    {
        $form = BaseValidate::make($request->post(), [
            'id' => 'required|integer|min:0',
            'name' => 'required|string|max:60',
            'company' => 'required|string|max:80',
            'title' => 'required|string|max:40',
            'subject' => 'required|string|max:180',
            'body' => 'required|string|max:12000',
            'pdf' => 'required|boolean',
            'xlsx' => 'required|boolean',
            'enabled' => 'required|boolean',
            'standard' => 'sometimes|boolean',
        ], ['*' => '请检查报价模板字段和长度'])->goCheck();
        return $this->success(['id' => (new DealerQuotationTemplateService())->save($form)], '报价模板已保存');
    }

    /** 更换默认模板或删除自定义模板。 */
    public function change(Request $request): Response
    {
        $form = BaseValidate::make($request->post(), [
            'id' => 'required|integer|min:0',
            'action' => 'required|in:default,delete',
        ])->goCheck();
        (new DealerQuotationTemplateService())->change((int)$form['id'], $form['action']);
        return $this->success([], '报价模板已更新');
    }
}
