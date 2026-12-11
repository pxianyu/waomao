<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\exception\BusinessException;
use app\model\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\support\TenantScope;

/** 表示同一厂家下的接单门店及账套模式。 */
final class SalesStore extends BaseModel
{
    protected $table = 'sales_stores';
    protected $hidden = ['receipt_account'];
    protected $casts = ['receipt_account' => 'array'];

    /** 共享厂家库存、应收和默认价格体系。 */
    public const string SHARED = 'SHARED';
    /** 独立核算门店的库存、应收和价格体系。 */
    public const string INDEPENDENT = 'INDEPENDENT';
    /** 门店配置与跨门店管理使用的权限前缀。 */
    public const string PAGE = 'waimao.page.sales_stores';

    /** 以租户和门店成员身份约束可操作渠道。 */
    public static function accessible(): Builder
    {
        $query = self::query();
        TenantScope::apply($query, 'sales_stores.tenant_id');
        if (!CurrentUserContext::canAny([self::PAGE . '.manage_all'])) {
            $query->whereExists(static function ($members): void {
                $members->from('sales_store_users')
                    ->whereColumn('sales_store_users.tenant_id', 'sales_stores.tenant_id')
                    ->whereColumn('sales_store_users.store_id', 'sales_stores.id')
                    ->where('sales_store_users.user_id', CurrentUserContext::userId());
            });
        }
        return $query;
    }

    /** 取出获授权的门店，交易用途默认要求门店启用。 */
    public static function requireAccessible(int $id, bool $enabled = true): self
    {
        $query = self::accessible()->whereKey($id);
        if ($enabled) {
            $query->where('enabled', true);
        }
        $store = $query->first();
        if ($store === null) {
            throw new BusinessException('门店不存在或无权访问', 403);
        }
        return $store;
    }

    /** 共享门店入厂家账套，独立门店使用自身编号。 */
    public function accountingStoreId(): int
    {
        return $this->mode === self::INDEPENDENT ? (int)$this->id : 0;
    }
}

