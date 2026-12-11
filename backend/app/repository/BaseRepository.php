<?php

declare(strict_types=1);

namespace app\repository;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use app\merchant\repository\support\TenantScopeFilter;
use app\merchant\support\TenantScope;

abstract class BaseRepository
{
    abstract protected function modelClass(): string;

    protected function query(): Builder
    {
        /** @var Model $model */
        $model = new ($this->modelClass())();
        $query = $model->newQuery();
        if (class_exists(TenantScope::class) && class_exists(TenantScopeFilter::class) && TenantScope::shouldApplyToModel($model)) {
            TenantScopeFilter::apply($query, $model->qualifyColumn(TenantScope::column()));
        }
        return $query;
    }

    public function findOrFail(int $id): Model
    {
        return $this->query()->findOrFail($id);
    }

    public function create(array $payload): Model
    {
        if (class_exists(TenantScopeFilter::class)) {
            $payload = TenantScopeFilter::fill($payload);
        }
        return $this->query()->create($payload);
    }

    public function updateById(int $id, array $payload): bool
    {
        return (bool)$this->query()->where('id', $id)->update($payload);
    }
}
