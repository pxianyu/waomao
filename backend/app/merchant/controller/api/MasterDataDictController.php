<?php

declare(strict_types=1);

namespace app\merchant\controller\api;

use app\dto\PaginationDTO;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\masterdata\MasterDataService;
use Webman\Http\Request;
use Webman\Http\Response;

final class MasterDataDictController extends BaseController
{
    /** 接口可用的字典场景及其字段和排序配置。 */
    private const array SCENES = [
        'yw_zbase_zhuangyungangkou' => '装运港口',
        'yw_zbase_mudigangkou' => '目的港口',
        'yw_zbase_shouhuifangshi' => '收汇方式',
        'yw_zbase_jiagetiaokuan' => '价格条款',
        'yw_zbase_bizhong' => '币种',
        'yw_xiaoshoudingdan_flg' => '销售订单状态',
        'yw_caigoudingdan_flg' => '采购订单状态',
        'kc_chuku_flg' => '出库单状态',
        'kc_pandian_flg' => '盘点单状态',
        'yw_zbase_fukuan_type' => '付款类型',
        'yw_zbase_shoukuan_type' => '收款类型',
        'yw_zbase_yunshufangshi' => '运输方式',
    ];

    /**
     * 获取基础数据字典页面结构。
     */
    public function meta(Request $request, string $scene): Response
    {
        if (!isset(self::SCENES[$scene])) {
            return $this->error('不支持的基础数据场景');
        }

        $meta = (new MasterDataService())->meta($scene);

        return $this->success([
            'scene' => $scene,
            'title' => (string)($meta['title'] ?? self::SCENES[$scene]),
            'listTitle' => (string)($meta['list_title'] ?? $meta['title'] ?? self::SCENES[$scene]),
            'searchFields' => (array)($meta['search_fields'] ?? []),
            'columns' => (array)($meta['columns'] ?? []),
            'formFields' => (array)($meta['form_fields'] ?? []),
            'formDefaults' => is_array($meta['form_defaults'] ?? null) ? $meta['form_defaults'] : [],
        ]);
    }

    /**
     * 获取基础数据字典列表。
     */
    public function list(Request $request, string $scene): Response
    {
        if (!isset(self::SCENES[$scene])) {
            return $this->error('不支持的基础数据场景');
        }

        $meta = (new MasterDataService())->meta($scene);
        $pageQuery = PaginationDTO::fromArray($request->all());
        $filters = [
            'name' => (string)$request->input('name', ''),
        ];
        foreach ((array)($meta['dict_search_fields'] ?? []) as $field) {
            $key = (string)$field;
            if ($key !== '') {
                $filters[$key] = (string)$request->input($key, '');
            }
        }

        $result = (new MasterDataService())->page($scene, $pageQuery, $filters);

        return $this->paginated($result['items'], (int)$result['total'], $pageQuery);
    }

    /**
     * 保存基础数据字典。
     */
    public function save(Request $request, string $scene): Response
    {
        if (!isset(self::SCENES[$scene])) {
            return $this->error('不支持的基础数据场景');
        }

        $name = trim((string)$request->input('name', ''));
        if ($name === '') {
            return $this->error(self::SCENES[$scene] . '不能为空');
        }

        $meta = (new MasterDataService())->meta($scene);
        $payload = [
            'id' => (int)$request->input('id', 0),
            'name' => $name,
        ];
        foreach ((array)($meta['form_fields'] ?? []) as $field) {
            $key = (string)($field['key'] ?? '');
            if ($key !== '' && $key !== 'name') {
                $payload[$key] = trim((string)$request->input($key, ''));
            }
        }

        (new MasterDataService())->save($scene, $payload, CurrentUserContext::userLabel());

        return $this->success([], self::SCENES[$scene] . '已保存');
    }

    /**
     * 删除基础数据字典。
     */
    public function delete(Request $request, string $scene): Response
    {
        if (!isset(self::SCENES[$scene])) {
            return $this->error('不支持的基础数据场景');
        }

        $ids = trim((string)$request->input('ids', ''));
        if ($ids === '') {
            return $this->error('请选择要删除的' . self::SCENES[$scene]);
        }

        $deleted = (new MasterDataService())->delete($scene, $ids);

        return $deleted ? $this->success([], self::SCENES[$scene] . '已删除') : $this->error('至少保留一条' . self::SCENES[$scene]);
    }
}
