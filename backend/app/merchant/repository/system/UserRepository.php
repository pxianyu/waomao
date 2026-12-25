<?php

declare(strict_types=1);

namespace app\merchant\repository\system;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use app\merchant\model\User;
use app\merchant\model\UserRole;
use app\merchant\model\UserToken;
use app\merchant\repository\support\TenantScopeFilter;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\support\PublicImageUrl;
use support\Db;

class UserRepository
{
    public function page(PaginationDTO $pageQuery, array $filters): array
    {
        $query = User::queryNotDeleted('u');
        $username = trim((string)($filters['username'] ?? ''));
        if ($username !== '') {
            $query->where('u.username', 'like', "%{$username}%");
        }
        $name = trim((string)($filters['name'] ?? ''));
        if ($name !== '') {
            $query->where('u.nickname', 'like', "%{$name}%");
        }

        $total = (int)(clone $query)->count();
        $rowsQuery = User::queryListWithRelations()
            ->when($username !== '', static function ($builder) use ($username): void {
                $builder->where('u.username', 'like', "%{$username}%");
            })
            ->when($name !== '', static function ($builder) use ($name): void {
                $builder->where('u.nickname', 'like', "%{$name}%");
            });
        $this->applyListSort($rowsQuery, $pageQuery);
        $rows = $rowsQuery
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get()
            ->toArray();

        $items = [];
        foreach ($rows as $row) {
            $ext = $this->decodeExt($row['ext'] ?? null);
            $items[] = [
                'id' => (int)$row['id'],
                'head' => PublicImageUrl::normalize((string)($ext['head'] ?? '')),
                'create_time' => $this->displayTime($ext, 'create_time_display', $row['created_at'] ?? ''),
                'update_time' => $this->displayTime($ext, 'update_time_display', $row['updated_at'] ?? ''),
                'create_user' => (string)($ext['create_user'] ?? ''),
                'update_user' => (string)($ext['update_user'] ?? ''),
                'username' => (string)($row['username'] ?? ''),
                'name' => (string)($row['nickname'] ?? ''),
                'tel' => (string)($row['mobile'] ?? ''),
                'email' => (string)($row['email'] ?? ''),
                'bumen_id' => (string)($row['department_name'] ?? ''),
                'juese_id' => (string)($row['role_names'] ?? ''),
                'beizhu' => (string)($ext['beizhu'] ?? ''),
                'flg' => (int)($row['status'] ?? 0) === 1 ? '是' : '否',
                'protectedUser' => (int)$row['id'] === CurrentUserContext::userId(),
            ];
        }
        return ['items' => $items, 'total' => $total];
    }

    public function find(int $id): ?array
    {
        $model = User::findNotDeleted($id);
        if ($model === null) {
            return null;
        }
        $row = $model->toArray();
        $ext = $this->decodeExt($row['ext'] ?? null);
        $roleQuery = UserRole::query()->where('user_id', $id);
        TenantScopeFilter::apply($roleQuery);
        $roleId = (int)$roleQuery->value('role_id');
        return [
            'id' => (int)$row['id'],
            'head' => PublicImageUrl::normalize((string)($ext['head'] ?? '')),
            'username' => (string)($row['username'] ?? ''),
            'password' => '',
            'qpassword' => '',
            'name' => (string)($row['nickname'] ?? ''),
            'tel' => (string)($row['mobile'] ?? ''),
            'email' => (string)($row['email'] ?? ''),
            'bumen_id' => (int)($row['department_id'] ?? 0),
            'juese_id' => $roleId,
            'beizhu' => (string)($ext['beizhu'] ?? ''),
            'flg' => (int)($row['status'] ?? 0) === 1 ? '是' : '否',
            'protectedUser' => (int)$row['id'] === CurrentUserContext::userId(),
        ];
    }

    public function save(array $payload, string $username): int
    {
        $id = (int)($payload['id'] ?? 0);
        $account = trim((string)($payload['username'] ?? ''));
        if ($account === '') {
            throw new BusinessException('请输入用户名');
        }
        $model = $id > 0 ? User::findNotDeleted($id) : null;
        $duplicateQuery = User::queryNotDeleted()->where('username', $account);
        if ($id > 0) {
            $duplicateQuery->where('id', '<>', $id);
        }
        if ($duplicateQuery->exists()) {
            throw new BusinessException('账户名已存在');
        }

        $departmentId = (int)($payload['bumen_id'] ?? ($model?->department_id ?? 0));
        if ($departmentId > 0 && (new DepartmentRepository())->find($departmentId) === null) {
            throw new BusinessException('组织机构不存在');
        }
        $roleId = (int)($payload['juese_id'] ?? 0);
        if ($roleId > 0 && !(new RoleRepository())->existsActive($roleId)) {
            throw new BusinessException('角色不存在');
        }

        $ext = $this->decodeExt($model?->ext ?? null);
        unset($ext['plain_password']);
        foreach (['head', 'beizhu'] as $key) {
            if (array_key_exists($key, $payload)) {
                $ext[$key] = trim((string)$payload[$key]);
            }
        }
        $plainPassword = trim((string)($payload['password'] ?? ''));
        $ext['update_user'] = $username;
        if ($model === null) {
            $ext['create_user'] = $username;
        }
        $now = User::nowString();
        $status = array_key_exists('flg', $payload)
            ? (trim((string)$payload['flg']) === '是' ? 1 : 0)
            : (int)($model?->status ?? 1);

        $data = [
            'username' => $account,
            'nickname' => trim((string)($payload['name'] ?? ($model?->nickname ?? ''))),
            'mobile' => trim((string)($payload['tel'] ?? ($model?->mobile ?? ''))),
            'email' => trim((string)($payload['email'] ?? ($model?->email ?? ''))),
            'department_id' => $departmentId ?: null,
            'status' => $status,
            'ext' => json_encode($ext, JSON_UNESCAPED_UNICODE),
            'updated_at' => $now,
        ];
        if ($plainPassword !== '') {
            $data['password'] = password_hash($plainPassword, PASSWORD_BCRYPT);
        }

        if ($model === null) {
            if (!isset($data['password'])) {
                throw new BusinessException('请输入登录密码');
            }
            $data['created_at'] = $now;
            $created = User::query()->create(TenantScopeFilter::fill($data));
            $this->replaceRole((int)$created->id, $roleId);
            return (int)$created->id;
        }
        return Db::transaction(function () use ($model, $data, $roleId, $now): int {
            $model->fill($data)->save();
            $this->replaceRole((int)$model->id, $roleId);
            if ($data['status'] === 0) {
                UserToken::revokeUsers(CurrentUserContext::tenantId(), [$model->getKey()], $now);
            }
            return (int)$model->id;
        });
    }

    public function delete(array $ids, int $currentUserId): bool
    {
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        if ($cleanIds === []) {
            return true;
        }
        if ($currentUserId > 0 && in_array($currentUserId, $cleanIds, true)) {
            throw new BusinessException('当前登录用户不能删除');
        }
        $remaining = (int)User::queryNotDeleted()->whereNotIn('id', $cleanIds)->count();
        if ($remaining < 1) {
            return false;
        }
        Db::transaction(static function () use ($cleanIds): void {
            $now = User::nowString();
            User::softDeleteByIds($cleanIds, $now);
            UserToken::revokeUsers(CurrentUserContext::tenantId(), $cleanIds, $now);
        });
        return true;
    }

    public function logPage(PaginationDTO $pageQuery, int $userId): array
    {
        $query = UserToken::query()
            ->from('waimao_user_tokens as t')
            ->leftJoin('users as u', function ($join): void {
                $join->on('u.id', '=', 't.user_id')
                    ->on('u.tenant_id', '=', 't.tenant_id');
            });
        TenantScopeFilter::apply($query, 't.tenant_id');
        $total = (int)(clone $query)->count();
        $items = $query->orderBy('t.' . ($pageQuery->sortBy === 'login_time' ? 'created_at' : 'id'), $pageQuery->sortOrder)
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get([
                't.id',
                'u.username',
                'u.nickname as name',
                't.created_at as login_time',
                't.login_ip',
            ])
            ->toArray();
        foreach ($items as &$item) {
            $item['login_time'] = $this->formatDateTime($item['login_time'] ?? '');
        }
        unset($item);
        return ['items' => $items, 'total' => $total];
    }

    private function replaceRole(int $userId, int $roleId): void
    {
        UserRole::replaceForUser($userId, $roleId, User::nowString());
    }

    private function applyListSort(Builder $query, PaginationDTO $pageQuery): void
    {
        $sortBy = trim((string)$pageQuery->sortBy);
        $sortOrder = strtolower((string)$pageQuery->sortOrder) === 'asc' ? 'asc' : 'desc';

        $column = match ($sortBy) {
            'username' => 'u.username',
            'flg' => 'u.status',
            'name' => 'u.nickname',
            'tel' => 'u.mobile',
            'email' => 'u.email',
            'bumen_id' => 'department_name',
            'juese_id' => 'role_names',
            'create_time' => 'u.created_at',
            'update_time' => 'u.updated_at',
            default => '',
        };
        if ($column !== '') {
            $query->orderBy($column, $sortOrder);
            return;
        }

        $jsonPath = match ($sortBy) {
            'beizhu' => '$.beizhu',
            'create_user' => '$.create_user',
            'update_user' => '$.update_user',
            default => '',
        };
        if ($jsonPath !== '') {
            $query->orderByRaw("JSON_UNQUOTE(JSON_EXTRACT(u.ext, '{$jsonPath}')) {$sortOrder}");
            return;
        }

        $query->orderBy('u.id', $sortOrder);
    }

    private function decodeExt(mixed $ext): array
    {
        if (!is_string($ext) || $ext === '') {
            return [];
        }
        $data = json_decode($ext, true);
        return is_array($data) ? $data : [];
    }

    private function formatDateTime(mixed $value): string
    {
        $text = is_string($value) ? trim($value) : '';
        if ($text === '') {
            return '';
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $text) === 1) {
            return $text;
        }
        try {
            return Carbon::parse($text)->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            return $text;
        }
    }

    private function displayTime(array $ext, string $displayKey, mixed $fallback): string
    {
        $text = trim((string)($ext[$displayKey] ?? ''));
        if ($text !== '') {
            return $text;
        }
        return $this->formatDateTime($fallback);
    }
}
