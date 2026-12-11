<?php

declare(strict_types=1);

namespace app\merchant\controller\api;

use app\dto\PaginationDTO;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\crm\CustomerService;
use Webman\Http\Request;
use Webman\Http\Response;

final class CustomerDictController extends BaseController
{
    /** 接口可用的字典场景及其字段和排序配置。 */
    private const array SCENES = [
        'custom_laiyuan' => '客户来源',
        'custom_jindu' => '跟进进度',
        'custom_genzongfangshi' => '跟踪方式',
        'country' => '国家设置',
    ];

    /**
     * 获取客户基础字典列表。
     */
    public function list(Request $request, string $scene): Response
    {
        if (!isset(self::SCENES[$scene])) {
            return $this->error('不支持的客户字典场景');
        }

        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new CustomerService())->dictPage($scene, $pageQuery, [
            'name' => (string)$request->input('name', ''),
            'beizhu' => (string)$request->input('beizhu', ''),
            'ename' => (string)$request->input('ename', ''),
            'tel' => (string)$request->input('tel', ''),
            'time' => (string)$request->input('time', ''),
        ]);

        return $this->paginated($result['items'], (int)$result['total'], $pageQuery);
    }

    /**
     * 保存客户基础字典。
     */
    public function save(Request $request, string $scene): Response
    {
        if (!isset(self::SCENES[$scene])) {
            return $this->error('不支持的客户字典场景');
        }

        $name = trim((string)$request->input('name', ''));
        if ($name === '') {
            return $this->error(self::SCENES[$scene] . '不能为空');
        }

        $user = CurrentUserContext::user();
        $userLabel = trim((string)($user?->nickname ?? ''));
        if ($userLabel === '') {
            $userLabel = (string)($user?->username ?? '');
        }

        (new CustomerService())->dictSave($scene, [
            'id' => (int)$request->input('id', 0),
            'name' => $name,
            'sort' => (int)$request->input('sort', 0),
            'color' => (string)$request->input('color', ''),
            'ename' => trim((string)$request->input('ename', '')),
            'tel' => trim((string)$request->input('tel', '')),
            'time' => trim((string)$request->input('time', '')),
            'beizhu' => trim((string)$request->input('beizhu', '')),
        ], $userLabel);

        return $this->success([], self::SCENES[$scene] . '已保存');
    }

    /**
     * 删除客户基础字典。
     */
    public function delete(Request $request, string $scene): Response
    {
        if (!isset(self::SCENES[$scene])) {
            return $this->error('不支持的客户字典场景');
        }

        $ids = trim((string)$request->input('ids', ''));
        if ($ids === '') {
            return $this->error('请选择要删除的' . self::SCENES[$scene]);
        }

        $deleted = (new CustomerService())->dictDelete($scene, $ids);

        return $deleted ? $this->success([], self::SCENES[$scene] . '已删除') : $this->error('至少保留一条' . self::SCENES[$scene]);
    }
}
