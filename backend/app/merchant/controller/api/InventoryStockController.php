<?php

declare(strict_types=1);

namespace app\merchant\controller\api;

use app\dto\PaginationDTO;
use app\service\ExcelService;
use app\merchant\model\ProductCategory;
use app\merchant\model\Warehouse;
use app\merchant\repository\inventory\InventoryRepository;
use app\merchant\service\legacy\LegacyPageDetailService;
use app\merchant\support\inventory\InventoryPageRegistry;
use Webman\Http\Request;
use Webman\Http\Response;

final class InventoryStockController extends BaseController
{
    /**
     * 获取库存查询页面结构。
     */
    public function meta(Request $request): Response
    {
        $meta = InventoryPageRegistry::scene('kc_kucun_list');
        $searchFields = $this->pageSearchFields((array)($meta['filters'] ?? []));
        $searchFields[] = ['key' => 'category_id', 'label' => '产品类型', 'type' => 'select', 'options' => ProductCategory::enabledOptions()];
        $searchFields[] = ['key' => 'warehouse_id', 'label' => '仓库', 'type' => 'warehouse'];

        return $this->success([
            'title' => (string)($meta['title'] ?? '库存查询管理'),
            'searchFields' => $searchFields,
            'warehouseOptions' => Warehouse::enabledOptions(true),
            'columns' => $this->pageColumns((array)($meta['columns'] ?? []), ['detail_text']),
        ]);
    }

    /**
     * 获取库存查询列表。
     */
    public function list(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new InventoryRepository())->stockPage($pageQuery, $this->stockFilters($request));

        return $this->success([
            'records' => $result['items'],
            'current' => $pageQuery->page,
            'size' => $pageQuery->limit,
            'total' => (int)$result['total'],
            'summary' => $result['summary'] ?? null,
        ]);
    }

    /**
     * 获取库存流水明细。
     */
    public function detail(Request $request): Response
    {
        return $this->success([
            'payload' => (new LegacyPageDetailService())->stockDetail(
                trim((string)$request->input('id', ''))
            ),
        ]);
    }

    public function inboundDetails(Request $request): Response
    {
        return $this->movementDetails($request, 'inbound');
    }

    public function outboundDetails(Request $request): Response
    {
        return $this->movementDetails($request, 'outbound');
    }

    /**
     * 导出当前筛选下的库存查询 CSV。
     */
    public function export(Request $request): Response
    {
        $rows = (new InventoryRepository())->stockRows(new PaginationDTO(1, 1, 'product_no', 'asc'), $this->stockFilters($request));
        $columns = $this->pageColumns((array)(InventoryPageRegistry::scene('kc_kucun_list')['columns'] ?? []), ['detail_text']);
        $headers = array_values(array_map(static fn (array $column): string => (string)$column['label'], $columns));

        return ExcelService::download(
            'inventory-stocks-' . date('YmdHis') . '.csv',
            $headers,
            array_map(
                static fn (array $row): array => array_map(
                    static fn (array $column): string => (string)($row[(string)$column['key']] ?? ''),
                    $columns
                ),
                $rows
            )
        );
    }

    public function auditTemplate(Request $request): Response
    {
        $filters = $this->stockFilters($request);
        if ((int)($filters['warehouse_id'] ?? 0) <= 0) {
            return response('请先选择一个仓库', 422, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        $rows = (new InventoryRepository())->stockRows(new PaginationDTO(1, 1, 'product_no', 'asc'), $filters);

        return ExcelService::download(
            'inventory-audit-template-' . date('YmdHis') . '.csv',
            ['仓库', '产品编号', '产品货号', '产品名称', '系统库存', '盘点数量', '备注'],
            array_map(static fn (array $row): array => [
                (string)($row['warehouse_name'] ?? ''),
                (string)($row['product_no'] ?? ''),
                (string)($row['sku_no'] ?? ''),
                (string)($row['name_zh'] ?? ''),
                (string)($row['stock_qty'] ?? '0'),
                (string)($row['stock_qty'] ?? '0'),
                '',
            ], $rows)
        );
    }

    private function movementDetails(Request $request, string $direction): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new InventoryRepository())->stockMovementDetailPage(
            $direction,
            $pageQuery,
            $this->movementFilters($request)
        );

        return $this->success([
            'records' => $result['items'],
            'current' => $pageQuery->page,
            'size' => $pageQuery->limit,
            'total' => (int)$result['total'],
            'columns' => $this->movementColumns($direction),
        ]);
    }

    private function movementFilters(Request $request): array
    {
        return [
            'document_keyword' => trim((string)$request->input('document_keyword', '')),
            'date' => trim((string)$request->input('date', '')),
            'warehouse_id' => trim((string)$request->input('warehouse_id', '')),
            'source_type' => trim((string)$request->input('source_type', '')),
            'order_remark' => trim((string)$request->input('order_remark', '')),
            'product_keyword' => trim((string)$request->input('product_keyword', '')),
            'product_name' => trim((string)$request->input('product_name', '')),
            'spec' => trim((string)$request->input('spec', '')),
            'item_remark' => trim((string)$request->input('item_remark', '')),
            'created_by' => trim((string)$request->input('created_by', '')),
        ];
    }

    private function movementColumns(string $direction): array
    {
        if ($direction === 'inbound') {
            return [
                ['key' => 'in_no', 'label' => '入库编号'],
                ['key' => 'warehouse_name', 'label' => '入库仓库'],
                ['key' => 'in_date', 'label' => '日期'],
                ['key' => 'source_no', 'label' => '单据编号'],
                ['key' => 'source_type_text', 'label' => '单据类型'],
                ['key' => 'order_remark', 'label' => '入库备注'],
                ['key' => 'created_by_name', 'label' => '创建人'],
                ['key' => 'created_at', 'label' => '创建时间'],
                ['key' => 'product_no', 'label' => '产品编号'],
                ['key' => 'sku_no', 'label' => '产品货号'],
                ['key' => 'name_zh', 'label' => '产品名称'],
                ['key' => 'unit_name', 'label' => '单位'],
                ['key' => 'quantity', 'label' => '入库数量'],
                ['key' => 'item_remark', 'label' => '产品备注'],
            ];
        }

        return [
            ['key' => 'out_no', 'label' => '出库编号'],
            ['key' => 'warehouse_name', 'label' => '出库仓库'],
            ['key' => 'out_date', 'label' => '日期'],
            ['key' => 'source_no', 'label' => '单据编号'],
            ['key' => 'source_type_text', 'label' => '单据类型'],
            ['key' => 'order_remark', 'label' => '出库备注'],
            ['key' => 'created_by_name', 'label' => '创建人'],
            ['key' => 'created_at', 'label' => '创建时间'],
            ['key' => 'product_no', 'label' => '产品编号'],
            ['key' => 'sku_no', 'label' => '产品货号'],
            ['key' => 'name_zh', 'label' => '产品名称'],
            ['key' => 'unit_name', 'label' => '单位'],
            ['key' => 'spec_zh', 'label' => '规格描述(中文)'],
            ['key' => 'quantity', 'label' => '数量'],
            ['key' => 'item_remark', 'label' => '产品备注'],
        ];
    }

    private function stockFilters(Request $request): array
    {
        return [
            'keyword' => trim((string)$request->input('keyword', '')),
            'attr1' => trim((string)$request->input('attr1', '')),
            'warehouse_id' => trim((string)$request->input('warehouse_id', '')),
            'category_id' => trim((string)$request->input('category_id', '')),
        ];
    }
}
