<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\model\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use app\merchant\model\Warehouse;

class InventoryAudit extends BaseModel
{
    protected $table = 'inventory_audits';

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InventoryAuditItem::class, 'inventory_audit_id');
    }

    public static function queryList(): Builder
    {
        return static::query()
            ->from('inventory_audits as ia')
            ->leftJoin('warehouses as w', 'w.id', '=', 'ia.warehouse_id')
            ->leftJoin('users as owner_user', 'owner_user.id', '=', 'ia.owner_user_id')
            ->select([
                'ia.id',
                'ia.audit_no',
                'ia.status',
                'ia.audit_date',
                'ia.remark',
                'ia.created_at',
                'ia.updated_at',
                'w.name as warehouse_name',
                'owner_user.nickname as created_by_name',
                'owner_user.nickname as updated_by_name',
            ]);
    }
}
