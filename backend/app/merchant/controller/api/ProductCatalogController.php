<?php

declare(strict_types=1);

namespace app\merchant\controller\api;

use app\dto\PaginationDTO;
use app\dealer\service\sales\DealerQuotationService;
use app\exception\BusinessException;
use app\merchant\repository\product\ProductCatalogRepository;
use app\merchant\model\ProductCatalog;
use app\merchant\model\ProductBrand;
use app\merchant\model\ProductCategory;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\crm\SalesStoreService;
use app\merchant\service\product\ProductCatalogService;
use app\merchant\service\product\ProductCatalogTemplateService;
use app\service\ExcelService;
use app\validate\BaseValidate;
use Webman\Http\Request;
use Webman\Http\Response;

final class ProductCatalogController extends BaseController
{
    /**
     * 获取产品目录页面结构。
     */
    public function meta(Request $request): Response
    {
        $templates = new ProductCatalogTemplateService();
        $options = [];
        foreach ($templates->list('') as $template) {
            if ($template['enabled']) {
                $options[] = ['value' => $template['id'], 'label' => $template['name']];
            }
        }
        return $this->success([
            'title' => '商品目录',
            'channels' => (new DealerQuotationService())->merchantChannels(),
            'categories' => ProductCategory::enabledOptions(),
            'brands' => ProductBrand::forTenant(CurrentUserContext::tenantId())->orderBy('name')
                ->get(['id as value', 'name as label']),
            'searchFields' => [
                ['key' => 'catalog_no', 'label' => '目录编号', 'type' => 'text'],
                ['key' => 'name', 'label' => '目录名称', 'type' => 'text'],
                ['key' => 'remark', 'label' => '备注', 'type' => 'text'],
            ],
            'columns' => [
                ['key' => 'catalog_no', 'label' => '目录编号'],
                ['key' => 'name', 'label' => '目录名称'],
                ['key' => 'customer_name', 'label' => '经销商'],
                ['key' => 'product_count', 'label' => '商品数'],
            ],
            'formFields' => [
                ['key' => 'name', 'label' => '目录名称', 'type' => 'text', 'required' => true],
                ['key' => 'template_id', 'label' => '目录模板', 'type' => 'select', 'options' => $options],
                ['key' => 'show_company_info', 'label' => '显示公司信息', 'type' => 'select', 'options' => [
                    ['value' => 1, 'label' => '是'],
                    ['value' => 0, 'label' => '否'],
                ]],
                ['key' => 'show_price', 'label' => '显示商品价格', 'type' => 'select', 'options' => [
                    ['value' => 1, 'label' => '显示'],
                    ['value' => 0, 'label' => '隐藏'],
                ]],
                ['key' => 'valid_until', 'label' => '有效期至', 'type' => 'date'],
                ['key' => 'remark', 'label' => '备注', 'type' => 'textarea'],
            ],
            'formDefaults' => ['show_company_info' => 1, 'show_price' => 1, 'template_id' => $templates->defaultId()],
        ]);
    }

    /**
     * 获取产品目录列表。
     */
    public function list(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new ProductCatalogRepository())->page($pageQuery, [
            'keyword' => (string)$request->input('keyword', ''),
            'catalog_no' => (string)$request->input('catalog_no', ''),
            'name' => (string)$request->input('name', ''),
            'remark' => (string)$request->input('remark', ''),
            'status' => (string)$request->get('status'),
            'kind' => (string)$request->get('kind'),
        ]);

        return $this->success([
            'records' => $result['items'],
            'current' => $pageQuery->page,
            'size' => $pageQuery->limit,
            'total' => $result['total'],
            'status_counts' => $result['status_counts'],
        ]);
    }

    /**
     * 获取产品目录详情。
     */
    public function detail(Request $request): Response
    {
        return $this->success(['detail' => (new ProductCatalogRepository())->detail((int)$request->input('id', 0))]);
    }

    /**
     * 获取产品目录可选产品。
     */
    public function products(Request $request): Response
    {
        $page = PaginationDTO::fromArray($request->get());
        $result = (new ProductCatalogRepository())->productPicker($page, [
            'keyword' => (string)$request->input('keyword', ''),
            'name' => (string)$request->input('name', ''),
            'spec' => (string)$request->input('spec', ''),
            'attr1' => (string)$request->input('attr1', ''),
            'category_id' => (int)$request->input('category_id', 0),
            'ids' => (string)$request->input('ids', ''),
            'codes' => (string)$request->input('codes', ''),
            'store_id' => (int)$request->get('store_id', -1),
            'customer_id' => (int)$request->get('customer_id'),
        ]);
        return $this->paginated($result['items'], $result['total'], $page);
    }

    /** 按所选供货渠道搜索可生成专属目录的经销商。 */
    public function customers(Request $request): Response
    {
        $storeId = (int)$request->get('store_id', -1);
        $channels = (new DealerQuotationService())->merchantChannels();
        if (!in_array($storeId, array_column($channels, 'id'), true)) {
            throw new BusinessException('无权访问该渠道', 403);
        }
        $keyword = trim((string)$request->get('keyword'));
        $id = (int)$request->get('id');
        $customers = (new SalesStoreService())->dealerCustomers($storeId);
        if ($id > 0) {
            $customers->whereKey($id);
        } elseif ($keyword !== '') {
            $customers->where(static fn ($query) => $query->where('name_zh', 'like', '%' . $keyword . '%')
                ->orWhere('customer_no', $keyword));
        }
        return $this->success(['customers' => $customers->orderBy('name_zh')->limit(30)->get(['id', 'name_zh'])]);
    }

    /**
     * 获取产品目录 Vue 预览数据。
     */
    public function preview(Request $request): Response
    {
        return $this->success(['preview' => (new ProductCatalogService())->preview((int)$request->input('id', 0))]);
    }

    /**
     * 生成产品目录 PDF 文件。
     */
    public function savePdf(Request $request): Response
    {
        return $this->success(['pdf' => (new ProductCatalogService())->savePdf((int)$request->input('id', 0))], '目录PDF已生成');
    }

    /**
     * 下载产品目录 PDF 文件。
     */
    public function downloadPdf(Request $request): Response
    {
        try {
            $data = (new ProductCatalogService())->downloadPdf((int)$request->input('id', 0));
            $filename = (string)$data['filename'];

            return response((string)$data['content'])->withHeaders([
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="' . rawurlencode($filename) . '"; filename*=UTF-8\'\'' . rawurlencode($filename),
            ]);
        } catch (BusinessException $exception) {
            return response($exception->getMessage(), $exception->getCode() === 409 ? 409 : 404);
        }
    }

    /** 生成带目录 PDF 的邮件草稿，由本地邮箱客户端打开。 */
    public function downloadMail(Request $request): Response
    {
        $form = BaseValidate::make($request->post(), [
            'id' => 'required|integer|min:1', 'to' => 'required|email:rfc|max:254',
        ])->goCheck();
        $mail = (new ProductCatalogService())->draftMail((int)$form['id'], $form['to']);
        return response($mail['content'], 200, [
            'Content-Type' => 'message/rfc822',
            'Content-Disposition' => "attachment; filename*=UTF-8''" . rawurlencode($mail['filename']),
        ]);
    }

    /** 将同一份目录与阶梯价导出为可筛选的工作表。 */
    public function downloadExcel(Request $request): Response
    {
        $catalog = (new ProductCatalogService())->preview((int)$request->input('id', 0), true);
        $rows = [];
        foreach ($catalog['products'] as $product) {
            $base = [$product['product_no'], $product['sku_no'], $product['name_zh'], $product['spec_zh'],
                $product['unit_name'] ?? $product['unit_code'], $product['currency_code'], $product['dealer_standard_price'] ?? ''];
            if ($product['quantity_tiers'] === []) {
                $rows[] = [...$base, '', '', ''];
            }
            foreach ($product['quantity_tiers'] as $tier) {
                $rows[] = [...$base, $tier['min_quantity'], $tier['max_quantity'] ?? '', $tier['price']];
            }
        }
        return ExcelService::download($catalog['catalog_no'] . '.xlsx',
            ['商品编号', '货号', '商品', '规格', '单位', '币种', '标准价', '阶梯起订量', '阶梯上限', '阶梯单价'], $rows);
    }

    /**
     * 保存产品目录。
     */
    public function save(Request $request): Response
    {
        (new ProductCatalogRepository())->save($this->catalogForm($request), CurrentUserContext::userId());
        return $this->success([], '产品目录已保存');
    }

    /** 根据尚未保存的表单返回目录版式与商品快照。 */
    public function previewDraft(Request $request): Response
    {
        [$catalog, $products] = (new ProductCatalogRepository())->draft($this->catalogForm($request));
        if (!$catalog->show_price) {
            foreach ($products as &$product) {
                $product['dealer_standard_price'] = null;
                $product['quantity_tiers'] = [];
            }
            unset($product);
        }
        return $this->success(['preview' => [
            'name' => $catalog->name,
            'valid_until' => $catalog->valid_until,
            'show_company_info' => $catalog->show_company_info,
            'show_price' => $catalog->show_price,
            'template_snapshot' => $catalog->template_snapshot,
            'company_profile' => (new ProductCatalogService())->companyProfile(),
            'products' => array_values($products),
        ]]);
    }

    /** 预览和保存接收相同的表单字段。 */
    private function catalogForm(Request $request): array
    {
        $form = BaseValidate::make($request->post(), [
            'id' => 'nullable|integer|min:0',
            'name' => 'required|string|max:255',
            'show_company_info' => 'sometimes|boolean',
            'template_id' => 'nullable|integer|min:-2',
            'show_price' => 'sometimes|boolean',
            'valid_until' => 'nullable|date_format:Y-m-d',
            'customer_id' => 'nullable|integer|min:1',
            'store_id' => 'required_with:customer_id|nullable|integer|min:0',
            'product_scope' => 'sometimes|in:MANUAL,ALL,CATEGORY,BRAND',
            'category_id' => 'required_if:product_scope,CATEGORY|nullable|integer|min:1',
            'brand_id' => 'required_if:product_scope,BRAND|nullable|integer|min:1',
            'product_ids' => 'sometimes|json',
            'remark' => 'nullable|string|max:4000',
        ], ['name.required' => '请输入目录名称'])->goCheck();
        $scope = $form['product_scope'] ?? 'MANUAL';
        if ($scope === 'CATEGORY' && !ProductCategory::queryNotDeleted()->whereKey($form['category_id'])->exists()) {
            throw new BusinessException('商品分类不存在', 422);
        }
        if ($scope === 'BRAND' && !ProductBrand::forTenant(CurrentUserContext::tenantId())->whereKey($form['brand_id'])->exists()) {
            throw new BusinessException('商品品牌不存在', 422);
        }
        return [
            'id' => (int)($form['id'] ?? 0),
            'name' => trim($form['name']),
            'show_company_info' => (int)($form['show_company_info'] ?? 0),
            'show_price' => $form['show_price'] ?? null,
            'valid_until' => ($form['valid_until'] ?? '') ?: null,
            'customer_id' => isset($form['customer_id']) && $form['customer_id'] !== '' ? (int)$form['customer_id'] : null,
            'store_id' => (int)($form['store_id'] ?? 0),
            'template_id' => isset($form['template_id']) ? (int)$form['template_id'] : null,
            'remark' => trim($form['remark'] ?? ''),
            'product_ids' => $form['product_ids'] ?? '[]',
            'product_scope' => $scope,
            'category_id' => (int)($form['category_id'] ?? 0),
            'brand_id' => (int)($form['brand_id'] ?? 0),
        ];
    }

    /** 停止目录继续导出，同时保留历史记录。 */
    public function revoke(Request $request): Response
    {
        $form = BaseValidate::make($request->post(), ['id' => 'required|integer|min:1'])->goCheck();
        (new ProductCatalogRepository())->revoke((int)$form['id']);
        return $this->success([], '商品目录已撤销');
    }

    /** 商户显式生成普通目录的外部分享链接。 */
    public function share(Request $request): Response
    {
        $form = BaseValidate::make($request->post(), ['id' => 'required|integer|min:1'])->goCheck();
        return $this->success(['share' => (new ProductCatalogRepository())->share((int)$form['id'])]);
    }

    /** 对外只展示可公开商品，逐次复查有效期及撤销状态。 */
    public function shared(Request $request): Response
    {
        $share = (string)$request->post('share');
        $catalog = preg_match('/^[a-f0-9]{64}$/D', $share) ? ProductCatalog::query()
            ->where('public_share_hash', hash('sha256', $share))->whereNull('customer_id')->whereNull('deleted_at')->first() : null;
        if ($catalog === null || $catalog->displayStatus() !== 'ACTIVE') {
            return $this->error('目录分享链接已失效', 404)->withHeader('Cache-Control', 'no-store');
        }
        $preview = (new ProductCatalogRepository())->catalogDetails($catalog, null);
        $template = $preview['template_snapshot'];
        return $this->success([
            'name' => $preview['name'],
            'company' => $preview['show_company_info'] ? ($template['company'] ?? '') : '',
            'valid_until' => $preview['valid_until'],
            'show_image' => $template['show_image'] ?? true,
            'products' => array_map(static fn (array $product): array => array_intersect_key($product, array_flip([
                'sku_no', 'name_zh', 'spec_zh', 'unit_name', 'currency_code', 'dealer_standard_price', 'quantity_tiers', 'pic_url',
            ])), $preview['products']),
        ])->withHeader('Cache-Control', 'no-store');
    }

    /**
     * 删除产品目录。
     */
    public function delete(Request $request): Response
    {
        if (!(new ProductCatalogRepository())->deleteByIds($this->parseIds($request->input('ids', '')))) {
            throw new BusinessException('请选择要删除的产品目录');
        }

        return $this->success([], '产品目录已删除');
    }
}
