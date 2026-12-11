<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\model\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use app\merchant\support\TenantScope;
use support\Db;

class Customer extends BaseModel
{
    protected $table = 'customers';

    public function category(): BelongsTo
    {
        return $this->belongsTo(CustomerCategory::class, 'category_id');
    }

    public function salesOrders(): HasMany
    {
        return $this->hasMany(SalesOrder::class, 'customer_id');
    }

    public function reminders(): HasMany
    {
        return $this->hasMany(CustomerReminder::class, 'customer_id');
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(CustomerContact::class, 'customer_id');
    }

    public static function queryNotDeleted(?string $alias = null): Builder
    {
        $query = static::query();
        if ($alias !== null && $alias !== '') {
            $query->from('customers as ' . $alias);
            TenantScope::apply($query, $alias . '.tenant_id');
            return $query->whereNull($alias . '.deleted_at');
        }
        TenantScope::apply($query);
        return $query->whereNull('deleted_at');
    }

    public static function queryWithOrderCount(): Builder
    {
        return static::queryNotDeleted()->withCount('salesOrders');
    }

    public static function queryListBase(bool $isPublicPool): Builder
    {
        return static::applyListJoins(
            static::queryNotDeleted('c')->where('c.is_public_pool', $isPublicPool ? 1 : 0)
        );
    }

    public static function queryRecycleBase(): Builder
    {
        $query = static::query()->from('customers as c');
        TenantScope::apply($query, 'c.tenant_id');

        return static::applyListJoins($query);
    }

    private static function applyListJoins(Builder $query): Builder
    {
        $tenantId = TenantScope::currentTenantId();
        $latestLogSub = static::latestFollowLogSubQuery();
        // 取最早的待办，同一时间的多条提醒只显示一条。
        $pendingReminder = CustomerReminder::query()->from('customer_reminders as pending')
            ->whereColumn('pending.tenant_id', 'c.tenant_id')->whereColumn('pending.customer_id', 'c.id')
            ->where('pending.status', 0)->orderBy('pending.remind_at')->orderBy('pending.id')->select('pending.id')->limit(1);

        return $query
            ->leftJoinSub($latestLogSub, 'latest_log', static function ($join): void {
                $join->on('latest_log.customer_id', '=', 'c.id');
            })
            ->leftJoin('customer_follow_logs as lfd', 'lfd.id', '=', 'latest_log.latest_log_id')
            ->leftJoin('customer_reminders as cr', static function ($join) use ($pendingReminder): void {
                $join->on('cr.tenant_id', '=', 'c.tenant_id')->where('cr.id', '=', $pendingReminder);
            })
            ->leftJoin('customer_categories as cc', static function ($join) use ($tenantId): void {
                $join->on('cc.id', '=', 'c.category_id')
                    ->whereNull('cc.deleted_at');
                if ($tenantId > 0) {
                    $join->where('cc.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('users as owner_user', 'owner_user.id', '=', 'c.owner_user_id')
            ->leftJoin('dealer_price_levels as dealer_level', static function ($join): void {
                $join->on('dealer_level.tenant_id', '=', 'c.tenant_id')
                    ->on('dealer_level.id', '=', 'c.dealer_price_level_id')->where('dealer_level.store_id', 0);
            })
            ->leftJoin('users as updated_user', 'updated_user.id', '=', 'c.updated_by')
            ->leftJoinSub(static::countryMetaSubQuery(), 'country_dict', static function ($join): void {
                $join->on('country_dict.dict_value', '=', 'c.country_code');
            })
            ->leftJoinSub(static::dictLabelSubQuery('CUSTOMER_SOURCE'), 'source_dict', static function ($join): void {
                $join->on('source_dict.dict_value', '=', 'c.source_code');
            })
            ->leftJoinSub(static::dictLabelSubQuery('FOLLOW_STATUS'), 'progress_dict', static function ($join): void {
                $join->on('progress_dict.dict_value', '=', 'c.follow_status_code');
            });
    }

    public static function queryDuplicateCandidates(array $filters, bool $fuzzy): Builder
    {
        $query = static::queryNotDeleted('c')
            ->leftJoin('users as owner_user', 'owner_user.id', '=', 'c.owner_user_id');

        return static::applyDuplicateFilters($query, $filters, $fuzzy);
    }

    private static function latestFollowLogSubQuery()
    {
        return CustomerFollowLog::query()
            ->from('customer_follow_logs as cfl')
            ->select([
                'cfl.customer_id',
                Db::raw('MAX(cfl.id) as latest_log_id'),
            ])
            ->groupBy('cfl.customer_id');
    }

    private static function applyDuplicateFilters(Builder $query, array $filters, bool $fuzzy): Builder
    {
        return $query->where(static function (Builder $builder) use ($filters, $fuzzy): void {
            static::appendDuplicateCondition($builder, ['c.name_zh', 'c.name_en'], (string)($filters['name'] ?? ''), $fuzzy);
            static::appendDuplicateCondition($builder, ['c.contact_name'], (string)($filters['contact'] ?? ''), $fuzzy);
            static::appendDuplicateCondition($builder, ['c.email'], (string)($filters['email'] ?? ''), $fuzzy);
            static::appendDuplicateCondition($builder, ['c.phone', 'c.mobile'], (string)($filters['phone'] ?? ''), $fuzzy);
            static::appendDuplicateCondition($builder, ['c.whatsapp'], (string)($filters['whatsapp'] ?? ''), $fuzzy);
        });
    }

    private static function appendDuplicateCondition(Builder $query, array $columns, string $value, bool $fuzzy): void
    {
        $keyword = trim($value);
        if ($keyword === '') {
            return;
        }
        $operator = $fuzzy ? 'like' : '=';
        $needle = $fuzzy ? '%' . $keyword . '%' : $keyword;
        foreach ($columns as $column) {
            $query->orWhere($column, $operator, $needle);
        }
    }

    public static function queryNotDeletedAlias(string $alias): Builder
    {
        return static::queryNotDeleted($alias);
    }

    private static function dictLabelSubQuery(string $dictCode)
    {
        $query = Db::table('dict_items as di')
            ->join('dict_types as dt', 'dt.id', '=', 'di.dict_type_id')
            ->where('dt.dict_code', $dictCode)
            ->where('di.status', 1);
        TenantScope::apply($query, 'di.tenant_id');
        TenantScope::apply($query, 'dt.tenant_id');

        return $query->select([
            'di.item_value as dict_value',
            'di.item_label as dict_label',
        ]);
    }

    private static function countryMetaSubQuery()
    {
        $query = Db::table('dict_items as di')
            ->join('dict_types as dt', 'dt.id', '=', 'di.dict_type_id')
            ->where('dt.dict_code', 'COUNTRY')
            ->where('di.status', 1);
        TenantScope::apply($query, 'di.tenant_id');
        TenantScope::apply($query, 'dt.tenant_id');

        return $query->select([
            'di.item_value as dict_value',
            Db::raw("CONCAT(di.item_label, JSON_UNQUOTE(JSON_EXTRACT(di.ext, '$.ename'))) as dict_label"),
            Db::raw("JSON_UNQUOTE(JSON_EXTRACT(di.ext, '$.time')) as country_time_offset"),
        ]);
    }
}
