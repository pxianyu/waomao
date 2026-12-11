<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\model\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use app\merchant\support\TenantScope;

class ReportExportTask extends BaseModel
{
    protected $table = 'report_export_tasks';

    public static function queryScoped(?string $alias = null): Builder
    {
        $query = static::query();
        if ($alias !== null && $alias !== '') {
            $query->from('report_export_tasks as ' . $alias);
            TenantScope::apply($query, $alias . '.tenant_id');
            return $query;
        }

        TenantScope::apply($query);
        return $query;
    }
}
