<?php

declare(strict_types=1);

namespace app\merchant\controller\api;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\merchant\repository\product\CompetitorRepository;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\legacy\LegacyFieldConfigService;
use app\merchant\service\legacy\LegacyPageDetailService;
use app\merchant\service\product\PartyTransferService;
use Webman\Http\Request;
use Webman\Http\Response;
use Webman\Http\UploadFile;

final class CompetitorController extends BaseController
{
    /**
     * 获取同行管理页面结构。
     */
    public function meta(Request $request): Response
    {
        $fieldConfig = (new LegacyFieldConfigService())->pagePayload('tonghang_list');
        $columns = [['key' => 'competitor_no', 'label' => '编号', 'width' => 130]];
        $searchFields = [['key' => 'competitor_no', 'label' => '编号', 'type' => 'text']];
        $formFields = (new CompetitorRepository())->formFields();
        foreach ((array)($fieldConfig['rows'] ?? []) as $field) {
            $key = (string)($field['field_key'] ?? '');
            if ((int)($field['enabled'] ?? 0) === 1 && (int)($field['list_visible'] ?? 0) === 1) {
                $columns[] = ['key' => $key, 'label' => (string)($field['field_label_zh'] ?? $key), 'width' => (int)($field['width'] ?? 120)];
            }
            if ((int)($field['enabled'] ?? 0) === 1 && (int)($field['search_visible'] ?? 0) === 1) {
                $searchFields[] = ['key' => $key, 'label' => (string)($field['field_label_zh'] ?? $key), 'type' => 'text'];
            }
            if ((int)($field['enabled'] ?? 0) === 1 && preg_match('/^attr(?:[1-9]|10)$/', $key) === 1) {
                $formFields[] = ['key' => $key, 'label' => (string)($field['field_label_zh'] ?? $key), 'type' => 'text'];
            }
        }
        $columns[] = ['key' => 'product_info', 'label' => '产品信息', 'width' => 120];
        return $this->success([
            'title' => '同行管理',
            'searchFields' => array_values(array_unique($searchFields, SORT_REGULAR)),
            'columns' => $columns,
            'formFields' => $formFields,
            'formDefaults' => ['company_type' => '贸易公司'],
        ]);
    }

    /**
     * 获取同行管理列表。
     */
    public function list(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new CompetitorRepository())->page($pageQuery, [
            'keyword' => (string)$request->input('keyword', ''),
            'competitor_no' => (string)$request->input('competitor_no', ''),
            'name' => (string)$request->input('name', ''),
            'company_type' => (string)$request->input('company_type', ''),
            'main_products' => (string)$request->input('main_products', ''),
        ]);

        return $this->paginated($result['items'], (int)$result['total'], $pageQuery);
    }

    /**
     * 获取同行详情。
     */
    public function detail(Request $request): Response
    {
        return $this->success(['detail' => (new CompetitorRepository())->find((int)$request->input('id', 0))]);
    }

    public function fieldConfigs(Request $request): Response
    {
        return $this->success((new LegacyFieldConfigService())->pagePayload('tonghang_list'));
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
        return $this->success($service->pagePayload('tonghang_list'), '同行字段配置已保存');
    }

    public function moveFieldConfig(Request $request): Response
    {
        $service = new LegacyFieldConfigService();
        $service->move((int)$request->input('id', 0), trim((string)$request->input('direction', '')));
        return $this->success($service->pagePayload('tonghang_list'), '同行字段顺序已更新');
    }

    /**
     * 获取同行产品汇总详情。
     */
    public function summaryDetail(Request $request): Response
    {
        return $this->success(['detail' => (new LegacyPageDetailService())->competitorProductSummary((int)$request->input('id', 0))]);
    }

    /**
     * 导入同行公司 CSV。
     */
    public function import(Request $request): Response
    {
        $file = $request->file('file');
        if (!$file instanceof UploadFile) {
            throw new BusinessException('请上传 CSV 文件');
        }

        return $this->success((new PartyTransferService())->importCompetitors($file, CurrentUserContext::userId()), '同行导入完成');
    }

    /**
     * 导出当前页同行公司。
     */
    public function exportCurrent(Request $request): Response
    {
        try {
            return $this->csvFileResponse(
                (new PartyTransferService())->exportCompetitorsCurrent(PaginationDTO::fromArray($request->all()), [
                    'keyword' => (string)$request->input('keyword', ''),
                    'name' => (string)$request->input('name', ''),
                    'main_products' => (string)$request->input('main_products', ''),
                ])
            );
        } catch (BusinessException $exception) {
            return response($exception->getMessage(), 400);
        }
    }

    /**
     * 导出筛选后的全部同行公司。
     */
    public function exportAll(Request $request): Response
    {
        try {
            return $this->csvFileResponse(
                (new PartyTransferService())->exportCompetitorsAll([
                    'keyword' => (string)$request->input('keyword', ''),
                    'name' => (string)$request->input('name', ''),
                    'main_products' => (string)$request->input('main_products', ''),
                ])
            );
        } catch (BusinessException $exception) {
            return response($exception->getMessage(), 400);
        }
    }

    /**
     * 导出选中的同行公司。
     */
    public function exportSelected(Request $request): Response
    {
        try {
            return $this->csvFileResponse(
                (new PartyTransferService())->exportCompetitorsSelected((string)$request->input('ids', ''))
            );
        } catch (BusinessException $exception) {
            return response($exception->getMessage(), 400);
        }
    }

    /**
     * 保存同行资料。
     */
    public function save(Request $request): Response
    {
        (new CompetitorRepository())->save([
            'id' => (int)$request->input('id', 0),
            'name' => trim((string)$request->input('name', '')),
            'company_type' => trim((string)$request->input('company_type', '')),
            'main_products' => trim((string)$request->input('main_products', '')),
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
            'company_address' => trim((string)$request->input('company_address', '')),
            'strength_scale' => trim((string)$request->input('strength_scale', '')),
            'business_platform' => trim((string)$request->input('business_platform', '')),
            'website' => trim((string)$request->input('website', '')),
            'remark' => trim((string)$request->input('remark', '')),
        ]);

        return $this->success([], '同行资料已保存');
    }

    /**
     * 删除同行资料。
     */
    public function delete(Request $request): Response
    {
        if (!(new CompetitorRepository())->delete($this->parseIds($request->input('ids', '')))) {
            throw new BusinessException('请选择要删除的同行');
        }

        return $this->success([], '同行资料已删除');
    }
}
