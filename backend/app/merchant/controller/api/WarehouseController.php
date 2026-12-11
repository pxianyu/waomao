<?php

declare(strict_types=1);

namespace app\merchant\controller\api;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\inventory\WarehousePageService;
use Webman\Http\Request;
use Webman\Http\Response;

final class WarehouseController extends BaseController
{
    /**
     * 获取仓库列表。
     */
    public function list(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new WarehousePageService())->page($pageQuery, [
            'bianhao' => (string)$request->input('bianhao', ''),
            'name' => (string)$request->input('name', ''),
            'lxr' => (string)$request->input('lxr', ''),
            'tel' => (string)$request->input('tel', ''),
            'youbian' => (string)$request->input('youbian', ''),
            'address' => (string)$request->input('address', ''),
            'beizhu' => (string)$request->input('beizhu', ''),
        ]);

        return $this->paginated($result['items'], (int)$result['total'], $pageQuery);
    }

    /**
     * 保存仓库。
     */
    public function save(Request $request): Response
    {
        $name = trim((string)$request->input('name', ''));
        if ($name === '') {
            return $this->error('仓库名称不能为空');
        }

        (new WarehousePageService())->save([
            'id' => (int)$request->input('id', 0),
            'bianhao' => trim((string)$request->input('bianhao', '')),
            'name' => $name,
            'lxr' => trim((string)$request->input('lxr', '')),
            'tel' => trim((string)$request->input('tel', '')),
            'youbian' => trim((string)$request->input('youbian', '')),
            'address' => trim((string)$request->input('address', '')),
            'beizhu' => trim((string)$request->input('beizhu', '')),
        ], CurrentUserContext::userId());

        return $this->success([], '仓库已保存');
    }

    /**
     * 删除仓库。
     */
    public function delete(Request $request): Response
    {
        $ids = $this->parseIds($request->input('ids', ''));
        if ($ids === []) {
            return $this->error('请选择要删除的仓库');
        }

        if (!(new WarehousePageService())->delete($ids)) {
            throw new BusinessException('仓库删除失败');
        }

        return $this->success([], '仓库已删除');
    }
}
