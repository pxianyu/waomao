<?php

declare(strict_types=1);

namespace app\merchant\controller\api;

use app\dto\PaginationDTO;
use app\merchant\repository\system\DepartmentRepository;
use app\merchant\service\auth\CurrentUserContext;
use Webman\Http\Request;
use Webman\Http\Response;

final class DepartmentController extends BaseController
{
    /** 获取组织机构列表。 */
    public function list(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $rows = (new DepartmentRepository())->listRows();
        $total = count($rows);
        if ((int)$request->input('all', 0) === 1) {
            return $this->paginated($rows, $total, new PaginationDTO(1, max(1, $total), null, 'asc'));
        }
        $items = array_slice($rows, $pageQuery->offset(), $pageQuery->limit);

        return $this->paginated($items, $total, $pageQuery);
    }

    /** 获取组织机构详情。 */
    public function detail(Request $request): Response
    {
        $id = (int)$request->input('id', 0);
        if ($id <= 0) {
            return $this->error('组织机构不存在');
        }

        $department = (new DepartmentRepository())->find($id);
        if ($department === null) {
            return $this->error('组织机构不存在');
        }

        return $this->success($department);
    }

    /** 获取组织机构表单选项。 */
    public function options(): Response
    {
        return $this->success([
            'departments' => array_map(static fn (array $row): array => [
                'id' => (int)($row['id'] ?? 0),
                'name' => (string)($row['title'] ?? ''),
                'parentId' => (int)($row['parentId'] ?? 0),
            ], (new DepartmentRepository())->treeForUser()),
        ]);
    }

    /** 保存组织机构。 */
    public function save(Request $request): Response
    {
        $id = (int)$request->input('id', 0);
        $name = trim((string)$request->input('name', ''));
        $sid = (int)$request->input('sid', 0);

        if ($name === '') {
            return $this->error('请输入组织机构名称');
        }

        if ($id > 0 && (new DepartmentRepository())->find($id) === null) {
            return $this->error('组织机构不存在');
        }

        if ($id > 0 && $sid === $id) {
            return $this->error('上级组织机构不能选择自身');
        }

        (new DepartmentRepository())->save([
            'id' => $id,
            'name' => $name,
            'sid' => $sid,
            'type' => trim((string)$request->input('type', '部门')),
            'fuzerenname' => trim((string)$request->input('fuzerenname', '')),
            'tel' => trim((string)$request->input('tel', '')),
            'beizhu' => trim((string)$request->input('beizhu', '')),
        ], CurrentUserContext::userLabel());

        return $this->success([], '组织机构已保存');
    }

    /** 删除组织机构。 */
    public function delete(Request $request): Response
    {
        $rawIds = $request->input('ids', '');
        $ids = is_array($rawIds) ? implode(',', $rawIds) : trim((string)$rawIds);
        if ($ids === '') {
            return $this->error('请选择要删除的组织机构');
        }

        $deleted = (new DepartmentRepository())->delete($this->parseIds($ids));

        return $deleted ? $this->success([], '组织机构已删除') : $this->error('至少保留一个组织机构');
    }

}
