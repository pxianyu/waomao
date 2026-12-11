<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\model\BaseModel;
use Illuminate\Database\Eloquent\Builder;

class SalesOrderFollowLog extends BaseModel
{
    protected $table = 'sales_order_follow_logs';

    public static function queryBySalesOrderId(int $salesOrderId): Builder
    {
        return static::query()
            ->where('sales_order_id', $salesOrderId)
            ->orderByDesc('follow_at')
            ->orderByDesc('sales_order_follow_logs.id');
    }
}
