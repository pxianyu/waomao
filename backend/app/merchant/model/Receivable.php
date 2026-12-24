<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\exception\BusinessException;
use app\model\BaseModel;
use app\service\Money;
use Illuminate\Database\Eloquent\Builder;
use app\merchant\support\TenantScope;

class Receivable extends BaseModel
{
    protected $table = 'receivables';

    public static function lockReplenishment(int $shipmentId): self
    {
        $bill = self::queryScoped()->where([
            'source_type' => 'STORE_REPLENISHMENT', 'source_id' => $shipmentId, 'accounting_store_id' => 0,
        ])->whereNull('deleted_at')->lockForUpdate()->first();
        if (!$bill instanceof self) {
            throw new BusinessException('原供货应收不存在', 409);
        }
        return $bill;
    }

    public function creditReplenishment(string $amount, ?array $refund, int $operatorId, bool $short): void
    {
        $total = Money::sub($this->getAttribute('total_amount'), $amount);
        if ($this->getAttribute('source_type') !== 'STORE_REPLENISHMENT' || Money::gt('0', $total)) {
            throw new BusinessException('冲减金额超过原补货应收', 409);
        }
        $received = $this->getAttribute('received_amount');
        $excess = Money::sub($received, $total);
        $returned = $refund['amount'] ?? '0';
        if (Money::gt($returned, $received)) {
            throw new BusinessException('退款超过原补货实收', 409);
        }
        if (Money::gt($excess, $returned) || ($short && $refund !== null && Money::cmp($excess, $returned) !== 0)) {
            throw new BusinessException(Money::gt($excess, '0')
                ? '请登记双方已确认的差额退款 ¥' . $excess : '本次短收只冲减未清余额，无需登记退款', 409);
        }
        if ($refund !== null) {
            ReceivablePayment::query()->insert([
                'tenant_id' => $this->getAttribute('tenant_id'), 'receivable_id' => $this->getKey(), 'receipt_type_code' => 'RETURN',
                'amount' => Money::sub('0', $returned), 'payment_date' => $refund['date'], 'remark' => $refund['reference'],
                'created_by' => $operatorId, 'created_at' => self::nowString(),
            ]);
        }
        $received = Money::sub($received, $returned);
        $this->update([
            'total_amount' => $total, 'received_amount' => $received,
            'status' => Money::cmp($total, $received) === 0 ? 'RECEIVED' : (Money::gt($received, '0') ? 'PARTIAL' : 'UNRECEIVED'),
        ]);
    }

    public static function queryScoped(?string $alias = null): Builder
    {
        $query = static::query();
        if ($alias !== null && $alias !== '') {
            $query->from('receivables as ' . $alias);
            TenantScope::apply($query, $alias . '.tenant_id');
            return $query->where($alias . '.source_type', '<>', 'DEALER_SHIPMENT');
        }

        TenantScope::apply($query);
        return $query->where('source_type', '<>', 'DEALER_SHIPMENT');
    }
}
