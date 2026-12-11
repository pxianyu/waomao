<?php

declare(strict_types=1);

namespace app\merchant\controller\api;

use app\dto\PaginationDTO;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\legacy\LegacyFieldConfigService;
use app\merchant\service\masterdata\MasterDataService;
use Webman\Http\Request;
use Webman\Http\Response;

final class ServiceProviderController extends BaseController
{
    /** 当前接口读取字段定义和展示配置时使用的场景。 */
    private const string SCENE = 'fuwushang';
    /** 列表字段配置对应的服务商场景。 */
    private const string FIELD_SCENE = 'service_provider_list';

    /**
     * 获取服务商页面结构。
     */
    public function meta(Request $request): Response
    {
        $meta = (new MasterDataService())->meta(self::SCENE);
        $fieldConfig = (new LegacyFieldConfigService())->pagePayload(self::FIELD_SCENE);
        $formFieldMap = [];
        foreach ((array)($meta['form_fields'] ?? []) as $field) {
            $formFieldMap[(string)($field['key'] ?? '')] = $field;
        }

        $columns = [];
        $formFields = [];
        foreach ((array)($fieldConfig['rows'] ?? []) as $field) {
            $key = (string)($field['field_key'] ?? '');
            $label = (string)($field['field_label_zh'] ?? $key);
            if ((int)($field['enabled'] ?? 0) === 1 && (int)($field['list_visible'] ?? 0) === 1) {
                $columns[] = ['key' => $key, 'label' => $label, 'width' => (int)($field['width'] ?? 120)];
            }
            if ((int)($field['enabled'] ?? 0) !== 1) {
                continue;
            }
            if (isset($formFieldMap[$key])) {
                $formFields[] = array_replace($formFieldMap[$key], ['label' => $label]);
            } elseif (str_starts_with($key, 'shuxing')) {
                $formFields[] = ['key' => $key, 'label' => $label];
            }
        }

        return $this->success([
            'title' => (string)($meta['title'] ?? '服务商'),
            'searchFields' => (array)($meta['search_fields'] ?? []),
            'columns' => $columns,
            'formFields' => $formFields,
        ]);
    }

    public function fieldConfigs(Request $request): Response
    {
        return $this->success((new LegacyFieldConfigService())->pagePayload(self::FIELD_SCENE));
    }

    public function saveFieldConfig(Request $request): Response
    {
        $service = new LegacyFieldConfigService();
        $id = (int)$request->input('id', 0);
        if ((int)$request->input('label_editable', 0) === 1) {
            $service->updateLabel($id, (string)$request->input('field_label_zh', ''));
        }
        $service->updateWidth($id, (int)$request->input('width', 120));
        foreach (['list_visible', 'enabled'] as $field) {
            $service->updateToggle($id, $field, (int)$request->input($field, 0) === 1);
        }

        return $this->success($service->pagePayload(self::FIELD_SCENE), '服务商字段配置已保存');
    }

    public function moveFieldConfig(Request $request): Response
    {
        $service = new LegacyFieldConfigService();
        $service->move((int)$request->input('id', 0), trim((string)$request->input('direction', '')));

        return $this->success($service->pagePayload(self::FIELD_SCENE), '服务商字段顺序已更新');
    }

    /**
     * 获取服务商列表。
     */
    public function list(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new MasterDataService())->page(self::SCENE, $pageQuery, [
            'fuwushang_type_id' => (string)$request->input('fuwushang_type_id', ''),
            'name' => (string)$request->input('name', ''),
            'lianxiren' => (string)$request->input('lianxiren', ''),
            'tel' => (string)$request->input('tel', ''),
            'website' => (string)$request->input('website', ''),
            'other2' => (string)$request->input('other2', ''),
            'other3' => (string)$request->input('other3', ''),
            'youbian' => (string)$request->input('youbian', ''),
            'fax' => (string)$request->input('fax', ''),
            'address' => (string)$request->input('address', ''),
            'beizhu' => (string)$request->input('beizhu', ''),
        ]);

        return $this->paginated($result['items'], (int)$result['total'], $pageQuery);
    }

    /**
     * 保存服务商。
     */
    public function save(Request $request): Response
    {
        $name = trim((string)$request->input('name', ''));
        if ($name === '') {
            return $this->error('服务商名称不能为空');
        }

        $payload = [
            'id' => (int)$request->input('id', 0),
            'fuwushang_type_id' => trim((string)$request->input('fuwushang_type_id', '')),
            'name' => $name,
            'lianxiren' => trim((string)$request->input('lianxiren', '')),
            'other2' => trim((string)$request->input('other2', '')),
            'other3' => trim((string)$request->input('other3', '')),
            'tel' => trim((string)$request->input('tel', '')),
            'website' => trim((string)$request->input('website', '')),
            'youbian' => trim((string)$request->input('youbian', '')),
            'fax' => trim((string)$request->input('fax', '')),
            'address' => trim((string)$request->input('address', '')),
            'beizhu' => trim((string)$request->input('beizhu', '')),
        ];
        for ($i = 1; $i <= 10; $i++) {
            $key = 'shuxing' . $i;
            $payload[$key] = trim((string)$request->input($key, ''));
        }
        (new MasterDataService())->save(self::SCENE, $payload, CurrentUserContext::userLabel());

        return $this->success([], '服务商已保存');
    }

    /**
     * 删除服务商。
     */
    public function delete(Request $request): Response
    {
        $ids = trim((string)$request->input('ids', ''));
        if ($ids === '') {
            return $this->error('请选择要删除的服务商');
        }

        $deleted = (new MasterDataService())->delete(self::SCENE, $ids);

        return $deleted ? $this->success([], '服务商已删除') : $this->error('至少保留一个服务商');
    }

}
