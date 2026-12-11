<?php

declare(strict_types=1);

namespace app\merchant\repository\system;

use app\exception\BusinessException;
use app\merchant\model\Department;
use app\merchant\model\User;
use app\merchant\repository\support\TenantScopeFilter;

class DepartmentRepository
{
    public function listRows(): array
    {
        $query = Department::queryNotDeleted();

        $rows = $query
            ->orderBy('sort')
            ->orderBy('id')
            ->get(['id', 'parent_id', 'name', 'created_at', 'updated_at', 'ext'])
            ->toArray();

        $nameMap = [];
        foreach ($rows as $row) {
            $nameMap[(int)$row['id']] = (string)$row['name'];
        }

        $items = [];
        foreach ($rows as $row) {
            $ext = $this->decodeExt($row['ext'] ?? null);
            $pid = (int)($row['parent_id'] ?? 0);
            $items[] = [
                'id' => (int)$row['id'],
                'create_time' => $this->displayTime($ext, 'create_time_display', $row['created_at'] ?? ''),
                'update_time' => $this->displayTime($ext, 'update_time_display', $row['updated_at'] ?? ''),
                'create_user' => (string)($ext['create_user'] ?? ''),
                'update_user' => (string)($ext['update_user'] ?? ''),
                'title' => (string)($row['name'] ?? ''),
                'pid' => $pid,
                'pbumen_name' => $pid > 0 ? (string)($nameMap[$pid] ?? '') : null,
                'fuzerenname' => (string)($ext['fuzerenname'] ?? ''),
                'tel' => (string)($ext['tel'] ?? ''),
                'type' => (string)($ext['type'] ?? '部门'),
                'beizhu' => (string)($ext['beizhu'] ?? ''),
            ];
        }
        return $items;
    }

    public function find(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $query = Department::queryNotDeleted()->where('id', $id);
        $model = $query->first();
        if ($model === null) {
            return null;
        }
        $row = $model->toArray();
        $ext = $this->decodeExt($row['ext'] ?? null);
        return [
            'id' => (int)$row['id'],
            'name' => (string)($row['name'] ?? ''),
            'sid' => (int)($row['parent_id'] ?? 0),
            'type' => (string)($ext['type'] ?? '部门'),
            'fuzerenname' => (string)($ext['fuzerenname'] ?? ''),
            'tel' => (string)($ext['tel'] ?? ''),
            'beizhu' => (string)($ext['beizhu'] ?? ''),
        ];
    }

    public function save(array $payload, string $username): void
    {
        $name = trim((string)($payload['name'] ?? ''));
        if ($name === '') {
            return;
        }

        $id = (int)($payload['id'] ?? 0);
        $query = Department::queryNotDeleted()->where('id', $id);
        $model = $id > 0 ? $query->first() : null;
        $ext = $this->decodeExt($model?->ext ?? null);
        foreach (['type', 'fuzerenname', 'tel', 'beizhu'] as $key) {
            if (array_key_exists($key, $payload)) {
                $ext[$key] = trim((string)$payload[$key]);
            }
        }
        $ext['update_user'] = $username;
        if ($model === null) {
            $ext['create_user'] = $username;
        }

        $parentId = (int)($payload['sid'] ?? ($model?->parent_id ?? 0));
        $this->assertValidParent($id, $parentId);

        $now = Department::nowString();
        $data = [
            'name' => $name,
            'parent_id' => $parentId,
            'ext' => json_encode($ext, JSON_UNESCAPED_UNICODE),
            'updated_at' => $now,
        ];

        if ($model === null) {
            $data['sort'] = 0;
            $data['status'] = 1;
            $data['created_at'] = $now;
            Department::query()->create(TenantScopeFilter::fill($data));
            return;
        }
        $model->fill($data)->save();
    }

    public function delete(array $ids): bool
    {
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        if ($cleanIds === []) {
            return true;
        }

        if (Department::queryNotDeleted()->whereIn('parent_id', $cleanIds)->exists()) {
            throw new BusinessException('请先删除下级组织机构');
        }

        if (User::queryNotDeleted()->whereIn('department_id', $cleanIds)->exists()) {
            throw new BusinessException('组织机构下存在用户，不能删除');
        }

        $now = Department::nowString();
        $deleteQuery = Department::query()->whereIn('id', $cleanIds);
        TenantScopeFilter::apply($deleteQuery);
        $deleteQuery->update(['deleted_at' => $now, 'updated_at' => $now]);
        return true;
    }

    public function treeForUser(): array
    {
        $rows = Department::queryNotDeleted()->orderBy('sort')->orderBy('id')->get(['id', 'parent_id', 'name'])->toArray();
        $items = [];
        foreach ($rows as $row) {
            $items[] = [
                'id' => (int)$row['id'],
                'title' => (string)$row['name'],
                'iconClass' => 'fa fa-square',
                'parentId' => (int)($row['parent_id'] ?? 0),
            ];
        }
        return $items;
    }

    private function decodeExt(mixed $ext): array
    {
        if (!is_string($ext) || $ext === '') {
            return [];
        }
        $data = json_decode($ext, true);
        return is_array($data) ? $data : [];
    }

    private function displayTime(array $ext, string $displayKey, mixed $fallback): string
    {
        $text = trim((string)($ext[$displayKey] ?? ''));
        if ($text !== '') {
            return $text;
        }
        return trim((string)$fallback);
    }

    private function assertValidParent(int $id, int $parentId): void
    {
        if ($parentId <= 0) {
            return;
        }

        if ($id > 0 && $parentId === $id) {
            throw new BusinessException('上级组织机构不能选择自身或下级机构');
        }

        $rows = Department::queryNotDeleted()->get(['id', 'parent_id'])->toArray();
        $parents = [];
        $parentExists = false;
        foreach ($rows as $row) {
            $rowId = (int)($row['id'] ?? 0);
            if ($rowId <= 0) {
                continue;
            }

            $parents[$rowId] = (int)($row['parent_id'] ?? 0);
            if ($rowId === $parentId) {
                $parentExists = true;
            }
        }

        if (!$parentExists) {
            throw new BusinessException('上级组织机构不存在');
        }

        $visited = [];
        $cursor = $parentId;
        while ($id > 0 && $cursor > 0) {
            if ($cursor === $id) {
                throw new BusinessException('上级组织机构不能选择自身或下级机构');
            }

            if (isset($visited[$cursor])) {
                return;
            }

            $visited[$cursor] = true;
            $cursor = $parents[$cursor] ?? 0;
        }
    }
}
