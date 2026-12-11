<?php

declare(strict_types=1);

namespace app\merchant\service\sales;

use app\exception\BusinessException;
use app\service\Money;
use app\merchant\model\SalesOrder;
use app\merchant\model\Receivable;
use app\merchant\model\ReceivablePayment;
use app\merchant\repository\support\TenantScopeFilter;
use app\merchant\service\finance\FinanceVoucherStorage;
use app\merchant\support\TenantScope;
use support\Db;
use Webman\Http\UploadFile;

final class SalesOrderReceiptMutationService
{
    public function __construct(
        private readonly SalesOrderReceiptSupport $support = new SalesOrderReceiptSupport(),
        private readonly FinanceVoucherStorage $voucherStorage = new FinanceVoucherStorage()
    ) {
    }

    public function save(array $payload, int $currentUserId, ?UploadFile $file): array
    {
        $data = $this->normalizePayload($payload);

        return Db::connection()->transaction(function () use ($data, $currentUserId, $file): array {
            $order = $this->support->salesOrder($data['sales_order_id']);
            $receivable = $this->support->ensureReceivable($order);
            $payment = $data['payment_id'] > 0
                ? $this->updateReceipt($data, $currentUserId, $file, (int)$receivable->id)
                : $this->createReceipt($data, $currentUserId, $file, (int)$receivable->id);

            $this->syncTotals($order, (int)$receivable->id);
            return ['id' => (int)$payment->id];
        });
    }

    public function delete(int $salesOrderId, array $ids): int
    {
        $uniqueIds = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        if ($salesOrderId <= 0 || $uniqueIds === []) {
            return 0;
        }

        return Db::connection()->transaction(function () use ($salesOrderId, $uniqueIds): int {
            $order = $this->support->salesOrder($salesOrderId);
            $receivable = $this->support->ensureReceivable($order);
            $query = ReceivablePayment::queryByReceivableId((int)$receivable->id)->whereIn('id', $uniqueIds);
            $voucherPaths = (clone $query)->pluck('voucher_image')->all();
            $deleted = (int)$query->delete();

            if ($deleted > 0) {
                $this->syncTotals($order, (int)$receivable->id);
                $this->voucherStorage->deleteManagedFiles($voucherPaths);
            }

            return $deleted;
        });
    }

    public function paymentRecord(int $salesOrderId, int $paymentId): ReceivablePayment
    {
        $query = ReceivablePayment::query()
            ->from('receivable_payments as rp')
            ->join('receivables as r', 'r.id', '=', 'rp.receivable_id')
            ->where('r.source_type', 'SALES')
            ->where('r.source_id', $salesOrderId)
            ->where('rp.id', $paymentId)
            ->select('rp.*');
        TenantScope::apply($query, 'rp.tenant_id');
        $payment = $query
            ->first();
        if (!$payment instanceof ReceivablePayment) {
            throw new BusinessException('收款记录不存在');
        }

        return $payment;
    }

    public function availableAmount(SalesOrder $order, string $currentAmount): string
    {
        $total = $this->support->orderTotalAmount($order);
        $received = Money::format($order->receivable_received_amount ?? '0');
        $current = Money::format($currentAmount);
        $effectiveReceived = Money::sub($received, $current);
        if (!Money::gt($effectiveReceived, '0')) {
            $effectiveReceived = '0.0000';
        }
        $available = Money::sub($total, $effectiveReceived);
        return Money::gt($available, '0') ? $available : '0.0000';
    }

    public function updateReceiptStatus(int $salesOrderId, string $status): void
    {
        $normalizedStatus = $this->normalizeReceiptStatus($status);
        $order = $this->support->salesOrder($salesOrderId);
        $receivable = $this->support->ensureReceivable($order);
        $now = Receivable::nowString();

        Receivable::queryScoped()->where('id', (int)$receivable->id)->update([
            'status' => $normalizedStatus,
            'updated_at' => $now,
        ]);
        SalesOrder::queryNotDeleted()->where('id', (int)$order->id)->update([
            'receipt_status' => $normalizedStatus,
            'updated_at' => $now,
        ]);
    }

    private function normalizePayload(array $payload): array
    {
        $salesOrderId = (int)($payload['sales_order_id'] ?? 0);
        $paymentDate = trim((string)($payload['payment_date'] ?? ''));
        $amount = Money::format($payload['amount'] ?? '0');
        $exchangeRate = Money::format($payload['exchange_rate'] ?? '0', 6);
        if ($salesOrderId <= 0) {
            throw new BusinessException('销售订单不存在');
        }
        if ($paymentDate === '') {
            throw new BusinessException('收款日期不能为空');
        }
        if (!Money::gt($amount, '0')) {
            throw new BusinessException('收款金额必须大于0');
        }
        if (!Money::gt($exchangeRate, '0', 6)) {
            throw new BusinessException('当前汇率必须大于0');
        }

        return [
            'sales_order_id' => $salesOrderId,
            'payment_id' => (int)($payload['payment_id'] ?? 0),
            'settlement_account_id' => (int)($payload['settlement_account_id'] ?? 0),
            'receipt_type_code' => trim((string)($payload['receipt_type_code'] ?? '')),
            'payment_date' => $paymentDate,
            'amount' => $amount,
            'exchange_rate' => $exchangeRate,
            'remark' => trim((string)($payload['remark'] ?? '')),
            'voucher_image' => trim((string)($payload['voucher_image'] ?? '')),
        ];
    }

    private function createReceipt(array $data, int $currentUserId, ?UploadFile $file, int $receivableId): ReceivablePayment
    {
        return ReceivablePayment::query()->create(
            TenantScopeFilter::fill($this->receiptRecordData($data, $currentUserId, $file, true, $receivableId))
        );
    }

    public function updateTaxRebateAmount(int $salesOrderId, string $amount): string
    {
        $normalizedAmount = Money::format($amount);
        if (Money::cmp($normalizedAmount, '0') < 0) {
            throw new BusinessException('退税金额不能小于0');
        }

        $order = $this->support->salesOrder($salesOrderId);
        SalesOrder::queryNotDeleted()->where('id', (int)$order->id)->update([
            'tax_rebate_amount' => $normalizedAmount,
            'updated_at' => Receivable::nowString(),
        ]);

        return $normalizedAmount;
    }

    private function updateReceipt(array $data, int $currentUserId, ?UploadFile $file, int $receivableId): ReceivablePayment
    {
        $payment = $this->paymentRecord($data['sales_order_id'], $data['payment_id']);
        $previousVoucher = (string)($payment->voucher_image ?? '');
        $payment->fill($this->receiptRecordData($data, $currentUserId, $file, false, $receivableId));
        $payment->save();
        if ($file !== null && $previousVoucher !== '') {
            $this->voucherStorage->deleteManagedFiles([$previousVoucher]);
        }

        return $payment->refresh();
    }

    private function receiptRecordData(array $data, int $currentUserId, ?UploadFile $file, bool $creating, int $receivableId): array
    {
        $now = ReceivablePayment::nowString();
        $payload = [
            'receivable_id' => $receivableId,
            'settlement_account_id' => $data['settlement_account_id'] > 0 ? $data['settlement_account_id'] : null,
            'receipt_type_code' => $data['receipt_type_code'] === '' ? null : $data['receipt_type_code'],
            'payment_date' => $data['payment_date'],
            'amount' => $data['amount'],
            'exchange_rate' => $data['exchange_rate'],
            'remark' => $data['remark'] === '' ? null : $data['remark'],
            'voucher_image' => $this->resolveVoucherImage($data['voucher_image'], $file),
            'updated_by' => $currentUserId,
            'updated_at' => $now,
        ];
        if ($creating) {
            $payload['created_by'] = $currentUserId;
            $payload['created_at'] = $now;
        }

        return $payload;
    }

    private function syncTotals(SalesOrder $order, int $receivableId): void
    {
        $receivedAmount = Money::format(
            ReceivablePayment::queryByReceivableId($receivableId)
                ->where(static function ($query): void {
                    $query->whereNull('receipt_type_code')
                        ->orWhereNotIn('receipt_type_code', ['REBATE', 'REFUND_TAX']);
                })
                ->sum('amount')
        );
        $totalAmount = $this->support->orderTotalAmount($order);
        $status = $this->support->receivableStatus($receivedAmount, $totalAmount);
        $now = Receivable::nowString();

        Receivable::queryScoped()->where('id', $receivableId)->update([
            'total_amount' => $totalAmount,
            'received_amount' => $receivedAmount,
            'status' => $status,
            'updated_at' => $now,
        ]);
        SalesOrder::queryNotDeleted()->where('id', (int)$order->id)->update([
            'receipt_status' => $status,
            'updated_at' => $now,
        ]);
    }

    private function resolveVoucherImage(string $currentPath, ?UploadFile $file): ?string
    {
        if ($file === null) {
            return $currentPath === '' ? null : $currentPath;
        }

        return $this->voucherStorage->storeReceivable($file);
    }

    private function normalizeReceiptStatus(string $status): string
    {
        $normalized = strtoupper(trim($status));
        if (!in_array($normalized, ['UNRECEIVED', 'PARTIAL', 'RECEIVED'], true)) {
            throw new BusinessException('收款状态无效');
        }
        return $normalized;
    }
}
