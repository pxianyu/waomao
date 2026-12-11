<?php

declare(strict_types=1);

namespace app\merchant\service\sales;

use app\exception\BusinessException;
use app\service\Money;
use app\merchant\model\PayablePayment;
use app\merchant\model\SalesOrder;
use app\merchant\model\Payable;
use app\merchant\repository\support\TenantScopeFilter;
use app\merchant\service\finance\FinanceVoucherStorage;
use support\Db;
use Webman\Http\UploadFile;

final class SalesOrderPaymentMutationService
{
    public function __construct(
        private readonly SalesOrderPaymentSupport $support = new SalesOrderPaymentSupport(),
        private readonly FinanceVoucherStorage $voucherStorage = new FinanceVoucherStorage()
    ) {
    }

    public function save(array $payload, int $currentUserId, ?UploadFile $file): array
    {
        $data = $this->normalizePayload($payload);

        return Db::connection()->transaction(function () use ($data, $currentUserId, $file): array {
            $order = $this->support->salesOrder($data['sales_order_id']);
            $payable = $this->support->ensurePayable($order);
            $payment = $data['payment_id'] > 0
                ? $this->updatePayment($data, $currentUserId, $file, (int)$payable->id)
                : $this->createPayment($data, $currentUserId, $file, (int)$payable->id);

            $this->syncTotals((int)$payable->id);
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
            $payable = $this->support->ensurePayable($order);
            $query = PayablePayment::queryByPayableId((int)$payable->id)->whereIn('id', $uniqueIds);
            $voucherPaths = (clone $query)->pluck('voucher_image')->all();
            $deleted = (int)$query->delete();

            if ($deleted > 0) {
                $this->syncTotals((int)$payable->id);
                $this->voucherStorage->deleteManagedFiles($voucherPaths);
            }

            return $deleted;
        });
    }

    public function paymentRecord(int $salesOrderId, int $paymentId): PayablePayment
    {
        $payment = PayablePayment::querySalesByOrderId($salesOrderId)
            ->where('pp.id', $paymentId)
            ->first();
        if (!$payment instanceof PayablePayment) {
            throw new BusinessException('付款记录不存在');
        }

        return $payment;
    }

    public function availableAmount(SalesOrder $order, string $currentAmount): string
    {
        $total = $this->support->payableTotalAmount($order);
        $paid = Money::format($order->payable_paid_amount ?? '0');
        $paidExcludingCurrent = Money::sub($paid, $currentAmount);
        if (!Money::gt($paidExcludingCurrent, '0')) {
            $paidExcludingCurrent = '0';
        }

        $availableAmount = Money::sub($total, $paidExcludingCurrent);
        return Money::gt($availableAmount, '0') ? $availableAmount : '0.0000';
    }

    public function deletePayableForOrder(SalesOrder $order): void
    {
        $payable = $this->support->salesPayableByOrderId((int)$order->id);
        if (!$payable instanceof Payable) {
            return;
        }

        if (PayablePayment::queryByPayableId((int)$payable->id)->exists()) {
            throw new BusinessException('销售订单已有付款记录，不能删除，请先删除付款记录');
        }
        if (Money::gt($payable->total_amount ?? '0', '0')) {
            throw new BusinessException('销售订单已有付款计划，不能删除，请先清空付款计划');
        }

        $payable->delete();
    }

    public function savePurchaseCostAmount(int $salesOrderId, string $purchaseCostAmount): void
    {
        if ($salesOrderId <= 0) {
            throw new BusinessException('销售订单不存在');
        }

        $amount = Money::format($purchaseCostAmount);

        Db::connection()->transaction(function () use ($salesOrderId, $amount): void {
            $order = $this->support->salesOrder($salesOrderId);
            $payable = $this->support->salesPayableByOrderId($salesOrderId);
            if (!$payable instanceof Payable && !Money::gt($amount, '0')) {
                return;
            }

            $payable ??= $this->support->ensurePayable($order);
            Payable::queryScoped()->where('id', (int)$payable->id)->update([
                'total_amount' => $amount,
                'updated_at' => Payable::nowString(),
            ]);
            $this->support->syncSalesPayablePaidAmount((int)$payable->id);
        });
    }

    private function normalizePayload(array $payload): array
    {
        $salesOrderId = (int)($payload['sales_order_id'] ?? 0);
        $paymentDate = trim((string)($payload['payment_date'] ?? ''));
        $amount = Money::format($payload['amount'] ?? '0');
        if ($salesOrderId <= 0) {
            throw new BusinessException('销售订单不存在');
        }
        if ($paymentDate === '') {
            throw new BusinessException('付款日期不能为空');
        }
        if (!Money::gt($amount, '0')) {
            throw new BusinessException('付款金额必须大于0');
        }

        return [
            'sales_order_id' => $salesOrderId,
            'payment_id' => (int)($payload['payment_id'] ?? 0),
            'payee_name' => trim((string)($payload['payee_name'] ?? '')),
            'payee_account_name' => trim((string)($payload['payee_account_name'] ?? '')),
            'payee_bank_name' => trim((string)($payload['payee_bank_name'] ?? '')),
            'payee_account_no' => trim((string)($payload['payee_account_no'] ?? '')),
            'settlement_account_id' => max(0, (int)($payload['settlement_account_id'] ?? 0)),
            'payment_date' => $paymentDate,
            'amount' => $amount,
            'payment_type_code' => trim((string)($payload['payment_type_code'] ?? '')),
            'is_paid' => max(0, min(1, (int)($payload['is_paid'] ?? 0))),
            'remark' => trim((string)($payload['remark'] ?? '')),
            'voucher_image' => trim((string)($payload['voucher_image'] ?? '')),
        ];
    }

    private function createPayment(array $data, int $currentUserId, ?UploadFile $file, int $payableId): PayablePayment
    {
        return PayablePayment::query()->create(
            TenantScopeFilter::fill($this->paymentRecordData($data, $currentUserId, $file, true, $payableId))
        );
    }

    private function updatePayment(array $data, int $currentUserId, ?UploadFile $file, int $payableId): PayablePayment
    {
        $payment = $this->paymentRecord($data['sales_order_id'], $data['payment_id']);
        $previousVoucher = (string)($payment->voucher_image ?? '');
        $payment->fill($this->paymentRecordData($data, $currentUserId, $file, false, $payableId));
        $payment->save();
        if ($file !== null && $previousVoucher !== '') {
            $this->voucherStorage->deleteManagedFiles([$previousVoucher]);
        }

        return $payment->refresh();
    }

    private function paymentRecordData(array $data, int $currentUserId, ?UploadFile $file, bool $creating, int $payableId): array
    {
        $now = PayablePayment::nowString();
        $payload = [
            'payable_id' => $payableId,
            'payee_name' => $data['payee_name'] !== '' ? $data['payee_name'] : null,
            'payee_account_name' => $data['payee_account_name'] !== '' ? $data['payee_account_name'] : null,
            'payee_bank_name' => $data['payee_bank_name'] !== '' ? $data['payee_bank_name'] : null,
            'payee_account_no' => $data['payee_account_no'] !== '' ? $data['payee_account_no'] : null,
            'settlement_account_id' => $data['settlement_account_id'] > 0 ? $data['settlement_account_id'] : null,
            'payment_type_code' => $data['payment_type_code'] !== '' ? $data['payment_type_code'] : null,
            'amount' => $data['amount'],
            'payment_date' => $data['payment_date'],
            'exchange_rate' => 1,
            'is_paid' => $data['is_paid'],
            'remark' => $data['remark'] !== '' ? $data['remark'] : null,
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

    private function syncTotals(int $payableId): void
    {
        $this->support->syncSalesPayablePaidAmount($payableId);
    }

    private function resolveVoucherImage(string $currentPath, ?UploadFile $file): ?string
    {
        if ($file === null) {
            return $currentPath === '' ? null : $currentPath;
        }

        return $this->voucherStorage->storePayable($file);
    }
}
