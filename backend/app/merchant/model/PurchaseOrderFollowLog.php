<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\model\BaseModel;
use Illuminate\Database\Eloquent\Builder;

class PurchaseOrderFollowLog extends BaseModel
{
    protected $table = 'purchase_order_follow_logs';

    public static function queryByPurchaseOrderId(int $purchaseOrderId): Builder
    {
        return static::query()
            ->where('purchase_order_id', $purchaseOrderId)
            ->orderByDesc('follow_at')
            ->orderByDesc('purchase_order_follow_logs.id');
    }
}
