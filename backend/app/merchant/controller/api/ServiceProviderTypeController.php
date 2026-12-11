<?php

declare(strict_types=1);

namespace app\merchant\controller\api;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\masterdata\MasterDataService;
use Webman\Http\Request;
use Webman\Http\Response;

final class ServiceProviderTypeController extends BaseController
{
    /** 当前接口读取字段定义和展示配置时使用的场景。 */
    private const string SCENE = 'fuwushang_type';

    /**
     * 获取服务商类型页面结构。
     */
    public function meta(Request $request): Response
    {
        $meta = (new MasterDataService())->meta(self::SCENE);

        return $this->success([
            'title' => (string)($meta['title'] ?? '服务商类型'),
            'searchFields' => (array)($meta['search_fields'] ?? []),
            'columns' => (array)($meta['columns'] ?? []),
            'formFields' => (array)($meta['form_fields'] ?? []),
        ]);
    }

    /**
     * 获取服务商类型列表。
     */
    public function list(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new MasterDataService())->page(self::SCENE, $pageQuery, [
            'name' => (string)$request->input('name', ''),
            'beizhu' => (string)$request->input('beizhu', ''),
        ]);

        return $this->paginated($result['items'], (int)$result['total'], $pageQuery);
    }

    /**
     * 保存服务商类型。
     */
    public function save(Request $request): Response
    {
        $name = trim((string)$request->input('name', ''));
        if ($name === '') {
            return $this->error('服务商类型名称不能为空');
        }

        (new MasterDataService())->save(self::SCENE, [
            'id' => (int)$request->input('id', 0),
            'name' => $name,
            'sort' => (int)$request->input('sortnumber', $request->input('sort', 0)),
            'beizhu' => trim((string)$request->input('beizhu', '')),
        ], CurrentUserContext::userLabel());

        return $this->success([], '服务商类型已保存');
    }

    /**
     * 删除服务商类型。
     */
    public function delete(Request $request): Response
    {
        $ids = trim((string)$request->input('ids', ''));
        if ($ids === '') {
            return $this->error('请选择要删除的服务商类型');
        }

        $deleted = (new MasterDataService())->delete(self::SCENE, $ids);
        if (!$deleted) {
            throw new BusinessException('至少保留一个服务商类型');
        }

        return $this->success([], '服务商类型已删除');
    }

}
