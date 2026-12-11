<?php

declare(strict_types=1);

namespace app\merchant\repository\finance;

use app\exception\BusinessException;
use app\service\Money;
use Carbon\Carbon;
use app\merchant\model\PayablePayment;
use app\merchant\model\SalesOrder;
use app\merchant\repository\support\DataScopeFilter;
use Illuminate\Database\Eloquent\Builder;
use app\merchant\model\Payable;
use app\merchant\model\Receivable;
use app\merchant\model\ReceivablePayment;
use app\merchant\service\finance\FinancePayableSyncService;
use app\merchant\repository\support\TenantScopeFilter;
use support\Db;

class FinanceRepository
{
    public function createReceipt(int $receivableId, string $amount, int $userId, ?array $allowedUserIds = null, string $sourceType = ''): array
    {
        return Db::connection()->transaction(function () use ($receivableId, $amount, $userId, $allowedUserIds, $sourceType): array {
            $amount = Money::format($amount);
            $receivable = $this->lockReceivable($receivableId, $allowedUserIds, $sourceType);
            $newReceivedAmount = Money::add($receivable['received_amount'] ?? '0', $amount);
            $this->assertNotExceed($newReceivedAmount, $receivable['total_amount'] ?? '0', '收款金额超过应收余额');
            $now = ReceivablePayment::nowString();
            $status = $this->receivableStatus($newReceivedAmount, $receivable['total_amount'] ?? '0');

            $receipt = ReceivablePayment::query()->create(TenantScopeFilter::fill([
                'receivable_id' => $receivableId,
                'amount' => $amount,
                'payment_date' => date('Y-m-d'),
                'exchange_rate' => 1,
            'created_by' => $userId,
            'created_at' => $now,
            'updated_at' => $now,
        ]));

            Receivable::queryScoped()->where('id', $receivableId)->update([
                'received_amount' => $newReceivedAmount,
                'status' => $status,
                'updated_at' => $now,
            ]);
            $this->syncReceivableSource($receivable, $status, $now);

            return $receipt->toArray();
        });
    }

    public function createPayment(int $payableId, string $amount, int $userId, ?array $allowedUserIds = null, string $sourceType = ''): array
    {
        return Db::connection()->transaction(function () use ($payableId, $amount, $userId, $allowedUserIds, $sourceType): array {
            $amount = Money::format($amount);
            $payable = $this->lockPayable($payableId, $allowedUserIds, $sourceType);
            $newPaidAmount = Money::add($payable['paid_amount'] ?? '0', $amount);
            $this->assertNotExceed($newPaidAmount, $payable['total_amount'] ?? '0', '付款金额超过应付余额');
            $now = PayablePayment::nowString();
            $status = (new FinancePayableSyncService())->payableStatus($newPaidAmount, $payable['total_amount'] ?? '0');

            $payment = PayablePayment::query()->create(TenantScopeFilter::fill([
                'payable_id' => $payableId,
                'amount' => $amount,
                'payment_date' => date('Y-m-d'),
                'exchange_rate' => 1,
            'created_by' => $userId,
            'created_at' => $now,
            'updated_at' => $now,
        ]));

            Payable::queryScoped()->where('id', $payableId)->update([
                'paid_amount' => $newPaidAmount,
                'status' => $status,
                'updated_at' => $now,
            ]);
            (new FinancePayableSyncService())->syncSource($payable, $newPaidAmount, $status, $now);

            return $payment->toArray();
        });
    }

    public function createSalesPayment(int $payableId, string $amount, int $userId, ?array $allowedUserIds = null): array
    {
        return Db::connection()->transaction(function () use ($payableId, $amount, $userId, $allowedUserIds): array {
            $amount = Money::format($amount);
            $payable = $this->lockPayable($payableId, $allowedUserIds, 'SALES');
            $paymentRows = PayablePayment::queryByPayableId($payableId)
                ->where(function (Builder $builder): void {
                    $builder->whereNull('is_paid')->orWhere('is_paid', '<>', 1);
                })
                ->lockForUpdate()
                ->get();
            $pendingAmount = '0.0000';
            foreach ($paymentRows as $paymentRow) {
                $pendingAmount = Money::add($pendingAmount, $paymentRow->amount ?? '0');
            }
            $this->assertNotExceed($amount, $pendingAmount, '付款金额超过销售应付余额');
            if (!Money::gt($pendingAmount, '0')) {
                throw new BusinessException('没有可付款记录');
            }

            $remainingAmount = $amount;
            $paidIds = [];
            $now = PayablePayment::nowString();
            $paymentDate = Carbon::today()->toDateString();

            foreach ($paymentRows as $paymentRow) {
                if (!Money::gt($remainingAmount, '0')) {
                    break;
                }

                $rowAmount = Money::format($paymentRow->amount ?? '0');
                if (!Money::gt($rowAmount, '0')) {
                    continue;
                }

                if (Money::cmp($remainingAmount, $rowAmount) >= 0) {
                    $paymentRow->fill([
                        'is_paid' => 1,
                        'payment_date' => $paymentDate,
                        'updated_by' => $userId,
                        'updated_at' => $now,
                    ]);
                    $paymentRow->save();
                    $paidIds[] = (int)$paymentRow->id;
                    $remainingAmount = Money::sub($remainingAmount, $rowAmount);
                    continue;
                }

                $paidRows = PayablePayment::query()->create(TenantScopeFilter::fill([
                    'payable_id' => $payableId,
                    'payee_name' => $paymentRow->payee_name,
                    'payee_account_name' => $paymentRow->payee_account_name,
                    'payee_bank_name' => $paymentRow->payee_bank_name,
                    'payee_account_no' => $paymentRow->payee_account_no,
                    'settlement_account_id' => $paymentRow->settlement_account_id,
                    'payment_type_code' => $paymentRow->payment_type_code,
                    'amount' => $remainingAmount,
                    'payment_date' => $paymentDate,
                    'exchange_rate' => $paymentRow->exchange_rate ?: 1,
                    'is_paid' => 1,
                    'remark' => $paymentRow->remark,
                    'voucher_image' => $paymentRow->voucher_image,
                    'created_by' => $userId,
                    'updated_by' => $userId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]));

                $paymentRow->fill([
                    'amount' => Money::sub($rowAmount, $remainingAmount),
                    'updated_by' => $userId,
                    'updated_at' => $now,
                ]);
                $paymentRow->save();
                $paidIds[] = (int)$paidRows->id;
                $remainingAmount = 0;
            }

            (new FinancePayableSyncService())->syncTotals([
                'payable_id' => $payableId,
                'source_type' => 'SALES',
                'source_id' => (int)($payable['source_id'] ?? 0),
                'total_amount' => $payable['total_amount'] ?? '0',
            ]);

            return [
                'payable_id' => $payableId,
                'paid_amount' => $amount,
                'payment_ids' => $paidIds,
            ];
        });
    }

    public function deletePayablePayments(array $ids, ?array $allowedUserIds = null, string $sourceType = ''): int
    {
        $idList = $this->paymentIds($ids);

        return Db::connection()->transaction(function () use ($idList, $allowedUserIds, $sourceType): int {
            $normalizedSourceType = strtoupper($sourceType);
            $salesRowsToRestore = $normalizedSourceType === 'SALES'
                ? $this->salesPayableRowsToRestore($idList, $allowedUserIds)
                : [];
            $payableQuery = PayablePayment::query()
                ->from('payable_payments as pp')
                ->join('payables as p', 'p.id', '=', 'pp.payable_id')
                ->where('p.source_type', '<>', 'STORE_REPLENISHMENT')
                ->when($sourceType !== '', function ($query) use ($sourceType): void {
                    $query->where('p.source_type', strtoupper($sourceType));
                })
                ->when($allowedUserIds !== null, function ($query) use ($allowedUserIds): void {
                    DataScopeFilter::apply($query, $allowedUserIds, 'p.owner_user_id');
                })
                ->whereIn('pp.id', $idList);
            TenantScopeFilter::apply($payableQuery, 'pp.tenant_id');
            TenantScopeFilter::apply($payableQuery, 'p.tenant_id');
            $payables = $payableQuery
                ->get(['p.id as payable_id', 'p.source_type', 'p.source_id', 'p.total_amount'])
                ->map(static fn ($row): array => [
                    'payable_id' => (int)$row->payable_id,
                    'source_type' => strtoupper((string)$row->source_type),
                    'source_id' => (int)$row->source_id,
                    'total_amount' => Money::format($row->total_amount ?? '0'),
                ])
                ->keyBy('payable_id')
                ->all();

            if ($payables === []) {
                return 0;
            }

            $payableIds = array_keys($payables);
            $count = (int)PayablePayment::query()
                ->whereIn('id', $idList)
                ->whereIn('payable_id', $payableIds)
                ->delete();

            if ($salesRowsToRestore !== []) {
                $this->restoreSalesPendingPayableRows($salesRowsToRestore);
            }

            foreach ($payables as $payable) {
                (new FinancePayableSyncService())->syncTotals($payable);
            }

            return $count;
        });
    }

    private function salesPayableRowsToRestore(array $idList, ?array $allowedUserIds): array
    {
            $query = PayablePayment::query()
            ->from('payable_payments as pp')
            ->join('payables as p', 'p.id', '=', 'pp.payable_id')
            ->where('p.source_type', 'SALES')
            ->where('pp.is_paid', 1)
            ->whereIn('pp.id', $idList);
        TenantScopeFilter::apply($query, 'pp.tenant_id');
        TenantScopeFilter::apply($query, 'p.tenant_id');
        if ($allowedUserIds !== null) {
            DataScopeFilter::apply($query, $allowedUserIds, 'p.owner_user_id');
        }

        return $query->lockForUpdate()->get([
            'pp.id',
            'pp.payable_id',
            'pp.payee_name',
            'pp.payee_account_name',
            'pp.payee_bank_name',
            'pp.payee_account_no',
            'pp.settlement_account_id',
            'pp.payment_type_code',
            'pp.amount',
            'pp.payment_date',
            'pp.exchange_rate',
            'pp.remark',
            'pp.voucher_image',
            'pp.created_by',
            'pp.updated_by',
        ])->map(static fn ($row): array => [
            'id' => (int)$row->id,
            'payable_id' => (int)$row->payable_id,
            'payee_name' => (string)($row->payee_name ?? ''),
            'payee_account_name' => (string)($row->payee_account_name ?? ''),
            'payee_bank_name' => (string)($row->payee_bank_name ?? ''),
            'payee_account_no' => (string)($row->payee_account_no ?? ''),
            'settlement_account_id' => $row->settlement_account_id === null ? null : (int)$row->settlement_account_id,
            'payment_type_code' => (string)($row->payment_type_code ?? ''),
            'amount' => Money::format($row->amount ?? '0'),
            'payment_date' => (string)($row->payment_date ?? ''),
            'remark' => (string)($row->remark ?? ''),
            'voucher_image' => (string)($row->voucher_image ?? ''),
            'exchange_rate' => Money::format($row->exchange_rate ?: '1', 6),
            'created_by' => $row->created_by === null ? null : (int)$row->created_by,
            'updated_by' => $row->updated_by === null ? null : (int)$row->updated_by,
        ])->all();
    }

    private function restoreSalesPendingPayableRows(array $rows): void
    {
        $now = PayablePayment::nowString();
        foreach ($rows as $row) {
            if (!Money::gt($row['amount'] ?? '0', '0')) {
                continue;
            }

            $pending = PayablePayment::queryByPayableId((int)$row['payable_id'])
                ->where(function (Builder $builder): void {
                    $builder->whereNull('is_paid')->orWhere('is_paid', '<>', 1);
                })
                ->where(function (Builder $builder) use ($row): void {
                    $this->whereNullableValue($builder, 'payee_name', $row['payee_name']);
                    $this->whereNullableValue($builder, 'payee_account_name', $row['payee_account_name']);
                    $this->whereNullableValue($builder, 'payee_bank_name', $row['payee_bank_name']);
                    $this->whereNullableValue($builder, 'payee_account_no', $row['payee_account_no']);
                    $this->whereNullableValue($builder, 'payment_type_code', $row['payment_type_code']);
                    $this->whereNullableValue($builder, 'remark', $row['remark']);
                    $this->whereNullableValue($builder, 'voucher_image', $row['voucher_image']);
                })
                ->when($row['settlement_account_id'] === null, static function ($query): void {
                    $query->whereNull('settlement_account_id');
                }, static function ($query) use ($row): void {
                    $query->where('settlement_account_id', $row['settlement_account_id']);
                })
                ->lockForUpdate()
                ->first();

            if ($pending instanceof PayablePayment) {
                $pending->fill([
                    'amount' => Money::add($pending->amount ?? '0', $row['amount'] ?? '0'),
                    'updated_at' => $now,
                ])->save();
                continue;
            }

            PayablePayment::query()->create(TenantScopeFilter::fill([
                'payable_id' => (int)$row['payable_id'],
                'payee_name' => $row['payee_name'],
                'payee_account_name' => $row['payee_account_name'],
                'payee_bank_name' => $row['payee_bank_name'],
                'payee_account_no' => $row['payee_account_no'],
                'settlement_account_id' => $row['settlement_account_id'],
                'payment_type_code' => $row['payment_type_code'],
                'amount' => Money::format($row['amount'] ?? '0'),
                'payment_date' => $row['payment_date'] ?: Carbon::today()->toDateString(),
                'exchange_rate' => Money::format($row['exchange_rate'] ?? '1', 6),
                'is_paid' => 0,
                'remark' => $row['remark'],
                'voucher_image' => $row['voucher_image'],
                'created_by' => $row['created_by'],
                'updated_by' => $row['updated_by'],
                'created_at' => $now,
                'updated_at' => $now,
            ]));
        }
    }

    private function whereNullableValue(Builder $builder, string $column, string $value): void
    {
        if ($value === '') {
            $builder->where(function (Builder $nested) use ($column): void {
                $nested->whereNull($column)->orWhere($column, '');
            });
            return;
        }

        $builder->where($column, $value);
    }

    public function deleteReceivablePayments(array $ids, ?array $allowedUserIds = null, string $sourceType = ''): int
    {
        $idList = $this->paymentIds($ids);

        return Db::connection()->transaction(function () use ($idList, $allowedUserIds, $sourceType): int {
            $receivableQuery = ReceivablePayment::query()
                ->from('receivable_payments as rp')
                ->join('receivables as r', 'r.id', '=', 'rp.receivable_id')
                ->where('r.source_type', '<>', 'STORE_REPLENISHMENT')
                ->when($sourceType !== '', function ($query) use ($sourceType): void {
                    $query->where('r.source_type', strtoupper($sourceType));
                })
                ->when($allowedUserIds !== null, function ($query) use ($allowedUserIds): void {
                    DataScopeFilter::apply($query, $allowedUserIds, 'r.owner_user_id');
                })
                ->whereIn('rp.id', $idList);
            TenantScopeFilter::apply($receivableQuery, 'rp.tenant_id');
            TenantScopeFilter::apply($receivableQuery, 'r.tenant_id');
            $receivables = $receivableQuery
                ->get(['r.id as receivable_id', 'r.source_type', 'r.source_id', 'r.total_amount'])
                ->map(static fn ($row): array => [
                    'receivable_id' => (int)$row->receivable_id,
                    'source_type' => strtoupper((string)$row->source_type),
                    'source_id' => (int)$row->source_id,
                    'total_amount' => Money::format($row->total_amount ?? '0'),
                ])
                ->keyBy('receivable_id')
                ->all();

            if ($receivables === []) {
                return 0;
            }

            $receivableIds = array_keys($receivables);
            $count = (int)ReceivablePayment::query()
                ->whereIn('id', $idList)
                ->whereIn('receivable_id', $receivableIds)
                ->delete();

            foreach ($receivables as $receivable) {
                $this->syncReceivableTotals($receivable);
            }

            return $count;
        });
    }

    private function lockReceivable(int $receivableId, ?array $allowedUserIds, string $sourceType = ''): array
    {
        $query = Receivable::queryScoped()->where('id', $receivableId);
        if ($sourceType !== '') {
            $query->where('source_type', strtoupper($sourceType));
        }
        DataScopeFilter::apply($query, $allowedUserIds, 'owner_user_id');
        $model = $query->lockForUpdate()->first();
        if ($model === null) {
            throw new BusinessException('应收记录不存在或无权限');
        }
        if ($model->source_type === 'STORE_REPLENISHMENT') {
            throw new BusinessException('请在独立门店补货单处理这笔应收');
        }
        return $model->toArray();
    }

    private function lockPayable(int $payableId, ?array $allowedUserIds, string $sourceType = ''): array
    {
        $query = Payable::queryScoped()->where('id', $payableId);
        if ($sourceType !== '') {
            $query->where('source_type', strtoupper($sourceType));
        }
        DataScopeFilter::apply($query, $allowedUserIds, 'owner_user_id');
        $model = $query->lockForUpdate()->first();
        if ($model === null) {
            throw new BusinessException('应付记录不存在或无权限');
        }
        if ($model->source_type === 'STORE_REPLENISHMENT') {
            throw new BusinessException('请在独立门店补货单处理这笔应付');
        }
        return $model->toArray();
    }

    private function receivableStatus(string $actual, string $total): string
    {
        if (Money::cmp($actual, '0') <= 0) {
            return 'UNRECEIVED';
        }
        if (Money::cmp($actual, $total) >= 0) {
            return 'RECEIVED';
        }
        return 'PARTIAL';
    }

    private function paymentIds(array $ids): array
    {
        $idList = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        if ($idList === []) {
            throw new BusinessException('请先勾选记录');
        }

        return $idList;
    }

    private function syncReceivableTotals(array $receivable): void
    {
        $receivableId = (int)($receivable['receivable_id'] ?? 0);
        if ($receivableId <= 0) {
            return;
        }

        $receivedAmount = Money::format(ReceivablePayment::queryByReceivableId($receivableId)->sum('amount'));
        $totalAmount = Money::format($receivable['total_amount'] ?? '0');
        $status = $this->receivableStatus($receivedAmount, $totalAmount);
        $now = Receivable::nowString();

        Receivable::queryScoped()->where('id', $receivableId)->update([
            'received_amount' => $receivedAmount,
            'status' => $status,
            'updated_at' => $now,
        ]);

        $this->syncReceivableSource($receivable, $status, $now);
    }

    private function syncReceivableSource(array $receivable, string $status, string $now): void
    {
        if (strtoupper((string)($receivable['source_type'] ?? '')) !== 'SALES') {
            return;
        }

        $sourceId = (int)($receivable['source_id'] ?? 0);
        if ($sourceId <= 0) {
            return;
        }

        SalesOrder::queryNotDeleted()->where('id', $sourceId)->update([
            'receipt_status' => $status,
            'updated_at' => $now,
        ]);
    }

    private function assertNotExceed(string $actual, string $total, string $message): void
    {
        if (Money::gt($actual, $total)) {
            throw new BusinessException($message);
        }
    }

}
