<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\model\BaseModel;
use app\exception\BusinessException;
use app\service\Money;
use Illuminate\Database\Eloquent\Builder;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\support\TenantScope;

/** 商户报价与经销商报价共享的记录及报价生命周期。 */
class Quotation extends BaseModel
{
    protected $table = 'quotations';
    protected $casts = ['dealer_quote_snapshot' => 'array'];

    /** 通过当前报价行查询同租户、同客户、同接单渠道的订货单。 */
    public static function dealerOrderMatch(): Builder
    {
        return SalesOrder::query()->whereColumn('sales_orders.quotation_id', 'quotations.id')
            ->whereColumn('sales_orders.tenant_id', 'quotations.tenant_id')
            ->whereColumn('sales_orders.customer_id', 'quotations.customer_id')
            ->whereColumn('sales_orders.dealer_store_id', 'quotations.dealer_store_id');
    }

    /** 已转单和已过期取自实时业务状态，报价的原始状态继续记录客户决定。 */
    public function scopeFilterDealerQuoteStatus(Builder $query, string $status): void
    {
        match ($status) {
            '' => null,
            'CONVERTED' => $query->where('status', 'ACCEPTED')->whereExists(self::dealerOrderMatch()),
            'ACCEPTED' => $query->where('status', 'ACCEPTED')->whereNotExists(self::dealerOrderMatch()),
            'EXPIRED' => $query->where('status', 'PUBLISHED')->where('valid_until', '<', date('Y-m-d')),
            'PUBLISHED' => $query->where('status', 'PUBLISHED')->where('valid_until', '>=', date('Y-m-d')),
            default => $query->where('status', $status),
        };
    }

    /** 查询当前租户的外贸报价，排除独立管理的订货报价。 */
    public static function queryNotDeleted(?string $alias = null): Builder
    {
        $query = static::query();
        if ($alias !== null && $alias !== '') {
            $query->from('quotations as ' . $alias);
            TenantScope::apply($query, $alias . '.tenant_id');
            return $query->whereNull($alias . '.deleted_at')->whereNull($alias . '.dealer_store_id');
        }
        TenantScope::apply($query);
        return $query->whereNull('deleted_at')->whereNull('dealer_store_id');
    }

    /** 检查报价状态与有效期后执行发布、撤销或经销商确认，并登记历史。 */
    public function changeDealerQuote(string $action, int $actor): ?string
    {
        $share = null;
        $snapshot = $this->dealer_quote_snapshot;
        if ($action === 'revoke' && in_array($this->status, ['DRAFT', 'PENDING', 'PUBLISHED', 'ACCEPTED'], true)) {
            // 转单与撤销共用报价行锁，生成订单后保留成交依据。
            if ($this->status === 'ACCEPTED' && self::query()->whereKey($this->id)->whereExists(self::dealerOrderMatch())->exists()) {
                throw new BusinessException('已转单的报价不能撤销', 409);
            }
            $this->status = 'REVOKED';
            $this->dealer_share_hash = null;
        } elseif ($action === 'publish' && in_array($this->status, ['DRAFT', 'PENDING'], true)
            && $this->valid_until >= date('Y-m-d')) {
            if ($this->status === 'PENDING' && (int)$snapshot['created_by'] === $actor) {
                throw new BusinessException('报价申请人不能审批自己的折扣', 403);
            }
            $this->status = 'PUBLISHED';
            $snapshot['published_at'] = self::nowString();
            $share = bin2hex(random_bytes(32));
            $this->dealer_share_hash = hash('sha256', $share);
        } elseif (in_array($action, ['accept', 'decline'], true)
            && $this->status === 'PUBLISHED' && $this->valid_until >= date('Y-m-d')) {
            $this->status = $action === 'accept' ? 'ACCEPTED' : 'DECLINED';
            if ($action === 'decline') {
                $this->dealer_share_hash = null;
            }
        } else {
            throw new BusinessException('报价已过期或当前状态不允许执行该操作', 409);
        }
        $snapshot['history'][] = ['action' => $action, 'actor' => $actor, 'at' => self::nowString()];
        $this->dealer_quote_snapshot = $snapshot;
        $this->save();
        return $share;
    }

    /** 读取指定客户关联的未删除外贸报价。 */
    public static function queryByCustomer(int $customerId): Builder
    {
        return static::queryNotDeleted('q')->where('q.customer_id', $customerId);
    }

    /** 为报价列表关联客户、负责人及商品汇总，并应用人员数据范围。 */
    public static function queryListPage(?array $allowedUserIds = null): Builder
    {
        $itemAgg = QuotationItem::query()
            ->selectRaw('quotation_id, COALESCE(SUM(quantity), 0) as total_qty, COUNT(*) as item_count')
            ->groupBy('quotation_id');

        $query = static::queryNotDeleted('q')
            ->leftJoinSub($itemAgg, 'qi', 'qi.quotation_id', '=', 'q.id')
            ->leftJoin('customers as c', 'c.id', '=', 'q.customer_id')
            ->leftJoin('users as owner_user', 'owner_user.id', '=', 'q.owner_user_id');

        DataScopeFilter::apply($query, $allowedUserIds, 'q.owner_user_id');
        return $query;
    }

    /** 转换外贸报价列表使用的状态标签。 */
    public static function statusText(string $status): string
    {
        return match (strtoupper(trim($status))) {
            'CONFIRMED' => '已确认',
            'DRAFT' => '草稿',
            default => $status,
        };
    }

    /** 按数量和行数生成报价列表的商品摘要。 */
    public static function productSummaryText(float $totalQty, int $itemCount): string
    {
        return static::formatNumber($totalQty) . '/' . max(0, $itemCount);
    }

    /** 保留报价数量的小数精度并移除展示用的尾零。 */
    public static function formatNumber(float $value): string
    {
        $text = rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');
        return $text === '' ? '0' : $text;
    }

    /** 用统一的金额精度处理报价金额后生成列表展示值。 */
    public static function formatMoney(mixed $value): string
    {
        $text = rtrim(rtrim(Money::format($value), '0'), '.');
        return $text === '' ? '0' : $text;
    }
}
