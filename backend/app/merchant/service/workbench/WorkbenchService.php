<?php

declare(strict_types=1);

namespace app\merchant\service\workbench;

use app\exception\BusinessException;
use app\merchant\model\User;
use app\merchant\repository\workbench\WorkbenchRepository;
use app\service\BaseService;

class WorkbenchService extends BaseService
{
    public function saveNote(int $noteId, int $userId, string $title, string $content, int $pinned): array
    {
        if ($userId <= 0) {
            throw new BusinessException('用户ID不能为空');
        }
        if ($title === '') {
            throw new BusinessException('笔记标题不能为空');
        }
        $plainContent = trim(html_entity_decode(strip_tags($content), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($plainContent === '') {
            throw new BusinessException('笔记内容不能为空');
        }
        return (new WorkbenchRepository())->saveNote($noteId, $userId, $title, $content, $pinned);
    }

    public function assignTask(int $taskId, int $assignUserId, int $operatorUserId): void
    {
        if (!User::queryNotDeleted()->where('id', $assignUserId)->where('status', 1)->exists()) {
            throw new BusinessException('所属人员不存在或已停用');
        }
        $updated = (new WorkbenchRepository())->assignTask(
            $taskId,
            $assignUserId,
            $this->dataScopeUserIds($operatorUserId)
        );
        if (!$updated) {
            throw new BusinessException('任务不存在或已删除');
        }
    }

}
