<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\model\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use app\merchant\support\TenantScope;

class ProductCommissionRule extends BaseModel
{
    protected $table = 'product_commission_rules';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public static function queryWithUserProduct(?string $alias = 'r'): Builder
    {
        $query = static::query();
        if ($alias !== null && $alias !== '') {
            $query->from('product_commission_rules as ' . $alias);
            TenantScope::apply($query, $alias . '.tenant_id');
            return $query
                ->leftJoin('users as u', 'u.id', '=', $alias . '.user_id')
                ->leftJoin('products as p', 'p.id', '=', $alias . '.product_id');
        }
        TenantScope::apply($query);
        return $query
            ->leftJoin('users as u', 'u.id', '=', 'product_commission_rules.user_id')
            ->leftJoin('products as p', 'p.id', '=', 'product_commission_rules.product_id');
    }

    public static function upsertByUserProduct(array $payload, string $now): self
    {
        $identity = ['user_id' => $payload['user_id'], 'product_id' => $payload['product_id']];
        $tenantId = TenantScope::currentTenantId();
        if ($tenantId > 0) {
            $identity[TenantScope::column()] = $tenantId;
        }

        return static::query()->updateOrCreate(
            $identity,
            [
                'rule_type' => $payload['rule_type'],
                'rule_value' => $payload['rule_value'],
                'settle_basis' => $payload['settle_basis'],
                'min_commission_cny' => $payload['min_commission_cny'],
                'max_commission_cny' => $payload['max_commission_cny'],
                'tier_rules_json' => $payload['tier_rules_json'],
                'status' => $payload['status'],
                'remark' => $payload['remark'],
                'updated_at' => $now,
                'created_at' => $now,
            ],
        );
    }
}
