<?php

declare(strict_types=1);

namespace app\merchant\controller\api;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\masterdata\MasterDataService;
use Webman\Http\Request;
use Webman\Http\Response;

final class SettlementAccountController extends BaseController
{
    /** 当前接口读取字段定义和展示配置时使用的场景。 */
    private const string SCENE = 'bank';

    /**
     * 获取结算账户页面结构。
     */
    public function meta(Request $request): Response
    {
        $meta = (new MasterDataService())->meta(self::SCENE);

        return $this->success([
            'title' => (string)($meta['title'] ?? '结算账户'),
            'searchFields' => (array)($meta['search_fields'] ?? []),
            'columns' => (array)($meta['columns'] ?? []),
            'formFields' => (array)($meta['form_fields'] ?? []),
            'formDefaults' => is_array($meta['form_defaults'] ?? null) ? $meta['form_defaults'] : [],
        ]);
    }

    /**
     * 获取结算账户列表。
     */
    public function list(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new MasterDataService())->page(self::SCENE, $pageQuery, [
            'name' => (string)$request->input('name', ''),
            'zhanghu' => (string)$request->input('zhanghu', ''),
            'yw_zbase_bizhong_id' => (string)$request->input('yw_zbase_bizhong_id', ''),
            'bankname' => (string)$request->input('bankname', ''),
            'wangdian' => (string)$request->input('wangdian', ''),
            'swiftcode' => (string)$request->input('swiftcode', ''),
            'address' => (string)$request->input('address', ''),
            'moren_flg' => (string)$request->input('moren_flg', ''),
            'beizhu' => (string)$request->input('beizhu', ''),
        ]);

        return $this->paginated($result['items'], (int)$result['total'], $pageQuery);
    }

    /**
     * 保存结算账户。
     */
    public function save(Request $request): Response
    {
        $name = trim((string)$request->input('name', ''));
        if ($name === '') {
            return $this->error('账户名不能为空');
        }

        (new MasterDataService())->save(self::SCENE, [
            'id' => (int)$request->input('id', 0),
            'name' => $name,
            'zhanghu' => trim((string)$request->input('zhanghu', '')),
            'yw_zbase_bizhong_id' => trim((string)$request->input('yw_zbase_bizhong_id', '')),
            'bankname' => trim((string)$request->input('bankname', '')),
            'wangdian' => trim((string)$request->input('wangdian', '')),
            'swiftcode' => trim((string)$request->input('swiftcode', '')),
            'address' => trim((string)$request->input('address', '')),
            'moren_flg' => trim((string)$request->input('moren_flg', '否')),
            'beizhu' => trim((string)$request->input('beizhu', '')),
        ], CurrentUserContext::userLabel());

        return $this->success([], '结算账户已保存');
    }

    /**
     * 删除结算账户。
     */
    public function delete(Request $request): Response
    {
        $ids = trim((string)$request->input('ids', ''));
        if ($ids === '') {
            return $this->error('请选择要删除的结算账户');
        }

        $deleted = (new MasterDataService())->delete(self::SCENE, $ids);
        if (!$deleted) {
            throw new BusinessException('至少保留一个结算账户');
        }

        return $this->success([], '结算账户已删除');
    }

}
