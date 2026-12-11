<?php

declare(strict_types=1);

namespace app\dealer\service\finance;

use app\database\tables\DealerRebatePoliciesDataBase;
use app\dealer\service\sales\DealerOrderService;
use app\exception\BusinessException;
use app\merchant\service\auth\CurrentUserContext;
use app\service\Money;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use stdClass;
use support\Db;

/** 维护返利政策并按已完成订单的实际核销净额测算。 */
final class DealerRebateService
{
    /** 当前商户可维护的返利政策。 */
    public function policies(): Builder
    {
        return Db::table(DealerRebatePoliciesDataBase::TABLE)->where('tenant_id', CurrentUserContext::tenantId());
    }

    /** 读取当前商户的客户等级，门店同名等级按渠道区分。 */
    public function levels(): Builder
    {
        return Db::table('dealer_price_levels as l')->where('l.tenant_id', CurrentUserContext::tenantId())
            ->leftJoin('sales_stores as s', static function (JoinClause $join): void {
                $join->on('s.id', '=', 'l.store_id')->on('s.tenant_id', '=', 'l.tenant_id');
            })
            ->select(['l.id', 'l.name', 'l.store_id', 's.name as channel_name']);
    }

    /** 保存本商户政策，防止引用其他商户等级。 */
    public function save(array $form): int
    {
        $id = (int)($form['id'] ?? 0);
        $levelId = isset($form['level_id']) ? (int)$form['level_id'] : null;
        if ($levelId !== null && !$this->levels()->where('l.id', $levelId)->exists()) {
            throw new BusinessException('请选择本商户的客户等级');
        }
        $fields = [
            'name' => trim($form['name']),
            'level_id' => $levelId,
            'start_date' => $form['start_date'],
            'end_date' => $form['end_date'],
            'minimum_amount' => $form['minimum_amount'],
            'rate' => $form['rate'],
            'updated_by' => CurrentUserContext::userId(),
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        if ($id === 0) {
            return (int)$this->policies()->insertGetId($fields + ['tenant_id' => CurrentUserContext::tenantId()]);
        }
        $policy = $this->policies()->where('id', $id);
        if (!$policy->exists()) {
            throw new BusinessException('返利政策不存在', 404);
        }
        $policy->update($fields);
        return $id;
    }

    /** 汇总已完成订单的当前实收余额。核销冲正和已完成退款已反映在应收实收金额中。 */
    public function calculation(int $id): array
    {
        $policy = $this->policies()->where('id', $id)->first();
        if ($policy === null) {
            throw new BusinessException('返利政策不存在', 404);
        }
        $tenantId = CurrentUserContext::tenantId();
        $orders = (new DealerOrderService())->merchantOrders()
            ->where('sales_status_code', 'DEALER_COMPLETED')
            ->whereBetween('order_date', [$policy->start_date, $policy->end_date])
            ->select(['id', 'tenant_id', 'customer_id', 'dealer_store_id']);

        $query = Db::table('receivables as r')->where([
            'r.tenant_id' => $tenantId, 'r.source_type' => 'DEALER_SHIPMENT', 'r.currency_code' => 'CNY',
        ])->whereNull('r.deleted_at')
            ->join('dealer_shipments as shipment', static function (JoinClause $join): void {
                $join->on('shipment.id', '=', 'r.source_id')->on('shipment.tenant_id', '=', 'r.tenant_id');
            })
            ->joinSub($orders, 'orders', static function (JoinClause $join): void {
                $join->on('orders.id', '=', 'shipment.order_id')->on('orders.tenant_id', '=', 'r.tenant_id')
                    ->on('orders.customer_id', '=', 'r.customer_id');
            })
            ->join('customers as customer', static function (JoinClause $join): void {
                $join->on('customer.id', '=', 'r.customer_id')->on('customer.tenant_id', '=', 'r.tenant_id');
            })
            ->leftJoin('sales_stores as book', static function (JoinClause $join): void {
                $join->on('book.id', '=', 'r.accounting_store_id')->on('book.tenant_id', '=', 'r.tenant_id');
            });
        if ($policy->level_id !== null) {
            $level = $this->levels()->where('l.id', $policy->level_id)->first();
            if ($level === null) {
                throw new BusinessException('政策的客户等级已删除，请重新选择等级', 409);
            }
            $query->where('orders.dealer_store_id', $level->store_id);
            if ((int)$level->store_id === 0) {
                $query->where('customer.dealer_price_level_id', $level->id);
            } else {
                $query->whereExists(static function (Builder $assignment) use ($level): void {
                    $assignment->from('sales_store_customers')->whereColumn('tenant_id', 'r.tenant_id')
                        ->whereColumn('customer_id', 'r.customer_id')
                        ->where(['store_id' => $level->store_id, 'level_id' => $level->id]);
                });
            }
        }
        $rows = $query->groupBy('r.customer_id', 'r.accounting_store_id', 'customer.name_zh', 'book.name')
            ->orderBy('customer.name_zh')->orderBy('r.customer_id')->orderBy('r.accounting_store_id')
            ->select(['r.customer_id', 'r.accounting_store_id', 'customer.name_zh as customer', 'book.name as book'])
            ->selectRaw('SUM(r.received_amount) AS net_amount')->get();
        $rate = bcdiv((string)$policy->rate, '100', 6);
        return $rows->map(static function (stdClass $row) use ($policy, $rate): array {
            $amount = Money::format($row->net_amount);
            return [
                'customer_id' => $row->customer_id,
                'customer' => $row->customer,
                'accounting_store_id' => $row->accounting_store_id,
                'book' => $row->book ?? '厂家统一账套',
                'net_amount' => $amount,
                'rebate_amount' => Money::cmp($amount, $policy->minimum_amount) >= 0 ? Money::mul($amount, $rate, 2) : '0.00',
            ];
        })->all();
    }
}
