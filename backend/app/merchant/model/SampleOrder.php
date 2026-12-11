<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\model\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use app\merchant\support\TenantScope;

class SampleOrder extends BaseModel
{
    protected $table = 'sample_orders';

    public static function queryNotDeleted(?string $alias = null): Builder
    {
        $query = static::query();
        if ($alias !== null && $alias !== '') {
            $query->from('sample_orders as ' . $alias);
            TenantScope::apply($query, $alias . '.tenant_id');
            return $query->whereNull($alias . '.deleted_at');
        }
        TenantScope::apply($query);
        return $query->whereNull('deleted_at');
    }

    public static function queryByCustomer(int $customerId): Builder
    {
        return static::queryNotDeleted('so')->where('so.customer_id', $customerId);
    }

    public static function statusText(string $status): string
    {
        return match (strtoupper(trim($status))) {
            'CREATED' => '备样中',
            'SHIPPED' => '已发出',
            'DONE' => '已签收',
            'EXCEPTION' => '异常备注',
            default => $status,
        };
    }
}
