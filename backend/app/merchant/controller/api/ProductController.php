<?php

declare(strict_types=1);

namespace app\merchant\controller\api;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\merchant\model\ProductAttribute;
use app\merchant\model\ProductBrand;
use app\merchant\model\ProductSpecTemplate;
use app\merchant\model\Product;
use app\merchant\model\ProductCategory;
use app\merchant\model\StockLedger;
use app\merchant\repository\product\ProductCategoryRepository;
use app\merchant\repository\product\ProductRepository;
use app\merchant\model\CustomerCategory;
use app\merchant\model\SalesStore;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\crm\SalesStoreService;
use app\merchant\service\product\ProductCrudService;
use app\merchant\service\product\ProductTransferService;
use app\merchant\service\product\ProductService;
use app\merchant\service\system\DataScopeService;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\validate\ProductAttributeValidate;
use app\merchant\validate\ProductBrandValidate;
use app\merchant\validate\ProductSpecValidate;
use app\merchant\validate\ProductStatusValidate;
use app\validate\BaseValidate;
use Illuminate\Database\UniqueConstraintViolationException;
use support\Db;
use Webman\Http\Request;
use Webman\Http\Response;
use Webman\Http\UploadFile;

/** 商户商品中心、分类、自定义属性及商品导入导出接口。 */
final class ProductController extends BaseController
{
    /**
     * 获取产品列表页面结构。
     */
    public function meta(Request $request): Response
    {
        $categoryOptions = (new ProductCrudService())->productCategoryOptions();
        $allowedUserIds = (new DataScopeService())->resolveAllowedUserIds(
            CurrentUserContext::userId(), 'waimao.page.product_list'
        );
        $brands = ProductBrand::forTenant(CurrentUserContext::tenantId())->orderBy('name')
            ->get(['id as value', 'name as label']);
        $searchFields = [
            ['key' => 'keyword', 'label' => '商品名称 / 编号', 'type' => 'text'],
            ['key' => 'category_id', 'label' => '商品分类', 'type' => 'select', 'options' => $categoryOptions],
            ['key' => 'brand_id', 'label' => '商品品牌', 'type' => 'select', 'options' => $brands],
            ['key' => 'status', 'label' => '状态', 'type' => 'select', 'options' => [
                ['value' => '1', 'label' => '在售'], ['value' => '0', 'label' => '停售'],
            ]],
        ];
        $columns = [
            ['key' => 'name_zh', 'label' => '商品 / 编号', 'width' => 230],
            ['key' => 'category_name', 'label' => '分类', 'width' => 120],
            ['key' => 'brand_name', 'label' => '品牌', 'width' => 120],
            ['key' => 'spec_zh', 'label' => '规格 SKU', 'width' => 165],
            ['key' => 'dealer_standard_price', 'label' => '标准售价', 'width' => 115],
            ['key' => 'factory_stock', 'label' => '库存（厂家）', 'width' => 115],
            ['key' => 'status', 'label' => '状态', 'width' => 80],
        ];

        $formFields = [
            ['key' => 'product_no', 'label' => '产品编号', 'type' => 'text'],
            ['key' => 'sku_no', 'label' => '货号', 'type' => 'text'],
            ['key' => 'category_id', 'label' => '产品分类', 'type' => 'select', 'required' => true, 'options' => $categoryOptions],
            ['key' => 'brand_id', 'label' => '商品品牌', 'type' => 'select', 'options' => $brands],
            ['key' => 'name_zh', 'label' => '产品名称', 'type' => 'text', 'required' => true],
            ['key' => 'name_en', 'label' => '英文名称', 'type' => 'text'],
            ['key' => 'model', 'label' => '型号', 'type' => 'text'],
            ['key' => 'unit_code', 'label' => '单位', 'type' => 'select', 'required' => true, 'options' => (new ProductCrudService())->unitOptions()],
            ['key' => 'purchase_price', 'label' => '采购价', 'type' => 'number'],
            ['key' => 'sales_price', 'label' => '外贸销售价(USD)', 'type' => 'number'],
            ['key' => 'dealer_standard_price', 'label' => '经销商标准销售价(人民币)', 'type' => 'number', 'required' => true],
            ['key' => 'suggested_retail_price', 'label' => '建议零售价/指导价(人民币)', 'type' => 'number'],
            ['key' => 'dealer_barcode', 'label' => '订货商品条码', 'type' => 'text'],
            ['key' => 'dealer_min_quantity', 'label' => '经销商起订量', 'type' => 'number'],
            ['key' => 'dealer_order_multiple', 'label' => '订货倍数', 'type' => 'number'],
            ['key' => 'dealer_max_quantity', 'label' => '单商品限购量', 'type' => 'number'],
            ['key' => 'dealer_commission_enabled', 'label' => '参与经销商销售提成', 'type' => 'select', 'options' => [
                ['value' => '1', 'label' => '参与'], ['value' => '0', 'label' => '不参与'],
            ]],
            ['key' => 'currency_code', 'label' => '币种', 'type' => 'text'],
            ['key' => 'spec_zh', 'label' => '中文规格', 'type' => 'textarea'],
            ['key' => 'spec_en', 'label' => '英文规格', 'type' => 'textarea'],
            ['key' => 'hs_code', 'label' => '海关编码', 'type' => 'text'],
            ['key' => 'pic', 'label' => '产品图片', 'type' => 'image'],
            ['key' => 'detail_html', 'label' => '产品详情', 'type' => 'richtext'],
            ['key' => 'package_unit', 'label' => '包装单位', 'type' => 'select', 'required' => true, 'options' => (new ProductCrudService())->packageUnitOptions()],
            ['key' => 'inner_qty', 'label' => '内装数量', 'type' => 'number'],
            ['key' => 'length_cm', 'label' => '长(cm)', 'type' => 'number'],
            ['key' => 'width_cm', 'label' => '宽(cm)', 'type' => 'number'],
            ['key' => 'height_cm', 'label' => '高(cm)', 'type' => 'number'],
            ['key' => 'volume_m3', 'label' => '体积(m3)', 'type' => 'number'],
            ['key' => 'net_weight', 'label' => '净重(kg)', 'type' => 'number'],
            ['key' => 'gross_weight', 'label' => '毛重(kg)', 'type' => 'number'],
            ['key' => 'folder_path', 'label' => '文件夹', 'type' => 'text'],
            ['key' => 'remark', 'label' => '备注', 'type' => 'textarea'],
        ];
        return $this->success([
            'title' => '商品中心',
            'searchFields' => $searchFields,
            'columns' => $columns,
            'formFields' => $formFields,
            'attributes' => ProductAttribute::forTenant(CurrentUserContext::tenantId())->where('enabled', true)
                ->get(['id', 'name', 'type', 'options', 'category_id', 'required']),
            'formDefaults' => ['currency_code' => 'CNY', 'status' => 1, 'dealer_min_quantity' => 1, 'dealer_order_multiple' => 1],
            'dealerPricing' => [
                'types' => CustomerCategory::queryNotDeleted()->orderBy('name')->get(['id', 'name']),
                'levels' => Db::table('dealer_price_levels')->where(['tenant_id' => CurrentUserContext::tenantId(), 'status' => 1])
                    ->where(static fn ($levels) => $levels->where('store_id', 0)
                        ->orWhereIn('store_id', SalesStore::accessible()->where('mode', SalesStore::INDEPENDENT)->select('sales_stores.id')))
                    ->orderBy('name')->get(['id', 'name', 'store_id']),
                'stores' => SalesStore::accessible()->orderBy('name')->get(['id', 'name', 'mode']),
            ],
            'productSummary' => (new ProductRepository())->summary($allowedUserIds),
        ]);
    }

    /** 按名称查询品牌及当前商户的商品引用数。 */
    public function brands(Request $request): Response
    {
        $tenantId = CurrentUserContext::tenantId();
        $page = PaginationDTO::fromArray($request->get());
        $query = ProductBrand::forTenant($tenantId);
        $keyword = trim((string)$request->get('keyword', ''));
        if ($keyword !== '') {
            $query->where('name', 'like', '%' . $keyword . '%');
        }
        $total = (clone $query)->count();
        $items = $query->withCount([
            'products as product_count' => static fn ($products) => $products
                ->where('tenant_id', $tenantId)->whereNull('deleted_at')
                ->where(static fn ($products) => $products->whereNull('variant_parent_id')
                    ->orWhereColumn('variant_parent_id', 'products.id')),
            'products as sku_count' => static fn ($products) => $products
                ->where('tenant_id', $tenantId)->whereNull('deleted_at'),
        ])
            ->orderBy('name')->orderBy('id')->offset($page->offset())->limit($page->limit)->get();

        return $this->paginated($items->toArray(), $total, $page);
    }

    /** 新增或更名当前商户的品牌。 */
    public function saveBrand(Request $request): Response
    {
        $form = $request->post();
        if (is_string($form['name'] ?? null)) {
            $form['name'] = trim($form['name']);
        }
        $form = ProductBrandValidate::make($form)->goCheck((int)($form['id'] ?? 0) > 0 ? 'update' : 'create');
        $tenantId = CurrentUserContext::tenantId();
        $brand = new ProductBrand();
        if (isset($form['id'])) {
            $brand = ProductBrand::forTenant($tenantId)->find($form['id']);
            if ($brand === null) {
                throw new BusinessException('商品品牌不存在', 404);
            }
        }
        $brand->tenant_id = $tenantId;
        $brand->name = $form['name'];
        try {
            $brand->save();
        } catch (UniqueConstraintViolationException) {
            throw new BusinessException('商品品牌名称已存在', 409);
        }

        return $this->success(['id' => (int)$brand->id], '商品品牌已保存');
    }

    /** 移除没有引用的品牌，保留回收站商品的关联。 */
    public function deleteBrand(Request $request): Response
    {
        $form = ProductBrandValidate::make($request->post())->goCheck('delete');
        ProductBrand::deleteUnused(CurrentUserContext::tenantId(), (int)$form['id']);

        return $this->success([], '商品品牌已删除');
    }

    /** 分页返回当前商户的规格模板。 */
    public function specTemplates(Request $request): Response
    {
        $page = PaginationDTO::fromArray($request->get());
        $query = ProductSpecTemplate::forTenant(CurrentUserContext::tenantId());
        $keyword = trim((string)$request->get('keyword', ''));
        if ($keyword !== '') {
            $query->where('name', 'like', '%' . $keyword . '%');
        }
        $total = $query->count();
        $items = $query->orderBy('name')->orderBy('id')->offset($page->offset())->limit($page->limit)
            ->get(['id', 'name', 'axes']);

        return $this->paginated($items->toArray(), $total, $page);
    }

    /** 保存可复用的规格维度，已建商品使用保存时的规格描述。 */
    public function saveSpecTemplate(Request $request): Response
    {
        $input = $request->post();
        if (is_string($input['name'] ?? null)) {
            $input['name'] = trim($input['name']);
        }
        $form = ProductSpecValidate::make($input)->goCheck('template');
        $tenantId = CurrentUserContext::tenantId();
        $template = new ProductSpecTemplate();
        if (isset($form['id'])) {
            $template = ProductSpecTemplate::forTenant($tenantId)->find($form['id']);
            if ($template === null) {
                throw new BusinessException('规格模板不存在', 404);
            }
        }
        $template->tenant_id = $tenantId;
        $template->name = $form['name'];
        $template->axes = ProductSpecTemplate::parseAxes($form['axes']);
        try {
            $template->save();
        } catch (UniqueConstraintViolationException) {
            throw new BusinessException('规格模板名称已存在', 409);
        }

        return $this->success(['id' => (int)$template->id], '规格模板已保存');
    }

    /** 返回属性维护页所需的定义和分类。 */
    public function attributes(Request $request): Response
    {
        return $this->success([
            'items' => ProductAttribute::forTenant(CurrentUserContext::tenantId())->get(),
            'categories' => (new ProductCrudService())->productCategoryOptions(),
        ]);
    }

    /** 新增或维护属性，已有属性的代码与类型保持稳定。 */
    public function saveAttribute(Request $request): Response
    {
        $form = $request->post();
        $form['name'] = trim((string)($form['name'] ?? ''));
        $form = ProductAttributeValidate::make($form)->goCheck();
        $tenantId = CurrentUserContext::tenantId();
        if ($form['category_id'] > 0 && !ProductCategory::queryNotDeleted()->whereKey($form['category_id'])->exists()) {
            throw new BusinessException('商品分类不存在', 422);
        }
        $attribute = $form['id'] > 0 ? ProductAttribute::forTenant($tenantId)->find($form['id']) : new ProductAttribute();
        if ($attribute === null) {
            throw new BusinessException('商品属性不存在', 404);
        }
        if ($attribute->exists && ($attribute->code !== $form['code'] || $attribute->type !== $form['type']
            || ($attribute->type === 'enum' && array_diff($attribute->options, $form['options']) !== []))) {
            throw new BusinessException('已建属性的代码和类型不可变更，单选选项只可追加', 422);
        }
        unset($form['id']);
        if ($form['type'] !== 'enum') {
            $form['options'] = [];
        }
        try {
            $attribute->fill($form + ['tenant_id' => $tenantId])->save();
        } catch (UniqueConstraintViolationException) {
            throw new BusinessException('属性代码已存在', 422);
        }
        return $this->success(['id' => $attribute->id], '商品属性已保存');
    }

    public function pricingCustomers(Request $request): Response
    {
        $storeId = (int)$request->get('store_id', 0);
        if ($storeId > 0) {
            SalesStore::requireAccessible($storeId, false);
        }
        $term = '%' . trim((string)$request->get('keyword', '')) . '%';
        $query = (new SalesStoreService())->dealerCustomers($storeId)
            ->where(static fn ($search) => $search->where('name_zh', 'like', $term)->orWhere('customer_no', 'like', $term));
        if (($id = (int)$request->get('id')) > 0) {
            $query->whereKey($id);
        }
        $ids = trim((string)$request->get('ids', ''));
        if ($ids !== '') {
            if (!preg_match('/^\d+(?:,\d+){0,199}$/D', $ids)) {
                throw new BusinessException('经销商选项格式错误');
            }
            return $this->success(['items' => $query->whereKey(array_map('intval', explode(',', $ids)))->orderBy('name_zh')->get(['id', 'name_zh as name'])]);
        }
        return $this->success(['items' => $query->orderBy('name_zh')->limit(30)->get(['id', 'name_zh as name'])]);
    }

    /**
     * 获取产品列表。
     */
    public function list(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $view = (string)$request->input('view', 'spu');
        if (!in_array($view, ['spu', 'sku'], true)) {
            throw new BusinessException('商品列表视图无效', 422);
        }
        $allowedUserIds = (new DataScopeService())->resolveAllowedUserIds(
            CurrentUserContext::userId(), 'waimao.page.product_list'
        );
        $result = (new ProductRepository())->page($pageQuery, $this->filters($request) + [
            'product_no' => (string)$request->input('product_no', ''),
            'sku_no' => (string)$request->input('sku_no', ''),
            'name_zh' => (string)$request->input('name_zh', ''),
            'hs_code' => (string)$request->input('hs_code', ''),
            'attr1' => (string)$request->input('attr1', ''),
            'attr2' => (string)$request->input('attr2', ''),
            'attr3' => (string)$request->input('attr3', ''),
            'attr4' => (string)$request->input('attr4', ''),
            'attr5' => (string)$request->input('attr5', ''),
            'attr6' => (string)$request->input('attr6', ''),
            'attr7' => (string)$request->input('attr7', ''),
            'attr8' => (string)$request->input('attr8', ''),
            'attr9' => (string)$request->input('attr9', ''),
            'attr10' => (string)$request->input('attr10', ''),
        ], $allowedUserIds, $view);

        if ($view === 'sku') {
            $tenantId = CurrentUserContext::tenantId();
            $stock = Db::table('stock_ledgers as sl')->where('sl.tenant_id', $tenantId)
                ->whereIn('sl.product_id', array_column($result['items'], 'id'))
                ->whereIn('sl.warehouse_id', Db::table('warehouses')->where(['tenant_id' => $tenantId, 'status' => 1])
                    ->whereNull('deleted_at')->select('id'))
                ->groupBy('sl.product_id')->select('sl.product_id')
                ->selectRaw(StockLedger::stockQtyExpression() . ' as quantity')->pluck('quantity', 'product_id');
            foreach ($result['items'] as &$item) {
                $item['factory_stock'] = $stock[$item['id']] ?? '0';
            }
            unset($item);
        }
        return $this->paginated($result['items'], (int)$result['total'], $pageQuery);
    }

    /**
     * 获取产品详情表单数据。
     */
    public function detail(Request $request): Response
    {
        return $this->success(['detail' => (new ProductCrudService())->productFind(
            (int)$request->input('id', 0),
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId(), 'waimao.page.product_list')
        )]);
    }

    /**
     * 获取产品分类管理页面结构。
     */
    public function typeMeta(Request $request): Response
    {
        $parentOptions = array_merge(
            [['value' => '0', 'label' => '根分类']],
            (new ProductCrudService())->productCategoryOptions()
        );

        return $this->success([
            'title' => '产品分类管理',
            'searchFields' => [
                ['key' => 'name', 'label' => '分类名称', 'type' => 'text'],
            ],
            'formFields' => [
                ['key' => 'parent_id', 'label' => '上级分类', 'type' => 'select', 'options' => $parentOptions],
                ['key' => 'name', 'label' => '分类名称', 'type' => 'text', 'required' => true],
                ['key' => 'sort', 'label' => '排序', 'type' => 'number'],
                ['key' => 'remark', 'label' => '备注', 'type' => 'textarea'],
            ],
        ]);
    }

    /**
     * 获取产品分类列表。
     */
    public function types(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new ProductCategoryRepository())->page($pageQuery, trim((string)$request->get('name', '')));

        return $this->paginated($result['items'], (int)$result['total'], $pageQuery);
    }

    /**
     * 保存产品分类。
     */
    public function saveType(Request $request): Response
    {
        $input = $request->post();
        if (is_string($input['name'] ?? null)) {
            $input['name'] = trim($input['name']);
        }
        $form = BaseValidate::make($input, [
            'id' => 'sometimes|integer|min:0',
            'parent_id' => 'sometimes|integer|min:0',
            'name' => 'required|string|max:120',
            'sort' => 'sometimes|integer|between:-2147483648,2147483647',
            'remark' => 'nullable|string|max:255',
        ], ['name.*' => '请输入 120 字以内的分类名称'])->goCheck();
        (new ProductCategoryRepository())->save($form);

        return $this->success([], '产品分类已保存');
    }

    /**
     * 删除产品分类。
     */
    public function deleteType(Request $request): Response
    {
        $ids = array_values(array_filter(array_map('intval', explode(',', (string)$request->post('ids', '')))));
        if ($ids === []) {
            throw new BusinessException('请选择要删除的分类');
        }
        if (!(new ProductCategoryRepository())->delete($ids)) {
            throw new BusinessException('存在下级分类或商品引用，或分类已删除');
        }

        return $this->success(['deleted' => true], '产品分类已删除');
    }

    /**
     * 复制产品主档。
     */
    public function copy(Request $request): Response
    {
        $product = (new ProductRepository())->copyById(
            (int)$request->input('id', 0),
            CurrentUserContext::userId(),
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId(), 'waimao.page.product_list')
        );
        return $this->success(['product' => $product->toArray()], '产品已复制');
    }

    /**
     * 获取产品极速报价模板。
     */
    public function quickQuoteTemplates(Request $request): Response
    {
        return $this->success(['items' => (new ProductService())->quickQuoteTemplates()]);
    }

    /**
     * 下载产品极速报价文件。
     */
    public function quickQuoteDownload(Request $request): Response
    {
        try {
            $data = (new ProductService())->quickQuoteDownloadPayload(
                (string)$request->input('ids', ''),
                (int)$request->input('template_id', 0),
                (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId(), 'waimao.page.product_list')
            );
            $filename = (string)$data['filename'];

            return response((string)$data['content'])->withHeaders([
                'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="' . rawurlencode($filename) . '"; filename*=UTF-8\'\'' . rawurlencode($filename),
            ]);
        } catch (BusinessException $exception) {
            return response($exception->getMessage(), 400);
        }
    }
    /**
     * 导出当前筛选下的产品 CSV。
     */
    public function export(Request $request): Response
    {
        try {
            $withImage = (int)$request->input('with_image', 0) > 0;
            $data = (new ProductTransferService())->exportAll(
                $this->filters($request),
                $withImage,
                (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId(), 'waimao.page.product_list')
            );
            return $this->csvFileResponse($data);
        } catch (BusinessException $exception) {
            return response($exception->getMessage(), 404);
        }
    }

    /**
     * 导出当前页产品 CSV。
     */
    public function exportCurrent(Request $request): Response
    {
        try {
            $withImage = (int)$request->input('with_image', 0) > 0;
            $data = (new ProductTransferService())->exportCurrent(
                PaginationDTO::fromArray($request->all()),
                $this->filters($request),
                $withImage,
                (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId(), 'waimao.page.product_list')
            );

            return $this->csvFileResponse($data);
        } catch (BusinessException $exception) {
            return response($exception->getMessage(), 400);
        }
    }

    /**
     * 导出选中的产品 CSV。
     */
    public function exportSelected(Request $request): Response
    {
        try {
            $withImage = (int)$request->input('with_image', 0) > 0;
            $data = (new ProductTransferService())->exportSelected(
                (string)$request->input('ids', ''),
                $withImage,
                (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId(), 'waimao.page.product_list')
            );
            return $this->csvFileResponse($data);
        } catch (BusinessException $exception) {
            return response($exception->getMessage(), 400);
        }
    }

    /**
     * 预览产品 CSV 导入结果，不写入产品主档。
     */
    public function importPreview(Request $request): Response
    {
        $file = $request->file('file');
        if (!$file instanceof UploadFile) {
            throw new BusinessException('请上传 CSV 文件');
        }

        $mode = trim((string)$request->input('mode', 'upsert'));
        if (!in_array($mode, ['upsert', 'update_only'], true)) {
            throw new BusinessException('导入模式无效');
        }

        return $this->success((new ProductTransferService())->previewProducts(
            $file,
            CurrentUserContext::userId(),
            $mode,
            $this->productImportImageMap($request),
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId(), 'waimao.page.product_list')
        ), '产品导入预览完成');
    }

    /**
     * 导入产品 CSV。
     */
    public function import(Request $request): Response
    {
        $file = $request->file('file');
        if (!$file instanceof UploadFile) {
            throw new BusinessException('请上传 CSV 文件');
        }

        $mode = trim((string)$request->input('mode', 'upsert'));
        if (!in_array($mode, ['upsert', 'update_only'], true)) {
            throw new BusinessException('导入模式无效');
        }

        return $this->success((new ProductTransferService())->importProducts(
            $file,
            CurrentUserContext::userId(),
            $mode,
            $this->productImportImageMap($request),
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId(), 'waimao.page.product_list')
        ), '产品导入完成');
    }

    /**
     * 下载产品导入 CSV 模板。
     */
    public function importTemplate(Request $request): Response
    {
        $filename = 'product_import_template.csv';
        return response((new ProductTransferService())->importTemplateContent())->withHeaders([
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"; filename*=UTF-8\'\'' . rawurlencode($filename),
        ]);
    }

    /**
     * 上传产品图片。
     */
    public function uploadImage(Request $request): Response
    {
        $file = $request->file('file');
        if (!$file instanceof UploadFile || !$file->isValid()) {
            throw new BusinessException('请选择有效图片');
        }

        $extension = strtolower((string)$file->getUploadExtension());
        if (!in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
            throw new BusinessException('仅支持 jpg/jpeg/png/gif/webp');
        }

        $relativePath = 'data/imgs/' . date('Ymd') . '/' . bin2hex(random_bytes(16)) . '.' . $extension;
        $fullPath = public_path() . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
        $directory = dirname($fullPath);
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new BusinessException('创建图片目录失败');
        }
        if ($file->move($fullPath) === false) {
            throw new BusinessException('保存图片失败');
        }

        return $this->success(['path' => '/' . $relativePath, 'url' => '/' . $relativePath], '图片已上传');
    }

    /**
     * 保存产品主档。
     */
    public function save(Request $request): Response
    {
        $schemes = $request->input('dealer_price_schemes', []);
        if (!is_array($schemes)) {
            throw new BusinessException('请提交商品阶梯价方案列表');
        }
        $brand = ProductBrandValidate::make($request->post())->goCheck('assign');
        $units = \app\validate\BaseValidate::make($request->post(), [
            'dealer_order_units' => 'sometimes|nullable|array|list|max:20',
            'dealer_order_units.*' => 'array:unit_code,factor,price,suggested_retail_price,barcode',
            'dealer_order_units.*.unit_code' => 'required|string|max:60|distinct:ignore_case',
            'dealer_order_units.*.factor' => 'required|integer|between:2,999999',
            'dealer_order_units.*.price' => ['required', 'regex:/^\d{1,14}(?:\.\d{1,4})?$/D', 'numeric', 'gt:0'],
            'dealer_order_units.*.suggested_retail_price' => ['nullable', 'regex:/^\d{1,14}(?:\.\d{1,4})?$/D'],
            'dealer_order_units.*.barcode' => 'nullable|string|max:64',
            'dealer_barcodes' => 'sometimes|nullable|array|list|max:20',
            'dealer_barcodes.*' => 'required|string|max:64',
            'sync_common_to_variants' => 'sometimes|boolean',
            'variant_updates' => 'sometimes|nullable|array|list|max:100',
            'variant_updates.*' => 'required|array:id,sku_no,dealer_standard_price,suggested_retail_price,dealer_barcode,dealer_barcodes,dealer_order_units,status',
            'variant_updates.*.id' => 'required|integer|min:1',
            'variant_updates.*.sku_no' => 'sometimes|string|max:60',
            'variant_updates.*.dealer_standard_price' => ['sometimes', 'regex:/^\d{1,14}(?:\.\d{1,4})?$/D', 'numeric', 'gt:0'],
            'variant_updates.*.suggested_retail_price' => ['sometimes', 'nullable', 'regex:/^\d{1,14}(?:\.\d{1,4})?$/D'],
            'variant_updates.*.dealer_barcode' => 'sometimes|nullable|string|max:64',
            'variant_updates.*.dealer_barcodes' => 'sometimes|nullable|array|list|max:20',
            'variant_updates.*.dealer_order_units' => 'sometimes|nullable|array|list|max:20',
            'variant_updates.*.status' => 'sometimes|integer|in:0,1',
        ], ['*' => '请填写有效的订货单位、条码、换算倍数及规格定价'])->goCheck();
        $spec = ProductSpecValidate::make($request->post())->goCheck('variants');
        $variants = $spec['variants'] ?? [];
        if ($variants !== [] && !CurrentUserContext::canAny(['waimao.page.product_list.create'])) {
            throw new BusinessException('无权新增商品规格', 403);
        }
        foreach ($variants as &$variant) {
            $variant['sku_no'] = trim($variant['sku_no']);
            $variant['spec_zh'] = trim($variant['spec_zh']);
            if (array_key_exists('dealer_standard_price', $variant)) {
                $variant['dealer_standard_price'] = trim((string)$variant['dealer_standard_price']);
            }
            if (array_key_exists('suggested_retail_price', $variant)) {
                $variant['suggested_retail_price'] = trim((string)$variant['suggested_retail_price']);
            }
            if (array_key_exists('dealer_barcode', $variant)) {
                $variant['dealer_barcode'] = trim((string)($variant['dealer_barcode'] ?? ''));
            }
        }
        unset($variant);
        $productId = (new ProductCrudService())->productSave([
            'id' => (int)$request->input('id', 0),
            'product_no' => trim((string)$request->input('product_no', '')),
            'sku_no' => trim((string)$request->input('sku_no', '')),
            'category_id' => (int)$request->input('category_id', 0),
            'name_zh' => trim((string)$request->input('name_zh', '')),
            'name_en' => trim((string)$request->input('name_en', '')),
            'model' => trim((string)$request->input('model', '')),
            'unit_code' => trim((string)$request->input('unit_code', '')),
            'purchase_price' => (string)$request->input('purchase_price', '0'),
            'sales_price' => (string)$request->input('sales_price', '0'),
            'dealer_standard_price' => (string)$request->input('dealer_standard_price', ''),
            'suggested_retail_price' => (string)$request->input('suggested_retail_price', ''),
            'dealer_barcode' => (string)$request->input('dealer_barcode', ''),
            'dealer_min_quantity' => $request->input('dealer_min_quantity', 1),
            'dealer_order_multiple' => $request->input('dealer_order_multiple', 1),
            'dealer_max_quantity' => $request->input('dealer_max_quantity'),
            'dealer_sell_scope' => $request->input('dealer_sell_scope'),
            'dealer_tiers_enabled' => $request->input('dealer_tiers_enabled', false),
            'dealer_price_schemes' => $schemes,
            'dealer_commission_enabled' => $request->input('dealer_commission_enabled'),
            'currency_code' => trim((string)$request->input('currency_code', 'CNY')),
            'spec_zh' => trim((string)$request->input('spec_zh', '')),
            'spec_en' => trim((string)$request->input('spec_en', '')),
            'hs_code' => trim((string)$request->input('hs_code', '')),
            'pic' => trim((string)$request->input('pic', '')),
            'detail_html' => trim((string)$request->input('detail_html', '')),
            'package_unit' => trim((string)$request->input('package_unit', '')),
            'inner_qty' => (string)$request->input('inner_qty', '0'),
            'length_cm' => (string)$request->input('length_cm', '0'),
            'width_cm' => (string)$request->input('width_cm', '0'),
            'height_cm' => (string)$request->input('height_cm', '0'),
            'volume_m3' => (string)$request->input('volume_m3', '0'),
            'net_weight' => (string)$request->input('net_weight', '0'),
            'gross_weight' => (string)$request->input('gross_weight', '0'),
            'folder_path' => trim((string)$request->input('folder_path', '')),
            'remark' => trim((string)$request->input('remark', '')),
            'custom_attributes' => $request->input('custom_attributes', []),
            'status' => (int)$request->input('status', 1),
        ] + $brand + $units, CurrentUserContext::userId(), $variants,
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId(), 'waimao.page.product_list'));

        return $this->success(['product_id' => $productId], '产品已保存');
    }

    /**
     * 删除产品主档。
     */
    public function delete(Request $request): Response
    {
        if (!(new ProductCrudService())->productDelete(
            (string)$request->input('ids', ''),
            CurrentUserContext::userId(),
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId(), 'waimao.page.product_list')
        )) {
            throw new BusinessException('请选择要删除的产品');
        }

        return $this->success([], '产品已删除');
    }

    /** 批量停售或恢复销售，只更新当前商户未删除的商品。 */
    public function bulkStatus(Request $request): Response
    {
        $form = ProductStatusValidate::make($request->post())->goCheck();
        $status = (int)$form['status'];
        $query = Product::queryNotDeleted()->whereKey($form['ids'])->where('status', '<>', $status);
        DataScopeFilter::apply($query, (new DataScopeService())->resolveAllowedUserIds(
            CurrentUserContext::userId(), 'waimao.page.product_list'
        ), 'created_by');
        $updated = $query->update([
            'status' => $status,
            'updated_by' => CurrentUserContext::userId(),
            'updated_at' => Product::nowString(),
        ]);
        return $this->success(['updated' => $updated], '商品销售状态已更新');
    }

    /**
     * 批量修改产品分类。
     */
    public function bulkCategory(Request $request): Response
    {
        return $this->success([
            'updated' => (new ProductTransferService())->bulkUpdateCategory(
                (string)$request->input('ids', ''),
                (int)$request->input('category_id', 0),
                (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId(), 'waimao.page.product_list')
            ),
        ], '批量修改成功');
    }

    /**
     * 批量修改产品内容。
     */
    public function bulkContent(Request $request): Response
    {
        return $this->success([
            'updated' => (new ProductTransferService())->bulkUpdateContent((string)$request->input('ids', ''), [
                'field_key' => trim((string)$request->input('field_key', '')),
                'mode' => trim((string)$request->input('mode', 'replace')),
                'content' => (string)$request->input('content', ''),
                'category_id' => (string)$request->input('category_id', ''),
                'unit_code' => trim((string)$request->input('unit_code', '')),
                'spec_en' => trim((string)$request->input('spec_en', '')),
                'hs_code' => trim((string)$request->input('hs_code', '')),
                'attr1' => trim((string)$request->input('attr1', '')),
                'package_unit' => trim((string)$request->input('package_unit', '')),
                'folder_path' => trim((string)$request->input('folder_path', '')),
                'purchase_price' => trim((string)$request->input('purchase_price', '')),
                'sales_price' => trim((string)$request->input('sales_price', '')),
                'inner_qty' => trim((string)$request->input('inner_qty', '')),
                'volume_m3' => trim((string)$request->input('volume_m3', '')),
                'gross_weight' => trim((string)$request->input('gross_weight', '')),
                'net_weight' => trim((string)$request->input('net_weight', '')),
            ], (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId(), 'waimao.page.product_list')),
        ], '批量修改成功');
    }

    private function productImportImageMap(Request $request): array
    {
        $decoded = json_decode((string)$request->input('image_map', ''), true);
        if (!is_array($decoded)) {
            return [];
        }

        $map = [];
        foreach ($decoded as $filename => $path) {
            $key = strtolower(basename(str_replace('\\', '/', trim((string)$filename))));
            $value = trim((string)$path);
            if ($key !== '' && $value !== '') {
                $map[$key] = $value;
            }
        }
        return array_slice($map, 0, 100, true);
    }

    private function filters(Request $request): array
    {
        return [
            'status' => (string)$request->input('status', ''),
            'keyword' => (string)$request->input('keyword', ''),
            'type_id' => (string)$request->input('type_id', ''),
            'category_id' => (string)$request->input('category_id', ''),
            'brand_id' => (int)$request->input('brand_id', 0),
            'name' => (string)$request->input('name', ''),
            'bh' => (string)$request->input('bh', ''),
            'name_en' => (string)$request->input('name_en', ''),
            'spec_zh' => (string)$request->input('spec_zh', ''),
            'spec_en' => (string)$request->input('spec_en', ''),
        ];
    }

}
