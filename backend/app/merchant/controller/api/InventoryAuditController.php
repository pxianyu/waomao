<?php

declare(strict_types=1);

namespace app\merchant\controller\api;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\merchant\model\Warehouse;
use app\merchant\repository\inventory\InventoryRepository;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\inventory\InventoryAuditFormService;
use app\merchant\service\inventory\InventoryAuditImportService;
use app\merchant\support\inventory\InventoryPageRegistry;
use Webman\Http\Request;
use Webman\Http\Response;
use Webman\Http\UploadFile;

final class InventoryAuditController extends BaseController
{
    /**
     * 获取盘点单页面结构。
     */
    public function meta(Request $request): Response
    {
        $meta = InventoryPageRegistry::scene('kc_pandian_list');
        $warehouseOptions = Warehouse::enabledOptions();
        $filters = (array)($meta['filters'] ?? []);
        foreach ($filters as &$filter) {
            if (($filter['key'] ?? '') === 'warehouse_id') {
                $filter['options'] = $warehouseOptions;
            }
        }
        unset($filter);

        return $this->success([
            'title' => (string)($meta['title'] ?? '盘点单管理'),
            'searchFields' => $this->pageSearchFields($filters),
            'warehouseOptions' => $warehouseOptions,
            'columns' => $this->pageColumns((array)($meta['columns'] ?? []), ['detail_text']),
        ]);
    }

    /**
     * 获取盘点单列表。
     */
    public function list(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new InventoryRepository())->auditPage($pageQuery, [
            'keyword' => trim((string)$request->input('keyword', '')),
            'warehouse_id' => (int)$request->input('warehouse_id', 0),
            'audit_date' => trim((string)$request->input('audit_date', '')),
            'remark' => trim((string)$request->input('remark', '')),
        ]);

        return $this->paginated($result['items'], (int)$result['total'], $pageQuery);
    }

    /**
     * 获取盘点详情。
     */
    public function detail(Request $request): Response
    {
        return $this->success([
            'payload' => (new InventoryAuditFormService())->detailPayload((int)$request->input('id', 0)),
        ]);
    }

    /**
     * 获取盘点产品选择列表。
     */
    public function products(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new InventoryAuditFormService())->productPage($pageQuery, [
            'warehouse_id' => (int)$request->input('warehouse_id', 0),
            'keyword' => trim((string)$request->input('keyword', '')),
            'name_zh' => trim((string)$request->input('name_zh', '')),
            'spec_en' => trim((string)$request->input('spec_en', '')),
            'attr1' => trim((string)$request->input('attr1', '')),
            'batch_keyword' => trim((string)$request->input('batch_keyword', '')),
            'category_id' => (int)$request->input('category_id', 0),
        ]);

        return $this->paginated($result['items'], (int)$result['total'], $pageQuery);
    }

    /**
     * 保存盘点单。
     */
    public function save(Request $request): Response
    {
        return $this->success((new InventoryAuditFormService())->save(
            [
                'warehouse_id' => (int)$request->post('warehouse_id', 0),
                'remark' => trim((string)$request->post('remark', '')),
                'items_json' => json_encode($this->auditItems($request->post('items', [])), JSON_UNESCAPED_UNICODE),
            ],
            CurrentUserContext::userId()
        ), '盘点单已保存');
    }

    /**
     * 删除盘点单及其盘点明细。
     */
    public function delete(Request $request): Response
    {
        $ids = $request->post('ids', []);
        $ids = is_string($ids) ? explode(',', $ids) : $ids;

        return $this->success(['deleted' => (new InventoryAuditFormService())->delete(is_array($ids) ? $ids : [])], '盘点单已删除');
    }

    /**
     * 导入盘点单。
     */
    public function import(Request $request): Response
    {
        $file = $request->file('file');
        if (!$file instanceof UploadFile) {
            throw new BusinessException('请上传 xls/csv 文件');
        }

        return $this->success((new InventoryAuditImportService())->importFromFile($file, CurrentUserContext::userId()), '盘点导入完成');
    }

    private function auditItems(mixed $rawItems): array
    {
        $items = is_string($rawItems) ? json_decode($rawItems, true) : $rawItems;
        if (!is_array($items) || $items === []) {
            throw new BusinessException('盘点明细不能为空');
        }

        $result = [];
        foreach ($items as $row) {
            if (!is_array($row)) {
                continue;
            }

            $productId = (int)($row['product_id'] ?? 0);
            $actualQty = trim((string)($row['actual_qty'] ?? ''));
            if ($productId <= 0) {
                continue;
            }
            if (!preg_match('/^\d+(?:\.\d{1,4})?$/', $actualQty)) {
                throw new BusinessException('盘点数量格式不正确');
            }

            $result[$productId] = [
                'product_id' => $productId,
                'actual_qty' => $actualQty,
                'remark' => trim((string)($row['remark'] ?? '')),
            ];
        }

        if ($result === []) {
            throw new BusinessException('盘点明细不能为空');
        }

        return array_values($result);
    }
}
