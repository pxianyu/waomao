<?php

declare(strict_types=1);

namespace app\merchant\controller\api;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\merchant\repository\product\UnitRepository;
use Webman\Http\Request;
use Webman\Http\Response;

final class ProductUnitController extends BaseController
{
    /**
     * 获取单位页面结构。
     */
    public function meta(Request $request): Response
    {
        return $this->success([
            'title' => '单位',
            'searchFields' => [
                ['key' => 'keyword', 'label' => '关键词', 'type' => 'text'],
                ['key' => 'unit_name', 'label' => '中文名称', 'type' => 'text'],
                ['key' => 'unit_code', 'label' => '英文名称', 'type' => 'text'],
            ],
            'columns' => [
                ['key' => 'unit_name', 'label' => '中文名称'],
                ['key' => 'unit_code', 'label' => '英文名称'],
                ['key' => 'remark', 'label' => '备注'],
                ['key' => 'created_by_name', 'label' => '创建人'],
                ['key' => 'created_at_display', 'label' => '创建时间'],
                ['key' => 'updated_by_name', 'label' => '更新人'],
                ['key' => 'updated_at_display', 'label' => '更新时间'],
            ],
            'formFields' => (new UnitRepository())->formFields(),
            'formDefaults' => [],
        ]);
    }

    /**
     * 获取单位列表。
     */
    public function list(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new UnitRepository())->page($pageQuery, [
            'keyword' => (string)$request->input('keyword', ''),
            'unit_name' => (string)$request->input('unit_name', ''),
            'unit_code' => (string)$request->input('unit_code', ''),
        ]);

        return $this->paginated($result['items'], (int)$result['total'], $pageQuery);
    }

    /**
     * 获取单位详情。
     */
    public function detail(Request $request): Response
    {
        return $this->success(['detail' => (new UnitRepository())->find((int)$request->input('id', 0))]);
    }

    /**
     * 保存单位。
     */
    public function save(Request $request): Response
    {
        (new UnitRepository())->save([
            'id' => (int)$request->input('id', 0),
            'unit_name' => trim((string)$request->input('unit_name', '')),
            'unit_code' => trim((string)$request->input('unit_code', '')),
            'remark' => trim((string)$request->input('remark', '')),
        ]);

        return $this->success([], '单位已保存');
    }

    /**
     * 删除单位。
     */
    public function delete(Request $request): Response
    {
        if (!(new UnitRepository())->delete($this->parseIds($request->input('ids', '')))) {
            throw new BusinessException('请选择要删除的单位');
        }

        return $this->success([], '单位已删除');
    }
}
