<?php

declare(strict_types=1);

namespace app\merchant\repository\workbench;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\merchant\model\Note;
use app\merchant\model\User;
use app\merchant\model\WorkTask;
use app\merchant\repository\support\TenantScopeFilter;

class WorkbenchRepository
{
    public function taskList(PaginationDTO $pageQuery, ?array $allowedUserIds = null): array
    {
        $query = WorkTask::queryNotDeleted();
        $this->applyTaskDataScope($query, $allowedUserIds);
        $total = (int)$query->count();
        $sortBy = in_array($pageQuery->sortBy, ['id', 'title', 'status', 'priority', 'due_at', 'created_at'], true)
            ? $pageQuery->sortBy : 'id';
        $items = $query->orderBy($sortBy, $pageQuery->sortOrder)
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get([
                'id', 'title', 'content', 'assign_user_id', 'owner_user_id', 'status', 'priority', 'due_at', 'created_at',
            ])
            ->toArray();

        return ['items' => $items, 'total' => $total];
    }

    public function scheduleList(PaginationDTO $pageQuery, ?array $allowedUserIds = null): array
    {
        $query = WorkTask::queryNotDeleted()
            ->whereNotNull('due_at');
        $this->applyTaskDataScope($query, $allowedUserIds);
        $total = (int)$query->count();
        $items = $query->orderBy('due_at', 'asc')
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get(['id', 'title', 'status', 'priority', 'due_at'])
            ->toArray();

        return ['items' => $items, 'total' => $total];
    }

    public function noteList(PaginationDTO $pageQuery, int $userId): array
    {
        $query = Note::queryNotDeleted();
        if ($userId > 0) {
            $query->where('user_id', $userId);
        }

        $total = (int)$query->count();
        $sortBy = in_array($pageQuery->sortBy, ['id', 'title', 'pinned', 'created_at', 'updated_at'], true)
            ? $pageQuery->sortBy : 'id';
        $items = $query->orderBy($sortBy, $pageQuery->sortOrder)
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get(['id', 'user_id', 'title', 'content', 'pinned', 'created_at', 'updated_at'])
            ->toArray();

        return ['items' => $items, 'total' => $total];
    }

    public function saveNote(int $noteId, int $userId, string $title, string $content, int $pinned): array
    {
        $now = Note::nowString();
        if ($noteId > 0) {
            $model = Note::queryManageableByUser($userId)->where('id', $noteId)->first();
            if ($model === null) {
                throw new BusinessException('笔记不存在或无权限');
            }
            $model->title = $title;
            $model->content = $content;
            $model->pinned = $pinned;
            $model->updated_at = $now;
            $model->save();
            return $model->toArray();
        }

        $model = Note::queryNotDeleted()->create(TenantScopeFilter::fill([
            'user_id' => $userId,
            'title' => $title,
            'content' => $content,
            'pinned' => $pinned,
            'created_at' => $now,
            'updated_at' => $now,
        ]));
        return $model->toArray();
    }

    public function assignTask(int $taskId, int $assignUserId, ?array $allowedUserIds = null): bool
    {
        if ($taskId <= 0 || $assignUserId <= 0) {
            throw new BusinessException('任务ID和分配人不能为空');
        }

        $query = WorkTask::queryTaskList($allowedUserIds)->where('id', $taskId);
        $updated = (bool)$query->update([
            'assign_user_id' => $assignUserId,
            'updated_at' => WorkTask::nowString(),
        ]);

        return $updated || $query->exists();
    }

    public function taskPage(PaginationDTO $pageQuery, array $filters, ?array $allowedUserIds = null): array
    {
        $query = WorkTask::queryTaskList($allowedUserIds);
        $keyword = trim((string)($filters['rwnr'] ?? ''));
        if ($keyword !== '') {
            $query->where('content', 'like', "%{$keyword}%");
        }
        $assignUserId = (int)($filters['assign_user_id'] ?? ($filters['user_id'] ?? 0));
        if ($assignUserId > 0) {
            $query->where('assign_user_id', $assignUserId);
        }
        $statusFilter = trim((string)($filters['sfwc'] ?? ($filters['status'] ?? '')));
        if ($statusFilter === 'open') {
            $query->whereIn('status', [WorkTask::STATUS_TODO, WorkTask::STATUS_DOING]);
        } elseif ($statusFilter !== '') {
            $query->where('status', WorkTask::mapLegacyFollowStatus($statusFilter));
        }

        $total = (int)(clone $query)->count();
        [$sortColumn, $sortOrder] = $this->resolveTaskSort($pageQuery);
        $rows = $query->orderBy($sortColumn, $sortOrder)
            ->orderBy('id', 'desc')
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get(['id', 'content', 'status', 'assign_user_id', 'owner_user_id', 'due_at', 'created_at', 'updated_at'])
            ->toArray();

        $userIds = [];
        foreach ($rows as $row) {
            $userIds[] = (int)($row['owner_user_id'] ?? 0);
            $userIds[] = (int)($row['assign_user_id'] ?? 0);
        }
        $userLabels = User::labelMap($userIds);

        $items = [];
        foreach ($rows as $row) {
            $items[] = $this->mapTaskRow($row, $userLabels);
        }

        return ['items' => $items, 'total' => $total];
    }

    public function taskUserOptions(): array
    {
        return User::queryListWithRelations()
            ->where('u.status', 1)
            ->orderBy('u.id')
            ->get()
            ->map(static function (User $user): array {
                $name = trim((string)$user->nickname);
                if ($name === '') {
                    $name = trim((string)$user->username);
                }
                $roles = trim((string)($user->role_names ?? ''));

                return [
                    'id' => (int)$user->id,
                    'name' => $name !== '' ? $name : (string)$user->id,
                    'assignment_label' => ($roles !== '' ? $roles . ' -- ' : '') . $name . ' · ' . $user->getAttribute('username') . ' #' . $user->getKey(),
                ];
            })
            ->toArray();
    }

    public function taskSave(array $payload, int $currentUserId, ?array $allowedUserIds = null): void
    {
        $content = trim((string)($payload['rwnr'] ?? ''));
        if ($content === '') {
            throw new BusinessException('任务内容不能为空');
        }
        $id = (int)($payload['id'] ?? 0);
        $dueDate = trim((string)($payload['riqi'] ?? ''));
        if ($dueDate === '') {
            throw new BusinessException('要求完成日期不能为空');
        }
        $model = $id > 0 ? WorkTask::queryTaskList($allowedUserIds)->where('id', $id)->first() : null;
        if ($id > 0 && $model === null) {
            throw new BusinessException('任务不存在或无权限');
        }
        $dueAt = $dueDate === '' ? null : $dueDate . ' 23:59:59';
        $status = WorkTask::mapLegacyFollowStatus((string)($payload['sfwc'] ?? WorkTask::STATUS_DOING));
        $now = WorkTask::nowString();

        $data = [
            'title' => mb_substr($content, 0, 180),
            'content' => $content,
            'due_at' => $dueAt,
            'status' => $status,
            'updated_at' => $now,
        ];

        if ($model === null) {
            $data['status'] = WorkTask::STATUS_DOING;
            $data['owner_user_id'] = $currentUserId > 0 ? $currentUserId : null;
            $data['assign_user_id'] = $currentUserId > 0 ? $currentUserId : null;
            $data['priority'] = 2;
            $data['created_at'] = $now;
            WorkTask::queryNotDeleted()->create(TenantScopeFilter::fill($data));
            return;
        }

        $model->fill($data)->save();
    }

    /** 只修改完成状态，避免覆盖 PC 同时编辑的内容和日期。 */
    public function completeTask(int $id, ?array $allowedUserIds): void
    {
        $query = WorkTask::queryTaskList($allowedUserIds)->whereKey($id);
        $updated = (clone $query)->where('status', '<>', WorkTask::STATUS_DONE)->update([
            'status' => WorkTask::STATUS_DONE,
            'updated_at' => WorkTask::nowString(),
        ]);
        if (!$updated && !$query->exists()) {
            throw new BusinessException('任务不存在或无权限', 403);
        }
    }

    public function taskDelete(array $ids, ?array $allowedUserIds = null): bool
    {
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        if ($cleanIds === []) {
            return true;
        }
        $now = WorkTask::nowString();
        WorkTask::queryTaskList($allowedUserIds)
            ->whereIn('id', $cleanIds)
            ->update(['deleted_at' => $now, 'updated_at' => $now]);

        return true;
    }

    public function notePage(PaginationDTO $pageQuery, array $filters, int $userId): array
    {
        $title = trim((string)($filters['title'] ?? ''));
        $content = trim((string)($filters['content'] ?? ''));
        $query = Note::queryVisibleWithFilters($userId, $title, $content);

        $total = (int)(clone $query)->count();
        $hasSort = in_array($pageQuery->sortBy, ['id', 'title', 'content', 'pinned', 'created_at', 'updated_at'], true);
        $sortBy = $hasSort ? $pageQuery->sortBy : 'created_at';
        $sortOrder = $hasSort ? $pageQuery->sortOrder : 'desc';

        $rows = $query->orderBy($sortBy, $sortOrder)
            ->orderBy('id', 'desc')
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get(['id', 'user_id', 'title', 'content', 'pinned', 'created_at', 'updated_at'])
            ->toArray();
        $userLabels = User::labelMap(array_map(static fn (array $row): int => (int)($row['user_id'] ?? 0), $rows));
        $canManageAll = (int)User::queryNotDeleted('u')->where('u.id', $userId)->value('u.is_super') === 1;

        $items = [];
        foreach ($rows as $row) {
            $items[] = $this->mapNoteRow(
                $row,
                $userLabels,
                $canManageAll || (int)($row['user_id'] ?? 0) === $userId
            );
        }

        return ['items' => $items, 'total' => $total];
    }

    public function noteDelete(array $ids, int $userId): bool
    {
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        if ($cleanIds === []) {
            return true;
        }
        $now = Note::nowString();
        Note::queryManageableByUser($userId)
            ->whereIn('id', $cleanIds)
            ->update(['deleted_at' => $now, 'updated_at' => $now]);

        return true;
    }

    private function applyTaskDataScope($query, ?array $allowedUserIds): void
    {
        if ($allowedUserIds === null) {
            return;
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $allowedUserIds), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            $query->whereRaw('1 = 0');
            return;
        }
        if (count($ids) === 1) {
            $id = $ids[0];
            $query->where(function ($builder) use ($id): void {
                $builder->where('owner_user_id', $id)->orWhere('assign_user_id', $id);
            });
            return;
        }
        $query->where(function ($builder) use ($ids): void {
            $builder->whereIn('owner_user_id', $ids)->orWhereIn('assign_user_id', $ids);
        });
    }

    private function mapTaskRow(array $row, array $userLabels): array
    {
        $status = (string)($row['status'] ?? WorkTask::STATUS_DOING);
        $ownerLabel = $userLabels[(int)($row['owner_user_id'] ?? 0)] ?? '';

        return [
            'id' => (int)$row['id'],
            'create_time' => (string)($row['created_at'] ?? ''),
            'update_time' => (string)($row['updated_at'] ?? ''),
            'create_user' => $ownerLabel,
            'update_user' => $ownerLabel,
            'pic' => null,
            'riqi' => $this->dateOnly((string)($row['due_at'] ?? '')),
            'rwnr' => (string)($row['content'] ?? ''),
            'sfwc' => WorkTask::legacyStatusIcon($status),
            'sfwc_text' => WorkTask::legacyStatusText($status),
            'assign_user_id' => (int)($row['assign_user_id'] ?? 0),
            'user_id' => $userLabels[(int)($row['assign_user_id'] ?? 0)] ?? '',
        ];
    }

    private function mapNoteRow(array $row, array $userLabels, bool $canDelete): array
    {
        $userLabel = $userLabels[(int)($row['user_id'] ?? 0)] ?? '';

        return [
            'id' => (int)$row['id'],
            'create_time' => (string)($row['created_at'] ?? ''),
            'update_time' => (string)($row['updated_at'] ?? ''),
            'create_user' => $userLabel,
            'update_user' => $userLabel,
            'title' => (string)($row['title'] ?? ''),
            'is_public' => ((int)($row['pinned'] ?? 0) === 1) ? '公开' : '仅自己可见',
            'content' => (string)($row['content'] ?? ''),
            'can_delete' => $canDelete,
        ];
    }

    private function dateOnly(string $dateTime): string
    {
        if ($dateTime === '') {
            return '';
        }

        return substr($dateTime, 0, 10);
    }

    /**
     * 兼容旧列表参数名到当前任务表字段的排序映射。
     *
     * @return array{0:string,1:string}
     */
    private function resolveTaskSort(PaginationDTO $pageQuery): array
    {
        $sortMap = [
            'id' => 'id',
            'riqi' => 'due_at',
            'rwnr' => 'content',
            'sfwc' => 'status',
            'user_id' => 'assign_user_id',
            'create_user' => 'owner_user_id',
            'create_time' => 'created_at',
            'update_user' => 'owner_user_id',
            'update_time' => 'updated_at',
        ];

        $sortBy = trim((string)$pageQuery->sortBy);
        $sortColumn = $sortMap[$sortBy] ?? 'due_at';
        $sortOrder = strtolower((string)$pageQuery->sortOrder) === 'asc' ? 'asc' : 'desc';

        return [$sortColumn, $sortOrder];
    }
}
