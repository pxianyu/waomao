<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\model\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use app\merchant\support\TenantScope;

class CustomerReminder extends BaseModel
{
    protected $table = 'customer_reminders';

    public $timestamps = false;

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public static function queryPendingByCustomer(int $customerId): Builder
    {
        $query = static::query();
        TenantScope::apply($query);

        return $query->where('customer_id', $customerId)
            ->where('status', 0)
            ->orderByDesc('remind_at');
    }
}
