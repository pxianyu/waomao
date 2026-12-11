<?php

declare(strict_types=1);

namespace app\merchant\service\procurement;

use app\exception\BusinessException;
use app\service\Money;
use app\merchant\model\Payable;
use app\merchant\model\PayablePayment;
use app\merchant\model\PurchaseOrder;
use app\merchant\model\SalesOrder;
use app\merchant\model\SettlementAccount;
use app\merchant\repository\support\TenantScopeFilter;
use app\merchant\service\finance\FinanceVoucherStorage;
use support\Db;
use Webman\Http\UploadFile;

final class ProcurementOrderPaymentService
{
    public function __construct(private readonly FinanceVoucherStorage $voucherStorage = new FinanceVoucherStorage())
    {
    }

    public function resolvePurchaseOrderId(int $purchaseOrderId, int $payableId = 0): int
    {
        if ($purchaseOrderId > 0) {
            return $purchaseOrderId;
        }

        $payable = $payableId > 0
            ? Payable::queryScoped()->where('id', $payableId)->first(['source_type', 'source_id'])
            : null;
        if (!$payable instanceof Payable || strtoupper((string)$payable->source_type) !== 'PURCHASE') {
            throw new BusinessException('采购订单不存在');
        }

        $resolvedId = (int)($payable->source_id ?? 0);
        if ($resolvedId <= 0) {
            throw new BusinessException('采购订单不存在');
        }

        return $resolvedId;
    }

    public function listPayload(int $purchaseOrderId): array
    {
        $order = $this->purchaseOrder($purchaseOrderId);
        $payable = $this->ensurePayable($order);
        $rows = PayablePayment::queryLegacyByPurchaseOrderId($purchaseOrderId)->get()->toArray();
        $paidAmount = $this->sumAmount($rows);
        $rowBuilder = new ProcurementOrderPaymentRowBuilder();

        return [
            'purchase_order_id' => $purchaseOrderId,
            'purchase_no' => (string)$order->purchase_no,
            'total_amount' => Money::format($order->total_amount ?? '0', 2),
            'payment_status' => match (strtoupper(trim((string)($payable->status ?? 'UNPAID')))) {
                'PAID' => '全部付款',
                'PARTIAL' => '部分付款',
                default => '未付款',
            },
            'payment_status_options' => [
                ['value' => '未付款', 'label' => '未付款'],
                ['value' => '部分付款', 'label' => '部分付款'],
                ['value' => '全部付款', 'label' => '全部付款'],
            ],
            'sum_amount' => Money::format($paidAmount, 2),
            'rows' => $rowBuilder->listRows($rows),
        ];
    }

    public function formPayload(int $purchaseOrderId, int $paymentId = 0): array
    {
        $order = $this->purchaseOrder($purchaseOrderId);
        $payment = $paymentId > 0 ? $this->paymentRecord($purchaseOrderId, $paymentId)->toArray() : [];
        $currentAmount = Money::format($payment['amount'] ?? '0');
        $paidAmount = $this->sumAmount(PayablePayment::queryByPayableId((int)$this->ensurePayable($order)->id)->get()->toArray());
        $accounts = SettlementAccount::queryEnabled()
            ->get(['id', 'account_name', 'bank_name', 'account_no', 'ext'])
            ->all();
        $settlementAccounts = [];
        $defaultSettlementAccountId = 0;
        foreach ($accounts as $account) {
            $label = trim((string)$account->account_name . ' / ' . (string)($account->bank_name ?? '') . ' / ' . (string)$account->account_no);
            $settlementAccounts[] = [
                'value' => (int)$account->id,
                'label' => $label,
            ];

            $ext = json_decode((string)($account->ext ?? ''), true);
            if (
                $defaultSettlementAccountId <= 0
                && is_array($ext)
                && trim((string)($ext['moren_flg'] ?? '')) === '是'
            ) {
                $defaultSettlementAccountId = (int)$account->id;
            }
        }

        if ($defaultSettlementAccountId <= 0) {
            foreach ($settlementAccounts as $option) {
                $label = (string)$option['label'];
                if ($label !== '' && $label !== '/' && $label !== '/ /') {
                    $defaultSettlementAccountId = (int)$option['value'];
                    break;
                }
            }
        }

        $fallbackSettlementAccountId = $defaultSettlementAccountId ?: (int)($accounts[0]->id ?? 0);
        $settlementAccountId = (int)($payment['settlement_account_id'] ?? $fallbackSettlementAccountId);
        $remainingAmount = Money::sub(
            Money::add($order->total_amount ?? '0', $currentAmount),
            $paidAmount
        );
        if (!Money::gt($remainingAmount, '0')) {
            $remainingAmount = '0.0000';
        }

        return [
            'purchase_order_id' => $purchaseOrderId,
            'payment_id' => $paymentId,
            'purchase_no' => (string)$order->purchase_no,
            'remaining_amount' => PurchaseOrder::formatMoney($remainingAmount),
            'payee_name' => trim((string)($payment['payee_name'] ?? '')) ?: (string)($order->supplier_name ?? ''),
            'payee_account_name' => trim((string)($payment['payee_account_name'] ?? '')) ?: (string)($order->supplier_name ?? ''),
            'payee_bank_name' => trim((string)($payment['payee_bank_name'] ?? '')) ?: (string)($order->bank_name ?? ''),
            'payee_account_no' => trim((string)($payment['payee_account_no'] ?? '')) ?: (string)($order->bank_account ?? ''),
            'settlement_account_id' => $settlementAccountId,
            'payment_date' => (string)($payment['payment_date'] ?? date('Y-m-d')),
            'amount' => Money::gt($currentAmount, '0') ? PurchaseOrder::formatMoney($currentAmount) : '0',
            'payment_type_code' => (string)($payment['payment_type_code'] ?? 'DEPOSIT'),
            'remark' => (string)($payment['remark'] ?? ''),
            'voucher_image' => (string)($payment['voucher_image'] ?? ''),
            'settlement_accounts' => $settlementAccounts,
            'payment_types' => [
                ['value' => 'DEPOSIT', 'label' => '首付款'],
                ['value' => 'PARTIAL', 'label' => '部分付款'],
                ['value' => 'BALANCE', 'label' => '尾款'],
            ],
        ];
    }

    public function save(array $payload, int $currentUserId, ?UploadFile $file): array
    {
        $data = $this->normalizePayload($payload);

        return Db::connection()->transaction(function () use ($data, $currentUserId, $file): array {
            $order = $this->purchaseOrder($data['purchase_order_id']);
            $payable = $this->ensurePayable($order);
            $payment = $data['payment_id'] > 0
                ? $this->updatePayment($data, $currentUserId, $file, $payable->id)
                : $this->createPayment($data, $currentUserId, $file, $payable->id);

            $this->syncTotals($order, (int)$payable->id);
            return ['id' => (int)$payment->id];
        });
    }

    public function delete(int $purchaseOrderId, array $ids): int
    {
        $uniqueIds = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        if ($uniqueIds === []) {
            throw new BusinessException('请先勾选记录');
        }

        return Db::connection()->transaction(function () use ($purchaseOrderId, $uniqueIds): int {
            $order = $this->purchaseOrder($purchaseOrderId);
            $payable = $this->ensurePayable($order);
            $query = PayablePayment::queryByPayableId((int)$payable->id)->whereIn('id', $uniqueIds);
            $voucherPaths = (clone $query)->pluck('voucher_image')->all();
            $count = $query->delete();
            $this->syncTotals($order, (int)$payable->id);
            $this->voucherStorage->deleteManagedFiles($voucherPaths);
            return (int)$count;
        });
    }

    public function updatePayableStatus(int $purchaseOrderId, string $status): void
    {
        $order = $this->purchaseOrder($purchaseOrderId);
        $payable = $this->ensurePayable($order);

        Payable::queryScoped()->where('id', (int)$payable->id)->update([
            'status' => $this->normalizePayableStatus($status),
            'updated_at' => Payable::nowString(),
        ]);
    }

    private function normalizePayload(array $payload): array
    {
        $purchaseOrderId = (int)($payload['purchase_order_id'] ?? 0);
        $paymentId = (int)($payload['payment_id'] ?? 0);
        $amount = Money::format($payload['amount'] ?? '0');
        $paymentDate = trim((string)($payload['payment_date'] ?? ''));
        $paymentTypeCode = strtoupper(trim((string)($payload['payment_type_code'] ?? 'DEPOSIT')));

        if ($purchaseOrderId <= 0) {
            throw new BusinessException('采购订单不能为空');
        }
        if (!Money::gt($amount, '0')) {
            throw new BusinessException('付款金额必须大于0');
        }
        if ($paymentDate === '') {
            $paymentDate = date('Y-m-d');
        }
        if (!$this->isDateString($paymentDate)) {
            throw new BusinessException('付款日期格式无效');
        }
        if (!in_array($paymentTypeCode, ['DEPOSIT', 'PARTIAL', 'BALANCE'], true)) {
            throw new BusinessException('付款类型无效');
        }

        return [
            'purchase_order_id' => $purchaseOrderId,
            'payment_id' => $paymentId,
            'payee_name' => trim((string)($payload['payee_name'] ?? '')),
            'payee_account_name' => trim((string)($payload['payee_account_name'] ?? '')),
            'payee_bank_name' => trim((string)($payload['payee_bank_name'] ?? '')),
            'payee_account_no' => trim((string)($payload['payee_account_no'] ?? '')),
            'settlement_account_id' => max(0, (int)($payload['settlement_account_id'] ?? 0)),
            'payment_date' => $paymentDate,
            'amount' => $amount,
            'payment_type_code' => $paymentTypeCode,
            'remark' => trim((string)($payload['remark'] ?? '')),
            'voucher_image' => trim((string)($payload['voucher_image'] ?? '')),
        ];
    }

    private function createPayment(array $data, int $currentUserId, ?UploadFile $file, int $payableId): PayablePayment
    {
        $now = PayablePayment::nowString();
        $record = $this->paymentRecordData($data, $currentUserId, $file, true, $payableId);
        $record['created_at'] = $now;
        $record['updated_at'] = $now;
        return PayablePayment::query()->create(TenantScopeFilter::fill($record));
    }

    private function updatePayment(array $data, int $currentUserId, ?UploadFile $file, int $payableId): PayablePayment
    {
        $payment = $this->paymentRecord($data['purchase_order_id'], $data['payment_id']);
        $previousVoucher = (string)($payment->voucher_image ?? '');
        $payment->fill($this->paymentRecordData($data, $currentUserId, $file, false, $payableId))->save();
        if ($file !== null && $previousVoucher !== '') {
            $this->voucherStorage->deleteManagedFiles([$previousVoucher]);
        }
        return $payment->refresh();
    }

    private function paymentRecordData(array $data, int $currentUserId, ?UploadFile $file, bool $creating, int $payableId): array
    {
        $record = [
            'payable_id' => $payableId,
            'payee_name' => $data['payee_name'] !== '' ? $data['payee_name'] : null,
            'payee_account_name' => $data['payee_account_name'] !== '' ? $data['payee_account_name'] : null,
            'payee_bank_name' => $data['payee_bank_name'] !== '' ? $data['payee_bank_name'] : null,
            'payee_account_no' => $data['payee_account_no'] !== '' ? $data['payee_account_no'] : null,
            'settlement_account_id' => $data['settlement_account_id'] > 0 ? $data['settlement_account_id'] : null,
            'payment_type_code' => $data['payment_type_code'],
            'amount' => $data['amount'],
            'payment_date' => $data['payment_date'],
            'exchange_rate' => 1,
            'remark' => $data['remark'] !== '' ? $data['remark'] : null,
            'voucher_image' => $this->resolveVoucherImage($data['voucher_image'], $file),
            'updated_by' => $currentUserId > 0 ? $currentUserId : null,
            'updated_at' => PayablePayment::nowString(),
        ];
        if ($creating) {
            $record['created_by'] = $currentUserId > 0 ? $currentUserId : null;
        }
        return $record;
    }

    private function purchaseOrder(int $purchaseOrderId): PurchaseOrder
    {
        $order = PurchaseOrder::queryLegacyDetail($purchaseOrderId, true)->first();
        if ($order === null) {
            throw new BusinessException('采购订单不存在');
        }
        return $order;
    }

    private function paymentRecord(int $purchaseOrderId, int $paymentId): PayablePayment
    {
        $payment = PayablePayment::queryPurchaseByOrderId($purchaseOrderId)->where('pp.id', $paymentId)->first();
        if ($payment === null) {
            throw new BusinessException('付款记录不存在');
        }
        return $payment;
    }

    private function ensurePayable(PurchaseOrder $order): Payable
    {
        $payable = Payable::queryPurchaseBySourceId((int)$order->id)->first();
        if ($payable instanceof Payable) {
            return $payable;
        }

        $now = Payable::nowString();

        return Payable::query()->create(TenantScopeFilter::fill([
            'payable_no' => 'YF_' . (string)$order->purchase_no,
            'source_type' => 'PURCHASE',
            'source_id' => (int)$order->id,
            'supplier_id' => (int)($order->supplier_id ?? 0) ?: null,
            'currency_code' => (string)($order->sales_currency_code ?: 'CNY'),
            'total_amount' => Money::format($order->total_amount ?? '0'),
            'paid_amount' => Money::format($order->paid_amount ?? '0'),
            'status' => $this->payableStatus(Money::format($order->paid_amount ?? '0'), Money::format($order->total_amount ?? '0')),
            'owner_user_id' => (int)($order->owner_user_id ?? 0) ?: null,
            'created_at' => $now,
            'updated_at' => $now,
        ]));
    }

    private function syncTotals(PurchaseOrder $order, int $payableId): void
    {
        $paidAmount = $this->sumAmount(PayablePayment::queryByPayableId($payableId)->get()->toArray());
        $status = $this->payableStatus($paidAmount, Money::format($order->total_amount ?? '0'));
        $now = Payable::nowString();

        Payable::queryScoped()->where('id', $payableId)->update([
            'paid_amount' => $paidAmount,
            'status' => $status,
            'updated_at' => $now,
        ]);

        PurchaseOrder::queryNotDeleted()->where('id', (int)$order->id)->update([
            'paid_amount' => $paidAmount,
            'updated_at' => $now,
        ]);
    }

    private function resolveVoucherImage(string $currentPath, ?UploadFile $file): ?string
    {
        $path = trim($currentPath);
        if (
            $file instanceof UploadFile
            && $file->isValid()
            && trim((string)$file->getUploadName()) !== ''
        ) {
            return $this->voucherStorage->storePayable($file);
        }
        return $path !== '' ? $path : null;
    }

    private function payableStatus(string $paidAmount, string $totalAmount): string
    {
        if (Money::cmp($paidAmount, '0') <= 0) {
            return 'UNPAID';
        }
        if (Money::cmp($paidAmount, $totalAmount) >= 0) {
            return 'PAID';
        }
        return 'PARTIAL';
    }

    private function normalizePayableStatus(string $status): string
    {
        $normalized = match (trim($status)) {
            '全部付款', 'PAID' => 'PAID',
            '部分付款', 'PARTIAL' => 'PARTIAL',
            '未付款', 'UNPAID' => 'UNPAID',
            default => '',
        };
        if ($normalized === '') {
            throw new BusinessException('付款状态无效');
        }

        return $normalized;
    }

    private function isDateString(string $value): bool
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date instanceof \DateTimeImmutable && $date->format('Y-m-d') === $value;
    }

    private function sumAmount(array $rows): string
    {
        $sum = '0.0000';
        foreach ($rows as $row) {
            $sum = Money::add($sum, $row['amount'] ?? '0');
        }
        return $sum;
    }

}
