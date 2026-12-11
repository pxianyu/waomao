<?php

declare(strict_types=1);

namespace app\merchant\controller\api;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\merchant\model\DocTemplate;
use app\merchant\repository\masterdata\MasterDataRepository;
use app\merchant\repository\support\TenantScopeFilter;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\legacy\LegacyPageDetailService;
use app\merchant\service\legacy\LegacyTemplateCrudService;
use Webman\Http\Request;
use Webman\Http\Response;
use Webman\Http\UploadFile;

final class TemplateController extends BaseController
{
    /**
     * 获取模板管理页面结构。
     */
    public function meta(Request $request): Response
    {
        return $this->success([
            'title' => '模板管理',
            'searchFields' => [
                ['key' => 'template_name', 'label' => '模板名称', 'type' => 'text'],
                ['key' => 'remark', 'label' => '备注', 'type' => 'text'],
            ],
            'columns' => [
                ['key' => 'template_label', 'label' => '模板类型'],
                ['key' => 'template_name', 'label' => '模板名称'],
                ['key' => 'template_type', 'label' => '导出文件命名'],
                ['key' => 'remark', 'label' => '备注'],
                ['key' => 'created_by_name', 'label' => '创建人'],
                ['key' => 'created_at', 'label' => '创建时间'],
            ],
            'typeOptions' => (new LegacyTemplateCrudService())->typeOptions(),
        ]);
    }

    /**
     * 获取模板列表。
     */
    public function list(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new MasterDataRepository())->templateList($pageQuery, [
            'template_name' => (string)$request->input('template_name', ''),
            'remark' => (string)$request->input('remark', ''),
        ]);

        return $this->paginated($result['items'], (int)$result['total'], $pageQuery);
    }

    /**
     * 保存模板记录。
     */
    public function save(Request $request): Response
    {
        $id = (new LegacyTemplateCrudService())->save([
            'id' => (int)$request->input('id', 0),
            'template_label' => trim((string)$request->input('template_label', '')),
            'template_name' => trim((string)$request->input('template_name', '')),
            'template_type' => trim((string)$request->input('template_type', '')),
            'remark' => trim((string)$request->input('remark', '')),
            'storage_path' => trim((string)$request->input('storage_path', '')),
            'mime_type' => trim((string)$request->input('mime_type', '')),
            'file_size' => max(0, (int)$request->input('file_size', 0)),
        ], CurrentUserContext::userId());

        return $this->success(['id' => $id], '模板已保存');
    }

    /**
     * 上传模板文件。
     */
    public function upload(Request $request): Response
    {
        $file = $request->file('file');
        if (!$file instanceof UploadFile || trim((string)$file->getUploadName()) === '') {
            throw new BusinessException('请选择模板文件');
        }

        return $this->success((new LegacyTemplateCrudService())->storeUpload($file), '上传成功');
    }

    /**
     * 删除模板记录。
     */
    public function delete(Request $request): Response
    {
        $ids = $this->parseIds($request->input('ids', ''));
        if ($ids === []) {
            return $this->error('请选择要删除的模板');
        }

        $query = DocTemplate::query()->whereIn('id', $ids)->whereNull('deleted_at')
            ->where('template_type', '<>', DocTemplate::DEALER_QUOTE);
        TenantScopeFilter::apply($query);
        $deleted = $query->update(['deleted_at' => DocTemplate::nowString()]);

        return $deleted ? $this->success([], '模板已删除') : $this->error('模板删除失败');
    }

    /**
     * 获取模板预览元数据。
     */
    public function preview(Request $request): Response
    {
        return $this->success((new LegacyTemplateCrudService())->previewData((int)$request->input('id', 0)));
    }

    /**
     * 获取模板占位符字典。
     */
    public function dictionary(Request $request): Response
    {
        return $this->success((new LegacyPageDetailService())->templateDictionary());
    }

    /**
     * 获取自定义模板制作说明。
     */
    public function guide(Request $request): Response
    {
        return $this->success((new LegacyPageDetailService())->templateGuide());
    }

    /**
     * 下载模板原文件。
     */
    public function download(Request $request): Response
    {
        try {
            $data = (new LegacyTemplateCrudService())->previewData((int)$request->input('id', 0));
            $path = (string)($data['storage_path'] ?? '');
            if ($path === '' || !is_file($path)) {
                throw new BusinessException('模板文件不存在');
            }

            $content = file_get_contents($path);
            if ($content === false) {
                throw new BusinessException('读取模板文件失败');
            }

            $name = trim((string)($data['template_name'] ?? ''));
            if ($name === '') {
                $name = basename($path);
            }

            return response($content)->withHeaders([
                'Content-Type' => (string)($data['mime_type'] ?? 'application/octet-stream'),
                'Content-Disposition' => 'attachment; filename="' . rawurlencode($name) . '"; filename*=UTF-8\'\'' . rawurlencode($name),
            ]);
        } catch (BusinessException $exception) {
            return response($exception->getMessage(), 404);
        }
    }
}
