<?php

declare(strict_types=1);

namespace app\merchant\controller\api;

use app\common\ApiResponse;
use app\database\tables\MaterialGroupsDataBase;
use app\database\tables\MaterialsDataBase;
use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\merchant\service\auth\CurrentUserContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use support\Db;
use Webman\Http\Request;
use Webman\Http\Response;
use Webman\Http\UploadFile;

/** 管理当前商户员工共享的素材，下载只对同商户会话开放。 */
final class MaterialController extends BaseController
{
    /** 资料和现有业务导入流程支持的扩展名。 */
    public const array EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt', 'tsv', 'zip', 'dot', 'dotx'];

    /** 单个素材的最大字节数。 */
    public const int MAX_SIZE = 10 * 1024 * 1024;

    /** 分页检索当前商户的素材，选择器可按文件类型过滤。 */
    public function index(Request $request): Response
    {
        $page = PaginationDTO::fromArray($request->get());
        $keyword = trim((string)$request->get('keyword', ''));
        $extensions = explode(',', (string)$request->get('extensions', ''));
        $query = $this->materials();
        $groupId = (int)$request->get('group_id', -1);
        if ($groupId >= 0) {
            $query->where('group_id', $groupId);
        }
        if ($keyword !== '') {
            $query->where('name', 'like', '%' . $keyword . '%');
        }
        if ($extensions !== ['']) {
            $query->whereIn('extension', array_intersect(self::EXTENSIONS, $extensions));
        }
        return $this->success([
            'total' => (clone $query)->count(),
            'records' => $query->orderByDesc('id')->offset($page->offset())->limit($page->limit)
                ->get(['id', 'name', 'extension', 'mime', 'size', 'created_at', 'group_id']),
            'groups' => $this->groups()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** 写入私有文件和索引，索引保存失败时移除本次文件。 */
    public function upload(Request $request): Response
    {
        $file = $request->file('file');
        if (!$file instanceof UploadFile || !$file->isValid()) {
            throw new BusinessException('请选择有效的素材文件', 422);
        }
        $name = mb_substr(basename(str_replace('\\', '/', (string)$file->getUploadName())), 0, 255);
        $extension = strtolower((string)$file->getUploadExtension());
        $size = $file->getSize();
        if (!in_array($extension, self::EXTENSIONS, true) || $size === false || $size <= 0 || $size > self::MAX_SIZE) {
            throw new BusinessException('请选择支持的文件类型，单个文件最大 10 MB', 422);
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getPathname());
        $imageType = match ($extension) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png', 'gif', 'webp' => 'image/' . $extension,
            default => null,
        };
        if ($imageType !== null && $mime !== $imageType) {
            throw new BusinessException('图片内容与文件格式不符', 422);
        }
        $groupId = (int)$request->post('group_id', 0);
        $this->assertGroup($groupId);

        $directory = runtime_path('materials');
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new BusinessException('无法创建素材目录', 500);
        }
        $key = bin2hex(random_bytes(16));
        $path = $directory . DIRECTORY_SEPARATOR . $key;
        $file->move($path);
        $material = [
            'name' => $name, 'extension' => $extension, 'mime' => $imageType ?? 'application/octet-stream',
            'size' => $size, 'created_at' => date('Y-m-d H:i:s'), 'group_id' => $groupId,
        ];
        try {
            $id = $this->materials()->insertGetId($material + [
                'tenant_id' => CurrentUserContext::tenantId(), 'storage_key' => $key,
            ]);
        } catch (\Throwable $exception) {
            unlink($path);
            throw $exception;
        }
        return $this->success(['id' => $id] + $material, '素材已上传');
    }

    /** 新增或重命名当前商户的素材分组。 */
    public function saveGroup(Request $request): Response
    {
        $id = (int)$request->post('id', 0);
        $name = trim((string)$request->post('name', ''));
        if ($name === '' || mb_strlen($name) > 80) {
            throw new BusinessException('分组名称须为 1 至 80 个字', 422);
        }
        try {
            if ($id > 0) {
                $this->assertGroup($id);
                $this->groups()->where('id', $id)->update(['name' => $name]);
            } else {
                $id = $this->groups()->insertGetId(['tenant_id' => CurrentUserContext::tenantId(), 'name' => $name]);
            }
        } catch (UniqueConstraintViolationException) {
            throw new BusinessException('分组名称已存在', 422);
        }
        return $this->success(['id' => $id, 'name' => $name]);
    }

    /** 修改文件显示名或移动分组，保留真实文件及下载扩展名。 */
    public function update(Request $request): Response
    {
        $query = $this->materials()->where('id', (int)$request->post('id', 0));
        $item = $query->first();
        if ($item === null) {
            throw new BusinessException('素材不存在', 404);
        }
        $groupId = (int)$request->post('group_id', $item->group_id);
        $this->assertGroup($groupId);
        $base = trim((string)$request->post('name', pathinfo($item->name, PATHINFO_FILENAME)));
        $name = $base . '.' . $item->extension;
        if ($base === '' || mb_strlen($name) > 255 || preg_match('~[/\\\\\x00-\x1f]~', $base)) {
            throw new BusinessException('请输入有效的文件名称', 422);
        }
        $query->update(['name' => $name, 'group_id' => $groupId]);
        return $this->success([], '素材已更新');
    }

    /** 按当前租户及素材 ID 下载文件内容。 */
    public function download(Request $request): Response
    {
        $item = $this->materials()->find((int)$request->get('id', 0));
        if ($item === null) {
            return ApiResponse::fail('素材不存在', 404)->withStatus(404);
        }
        $path = runtime_path('materials/' . $item->storage_key);
        if (!is_file($path)) {
            return ApiResponse::fail('素材文件不存在', 404)->withStatus(404);
        }
        return response()->withFile($path)
            ->withHeaders([
                'Content-Type' => $item->mime,
                'Content-Disposition' => "attachment; filename*=UTF-8''" . rawurlencode($item->name),
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ]);
    }

    /** 移除素材库中的源文件，业务单据中的副本独立保存。 */
    public function delete(Request $request): Response
    {
        $query = $this->materials()->where('id', (int)$request->post('id', 0));
        $item = $query->first();
        if ($item === null) {
            throw new BusinessException('素材不存在', 404);
        }
        $path = runtime_path('materials/' . $item->storage_key);
        if (is_file($path) && !unlink($path)) {
            throw new BusinessException('删除素材文件失败', 500);
        }
        $query->delete();
        return $this->success([], '素材已删除');
    }

    /** 素材管理与选择器共用按会话租户约束的查询。 */
    public function materials(): Builder
    {
        return Db::table(MaterialsDataBase::TABLE)->where('tenant_id', CurrentUserContext::tenantId());
    }

    /** 素材分组只允许在当前商户下查询和维护。 */
    public function groups(): Builder
    {
        return Db::table(MaterialGroupsDataBase::TABLE)->where('tenant_id', CurrentUserContext::tenantId());
    }

    /** 未分组为 0，其他分组必须属于当前商户。 */
    public function assertGroup(int $id): void
    {
        if ($id !== 0 && !$this->groups()->where('id', $id)->exists()) {
            throw new BusinessException('素材分组不存在', 422);
        }
    }
}
