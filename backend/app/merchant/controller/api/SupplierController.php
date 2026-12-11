<?php

declare(strict_types=1);

namespace app\merchant\controller\api;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\merchant\repository\product\SupplierRepository;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\legacy\LegacyFieldConfigService;
use app\merchant\service\product\PartyTransferService;
use app\merchant\service\product\SupplierService;
use Webman\Http\Request;
use Webman\Http\Response;
use Webman\Http\UploadFile;

final class SupplierController extends BaseController
{
    /**
     * 获取供应商页面结构。
     */
    public function meta(Request $request): Response
    {
        $typeOptions = (new SupplierRepository())->typeOptions();
        $fieldConfig = (new LegacyFieldConfigService())->pagePayload('gongyingshang_list');
        $columns = [['key' => 'supplier_no', 'label' => '编号', 'width' => 130]];
        $searchFields = [
            ['key' => 'supplier_no', 'label' => '编号', 'type' => 'text'],
            ['key' => 'type_code', 'label' => '供应商类型', 'type' => 'select', 'options' => $typeOptions],
        ];
        $formFields = [
            ['key' => 'name', 'label' => '供应商名称', 'type' => 'text', 'required' => true],
            ['key' => 'type_code', 'label' => '类型', 'type' => 'select', 'options' => $typeOptions],
            ['key' => 'contact_name', 'label' => '联系人', 'type' => 'text'],
            ['key' => 'phone', 'label' => '电话', 'type' => 'text'],
            ['key' => 'address', 'label' => '地址', 'type' => 'textarea'],
            ['key' => 'bank_name', 'label' => '开户银行', 'type' => 'text'],
            ['key' => 'bank_account', 'label' => '银行账号', 'type' => 'text'],
            ['key' => 'taxpayer_no', 'label' => '纳税人识别号', 'type' => 'text'],
            ['key' => 'folder_path', 'label' => '文件夹', 'type' => 'text'],
            ['key' => 'remark', 'label' => '备注', 'type' => 'textarea'],
        ];

        foreach ((array)($fieldConfig['rows'] ?? []) as $field) {
            $key = (string)($field['field_key'] ?? '');
            if ((int)($field['enabled'] ?? 0) === 1 && (int)($field['list_visible'] ?? 0) === 1) {
                $columns[] = [
                    'key' => $key,
                    'label' => (string)($field['field_label_zh'] ?? $key),
                    'width' => (int)($field['width'] ?? 120),
                ];
            }
            if ((int)($field['enabled'] ?? 0) === 1 && (int)($field['search_visible'] ?? 0) === 1) {
                $searchFields[] = ['key' => $key === 'type_name' ? 'type_code' : $key, 'label' => (string)($field['field_label_zh'] ?? $key), 'type' => 'text'];
            }
            if ((int)($field['enabled'] ?? 0) === 1 && preg_match('/^attr(?:[1-9]|10)$/', $key) === 1) {
                $formFields[] = ['key' => $key, 'label' => (string)($field['field_label_zh'] ?? $key), 'type' => 'text'];
            }
        }
        $columns[] = ['key' => 'product_info', 'label' => '产品信息', 'width' => 120];

        return $this->success([
            'title' => '供应商管理',
            'searchFields' => array_values(array_unique($searchFields, SORT_REGULAR)),
            'columns' => $columns,
            'formFields' => $formFields,
            'formDefaults' => [],
        ]);
    }

    /**
     * 获取供应商列表。
     */
    public function list(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new SupplierRepository())->page($pageQuery, [
            'keyword' => (string)$request->input('keyword', ''),
            'type_code' => (string)$request->input('type_code', ''),
            'name' => (string)$request->input('name', ''),
            'phone' => (string)$request->input('phone', ''),
            'supplier_no' => (string)$request->input('supplier_no', ''),
            'contact_name' => (string)$request->input('contact_name', ''),
            'address' => (string)$request->input('address', ''),
            'bank_name' => (string)$request->input('bank_name', ''),
            'bank_account' => (string)$request->input('bank_account', ''),
            'taxpayer_no' => (string)$request->input('taxpayer_no', ''),
            'remark' => (string)$request->input('remark', ''),
        ]);

        return $this->paginated($result['items'], (int)$result['total'], $pageQuery);
    }

    /**
     * 获取供应商详情。
     */
    public function detail(Request $request): Response
    {
        return $this->success(['detail' => (new SupplierRepository())->find((int)$request->input('id', 0)) ?? []]);
    }

    public function fieldConfigs(Request $request): Response
    {
        return $this->success((new LegacyFieldConfigService())->pagePayload('gongyingshang_list'));
    }

    public function saveFieldConfig(Request $request): Response
    {
        $service = new LegacyFieldConfigService();
        $id = (int)$request->input('id', 0);
        if ((int)$request->input('label_editable', 0) === 1) {
            $service->updateLabel($id, (string)$request->input('field_label_zh', ''));
        }
        $service->updateWidth($id, (int)$request->input('width', 120));
        foreach (['list_visible', 'search_visible', 'enabled'] as $field) {
            $service->updateToggle($id, $field, (int)$request->input($field, 0) === 1);
        }
        return $this->success($service->pagePayload('gongyingshang_list'), '供应商字段配置已保存');
    }

    public function moveFieldConfig(Request $request): Response
    {
        $service = new LegacyFieldConfigService();
        $service->move((int)$request->input('id', 0), trim((string)$request->input('direction', '')));
        return $this->success($service->pagePayload('gongyingshang_list'), '供应商字段顺序已更新');
    }

    public function importTemplate(Request $request): Response
    {
        $filename = 'supplier_import_template.csv';
        return response((new PartyTransferService())->supplierImportTemplate())->withHeaders([
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    /**
     * 获取供应商产品汇总列表。
     */
    public function summary(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $supplierId = (int)$request->input('supplier_id', $request->input('id', 0));
        $result = (new SupplierService())->summaryPage($pageQuery, [
            'product_id' => (int)$request->input('product_id', 0),
            'supplier_info' => (string)$request->input('supplier_info', ''),
            'product_info' => (string)$request->input('product_info', ''),
            'remark' => (string)$request->input('remark', ''),
        ], $supplierId);

        return $this->paginated($result['items'], (int)$result['total'], $pageQuery);
    }

    /**
     * 下载供应商产品汇总导入模板。
     */
    public function summaryImportTemplate(Request $request): Response
    {
        $filename = 'supplier_product_import_template.csv';
        return response((new SupplierService())->importTemplate())->withHeaders([
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"; filename*=UTF-8\'' . '\'' . rawurlencode($filename),
        ]);
    }

    /**
     * 预览供应商产品汇总导入关系，不写入产品关系。
     */
    public function summaryImportPreview(Request $request): Response
    {
        $file = $request->file('file');
        if (!$file instanceof UploadFile) {
            throw new BusinessException('请上传 CSV 文件');
        }

        return $this->success((new SupplierService())->previewRelations($file), '供应商产品汇总导入预览完成');
    }

    /**
     * 导入供应商产品汇总关系。
     */
    public function summaryImport(Request $request): Response
    {
        $file = $request->file('file');
        if (!$file instanceof UploadFile) {
            throw new BusinessException('请上传 CSV 文件');
        }

        return $this->success((new SupplierService())->importRelations($file, CurrentUserContext::userId()), '供应商产品汇总导入完成');
    }

    /**
     * 导出当前筛选下的供应商产品汇总。
     */
    public function summaryExport(Request $request): Response
    {
        try {
            $supplierId = (int)$request->input('supplier_id', $request->input('id', 0));
            $data = (new SupplierService())->exportSummary([
                'supplier_info' => (string)$request->input('supplier_info', ''),
                'product_info' => (string)$request->input('product_info', ''),
                'remark' => (string)$request->input('remark', ''),
            ], $supplierId);

            $content = (string)($data['content'] ?? '');
            $filename = (string)($data['file_name'] ?? 'supplier_summary.csv');

            return response($content)->withHeaders([
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="' . rawurlencode($filename) . '"; filename*=UTF-8\'' . '\'' . rawurlencode($filename),
            ]);
        } catch (BusinessException $exception) {
            return response($exception->getMessage(), 400);
        }
    }

    /**
     * 预览供应商主列表 CSV 导入。
     */
    public function importPreview(Request $request): Response
    {
        $file = $request->file('file');
        if (!$file instanceof UploadFile) {
            throw new BusinessException('请上传 CSV 文件');
        }

        return $this->success((new PartyTransferService())->previewSuppliers($file, CurrentUserContext::userId()), '供应商导入预览完成');
    }

    /**
     * 导入供应商主列表 CSV。
     */
    public function import(Request $request): Response
    {
        $file = $request->file('file');
        if (!$file instanceof UploadFile) {
            throw new BusinessException('请上传 CSV 文件');
        }

        return $this->success((new PartyTransferService())->importSuppliers($file, CurrentUserContext::userId()), '供应商导入完成');
    }

    /**
     * 导出当前页供应商。
     */
    public function exportCurrent(Request $request): Response
    {
        try {
            $data = (new PartyTransferService())->exportSuppliersCurrent(
                PaginationDTO::fromArray($request->all()),
                $this->supplierFilters($request)
            );

            return $this->csvFileResponse($data);
        } catch (BusinessException $exception) {
            return response($exception->getMessage(), 400);
        }
    }

    /**
     * 导出筛选后的全部供应商。
     */
    public function exportAll(Request $request): Response
    {
        try {
            return $this->csvFileResponse(
                (new PartyTransferService())->exportSuppliersAll($this->supplierFilters($request))
            );
        } catch (BusinessException $exception) {
            return response($exception->getMessage(), 400);
        }
    }

    /**
     * 导出选中的供应商。
     */
    public function exportSelected(Request $request): Response
    {
        try {
            return $this->csvFileResponse(
                (new PartyTransferService())->exportSuppliersSelected((string)$request->input('ids', ''))
            );
        } catch (BusinessException $exception) {
            return response($exception->getMessage(), 400);
        }
    }

    /**
     * 批量修改供应商类型。
     */
    public function bulkType(Request $request): Response
    {
        return $this->success([
            'updated' => (new PartyTransferService())->bulkUpdateSupplierType(
                (string)$request->input('ids', ''),
                (string)$request->input('type_code', '')
            ),
        ], '供应商类型已批量修改');
    }

    /**
     * 保存供应商产品关系。
     */
    public function saveSummaryRelation(Request $request): Response
    {
        $result = (new SupplierService())->saveRelation([
            'supplier_id' => (int)$request->input('supplier_id', 0),
            'product_id' => (int)$request->input('product_id', 0),
            'product_no' => trim((string)$request->input('product_no', '')),
            'sku_no' => trim((string)$request->input('sku_no', '')),
            'supplier_sku' => trim((string)$request->input('supplier_sku', '')),
            'purchase_price' => (string)$request->input('purchase_price', '0'),
            'tax_rate' => (string)$request->input('tax_rate', '0'),
            'currency_code' => trim((string)$request->input('currency_code', 'CNY')),
            'min_order_qty' => (string)$request->input('min_order_qty', '0'),
            'lead_time_days' => (int)$request->input('lead_time_days', 0),
            'is_default' => (int)$request->input('is_default', 0),
            'remark' => trim((string)$request->input('remark', '')),
            'updated_by' => CurrentUserContext::userId(),
        ]);

        return $this->success(['result' => $result], '供应商产品关系已保存');
    }

    /**
     * 删除供应商产品关系。
     */
    public function deleteSummaryRelation(Request $request): Response
    {
        if (!(new SupplierService())->deleteRelation((int)$request->input('id', 0), (int)$request->input('supplier_id', 0))) {
            throw new BusinessException('请选择要删除的产品关系');
        }

        return $this->success([], '供应商产品关系已删除');
    }

    /**
     * 保存供应商资料。
     */
    public function save(Request $request): Response
    {
        (new SupplierService())->save([
            'id' => (int)$request->input('id', 0),
            'name' => trim((string)$request->input('name', '')),
            'type_code' => trim((string)$request->input('type_code', '')),
            'contact_name' => trim((string)$request->input('contact_name', '')),
            'phone' => trim((string)$request->input('phone', '')),
            'address' => trim((string)$request->input('address', '')),
            'bank_name' => trim((string)$request->input('bank_name', '')),
            'bank_account' => trim((string)$request->input('bank_account', '')),
            'taxpayer_no' => trim((string)$request->input('taxpayer_no', '')),
            'folder_path' => trim((string)$request->input('folder_path', '')),
            'remark' => trim((string)$request->input('remark', '')),
            'attr1' => trim((string)$request->input('attr1', '')),
            'attr2' => trim((string)$request->input('attr2', '')),
            'attr3' => trim((string)$request->input('attr3', '')),
            'attr4' => trim((string)$request->input('attr4', '')),
            'attr5' => trim((string)$request->input('attr5', '')),
            'attr6' => trim((string)$request->input('attr6', '')),
            'attr7' => trim((string)$request->input('attr7', '')),
            'attr8' => trim((string)$request->input('attr8', '')),
            'attr9' => trim((string)$request->input('attr9', '')),
            'attr10' => trim((string)$request->input('attr10', '')),
        ]);

        return $this->success([], '供应商已保存');
    }

    /**
     * 删除供应商资料。
     */
    public function delete(Request $request): Response
    {
        if (!(new SupplierService())->delete((string)$request->input('ids', ''))) {
            throw new BusinessException('请选择要删除的供应商');
        }

        return $this->success([], '供应商已删除');
    }

    private function supplierFilters(Request $request): array
    {
        return [
            'keyword' => (string)$request->input('keyword', ''),
            'type_code' => (string)$request->input('type_code', ''),
            'name' => (string)$request->input('name', ''),
            'phone' => (string)$request->input('phone', ''),
            'supplier_no' => (string)$request->input('supplier_no', ''),
            'contact_name' => (string)$request->input('contact_name', ''),
            'address' => (string)$request->input('address', ''),
            'bank_name' => (string)$request->input('bank_name', ''),
            'bank_account' => (string)$request->input('bank_account', ''),
            'taxpayer_no' => (string)$request->input('taxpayer_no', ''),
            'remark' => (string)$request->input('remark', ''),
        ];
    }
}
