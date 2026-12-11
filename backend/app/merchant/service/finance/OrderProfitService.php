<?php

declare(strict_types=1);

namespace app\merchant\service\finance;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\service\BaseService;
use app\service\Money;
use app\merchant\model\CommissionRecord;
use app\merchant\model\OrderProfitSnapshot;
use app\merchant\model\SalesOrder;
use app\merchant\model\User;
use app\merchant\repository\finance\OrderProfitPageRepository;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\repository\support\TenantScopeFilter;

final class OrderProfitService extends BaseService
{
    public function page(PaginationDTO $pageQuery, int $currentUserId, array $filters = []): array
    {
        return (new OrderProfitPageRepository())->page($pageQuery, $this->dataScopeUserIds($currentUserId), $filters);
    }
    public function detailData(int $snapshotId, int $currentUserId): array
    {
        $summary = $this->snapshotSummary($snapshotId, $currentUserId);
        $receiptRows = $this->receiptRows((int)$summary['sales_order_id']);
        $paymentRows = $this->paymentRows((int)$summary['sales_order_id']);
        $receiptTotal = '0';
        foreach ($receiptRows as $row) {
            $receiptTotal = Money::add($receiptTotal, $row['amount_cny'] ?? '0');
        }
        $paymentTotal = '0';
        foreach ($paymentRows as $row) {
            $paymentTotal = Money::add($paymentTotal, $row['amount'] ?? '0');
        }

        return [
            'summary' => $summary,
            'receipts' => $receiptRows,
            'payments' => $paymentRows,
            'receipt_total' => $this->money($receiptTotal),
            'payment_total' => $this->money($paymentTotal),
        ];
    }
    public function commissionListData(int $snapshotId, int $currentUserId): array
    {
        $summary = $this->snapshotSummary($snapshotId, $currentUserId);

        return [
            'summary' => $summary,
            'records' => $this->commissionRows((int)$summary['sales_order_id']),
        ];
    }
    public function commissionFormData(int $snapshotId, int $recordId, int $currentUserId): array
    {
        $summary = $this->snapshotSummary($snapshotId, $currentUserId);
        $record = $recordId > 0 ? $this->commissionRecord((int)$summary['sales_order_id'], $recordId)->toArray() : null;

        return [
            'summary' => $summary,
            'record' => $record,
            'users' => User::queryNotDeleted()
                ->orderBy('id')
                ->get(['id', 'nickname', 'username'])
                ->map(fn ($user) => [
                    'id' => (int)$user->id,
                    'name' => SalesOrder::displayName((string)$user->nickname, (string)$user->username, '管理员'),
                ])->all(),
        ];
    }
    public function saveCommission(array $payload, int $currentUserId): array
    {
        $summary = $this->snapshotSummary((int)($payload['snapshot_id'] ?? 0), $currentUserId);
        $recordId = (int)($payload['record_id'] ?? 0);
        $userId = (int)($payload['user_id'] ?? 0);
        $rate = Money::format($payload['commission_rate'] ?? '0');
        if (Money::gt('0', $rate)) {
            $rate = '0.0000';
        }
        $amount = Money::format($payload['commission_amount'] ?? '0');

        if ($userId <= 0 || !Money::gt($amount, '0')) {
            throw new BusinessException('提成参数错误');
        }

        $record = $recordId > 0
            ? $this->commissionRecord((int)$summary['sales_order_id'], $recordId)
            : new CommissionRecord();

        $now = CommissionRecord::nowString();
        $record->fill(TenantScopeFilter::fill([
            'sales_order_id' => (int)$summary['sales_order_id'],
            'user_id' => $userId,
            'other_name' => trim((string)($payload['other_name'] ?? '')),
            'commission_rate' => $rate,
            'commission_amount' => $amount,
            'remark' => trim((string)($payload['remark'] ?? '')),
            'status' => 'PENDING',
            'updated_by' => $currentUserId,
            'updated_at' => $now,
        ]));
        if (!$record->exists) {
            $record->fill([
                'created_by' => $currentUserId,
                'created_at' => $now,
            ]);
        }
        $record->save();

        return $record->toArray();
    }
    public function deleteCommission(int $snapshotId, array $ids, int $currentUserId): int
    {
        $summary = $this->snapshotSummary($snapshotId, $currentUserId);
        $deleteIds = array_values(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0));
        if ($deleteIds === []) {
            throw new BusinessException('提成记录ID不能为空');
        }

        $query = CommissionRecord::query()
            ->where('sales_order_id', (int)$summary['sales_order_id'])
            ->whereIn('id', $deleteIds);
        TenantScopeFilter::apply($query);

        return (int)$query->delete();
    }
    public function commissionExport(int $snapshotId, int $currentUserId): array
    {
        $summary = $this->snapshotSummary($snapshotId, $currentUserId);
        $rows = $this->commissionRows((int)$summary['sales_order_id']);
        $lines = ["记录ID,人员名称,其他名称,提成比例(%),提成金额,备注,创建人,创建时间,更新人,更新时间"];
        foreach ($rows as $row) {
            $lines[] = implode(',', array_map(
                static fn (string $value): string => '"' . str_replace('"', '""', $value) . '"',
                [
                    (string)$row['id'],
                    (string)$row['user_name'],
                    (string)$row['other_name'],
                    (string)$row['commission_rate'],
                    (string)$row['commission_amount'],
                    (string)$row['remark'],
                    (string)$row['created_by_name'],
                    (string)$row['created_at'],
                    (string)$row['updated_by_name'],
                    (string)$row['updated_at'],
                ]
            ));
        }

        return [
            'filename' => 'commission_' . $summary['sales_no'] . '.csv',
            'content' => "\xEF\xBB\xBF" . implode("\r\n", $lines),
        ];
    }
    private function snapshotSummary(int $snapshotId, int $currentUserId): array
    {
        if ($snapshotId <= 0) {
            throw new BusinessException('利润快照ID不能为空');
        }

        $query = OrderProfitSnapshot::query()
            ->from('order_profit_snapshots as ops')
            ->join('sales_orders as so', 'so.id', '=', 'ops.sales_order_id')
            ->leftJoin('customers as c', 'c.id', '=', 'so.customer_id')
            ->leftJoin('users as owner_user', 'owner_user.id', '=', 'so.owner_user_id')
            ->where('ops.id', $snapshotId)
            ->whereNull('so.deleted_at');
        TenantScopeFilter::apply($query, 'so.tenant_id');
        DataScopeFilter::apply($query, $this->dataScopeUserIds($currentUserId), 'so.owner_user_id');
        $snapshot = $query->first([
            'ops.id',
            'ops.sales_order_id',
            'so.sales_no',
            'so.order_date',
            'so.final_amount',
            'so.exchange_rate',
            'c.name_zh as customer_name',
            'owner_user.nickname as owner_nickname',
            'owner_user.username as owner_username',
        ]);
        if ($snapshot === null) {
            throw new BusinessException('利润快照不存在或无权限');
        }

        $page = (new OrderProfitPageRepository())->page(new PaginationDTO(1, 1, 'ops.id', 'desc'), $this->dataScopeUserIds($currentUserId), [
            'sales_no' => (string)$snapshot->sales_no,
        ]);
        foreach ($page['items'] as $item) {
            if ((int)($item['id'] ?? 0) === $snapshotId) {
                return $item;
            }
        }

        throw new BusinessException('利润快照摘要加载失败');
    }
    private function receiptRows(int $salesOrderId): array
    {
        $query = \support\Db::table('receivable_payments as rp')
            ->join('receivables as r', function ($join) use ($salesOrderId): void {
                $join->on('r.id', '=', 'rp.receivable_id')
                    ->where('r.source_type', '=', 'SALES')
                    ->where('r.source_id', '=', $salesOrderId);
            })
            ->leftJoin('settlement_accounts as sa', 'sa.id', '=', 'rp.settlement_account_id')
            ->leftJoin('users as updated_user', 'updated_user.id', '=', 'rp.updated_by')
            ->leftJoin('users as created_user', 'created_user.id', '=', 'rp.created_by')
            ->orderByDesc('rp.id');
        TenantScopeFilter::apply($query, 'rp.tenant_id');
        TenantScopeFilter::apply($query, 'r.tenant_id');

        return $query
            ->get([
                'rp.id', 'sa.account_name as settlement_account_name', 'rp.receipt_type_code',
                'rp.payment_date', 'rp.amount', 'rp.exchange_rate', 'rp.remark', 'rp.updated_at',
                'updated_user.nickname as updated_nickname', 'updated_user.username as updated_username',
                'created_user.nickname as created_nickname', 'created_user.username as created_username',
            ])->map(fn ($row) => [
                'id' => $row->id,
                'settlement_account_name' => $row->settlement_account_name ?? '',
                'receipt_type_code' => $row->receipt_type_code ?? '',
                'payment_date' => $row->payment_date ?? '',
                'amount' => $this->money($row->amount),
                'exchange_rate' => $this->money($row->exchange_rate, 6),
                'amount_cny' => Money::mul($row->amount, $row->exchange_rate),
                'remark' => $row->remark ?? '',
                'updated_by_name' => SalesOrder::displayName((string)$row->updated_nickname, (string)$row->updated_username, SalesOrder::displayName((string)$row->created_nickname, (string)$row->created_username, '管理员')),
                'updated_at' => $row->updated_at ?? '',
            ])->all();
    }
    private function paymentRows(int $salesOrderId): array
    {
        $query = \support\Db::table('payable_payments as pp')
            ->join('payables as p', function ($join) use ($salesOrderId): void {
                $join->on('p.id', '=', 'pp.payable_id')
                    ->where('p.source_type', '=', 'SALES')
                    ->where('p.source_id', '=', $salesOrderId);
            })
            ->where('pp.is_paid', 1)
            ->leftJoin('settlement_accounts as sa', 'sa.id', '=', 'pp.settlement_account_id')
            ->leftJoin('users as updated_user', 'updated_user.id', '=', 'pp.updated_by')
            ->leftJoin('users as created_user', 'created_user.id', '=', 'pp.created_by')
            ->orderByDesc('pp.id');
        TenantScopeFilter::apply($query, 'pp.tenant_id');
        TenantScopeFilter::apply($query, 'p.tenant_id');

        return $query
            ->get([
                'pp.id', 'pp.payee_name', 'pp.payee_account_name', 'pp.payee_bank_name', 'pp.payee_account_no',
                'pp.is_paid', 'sa.account_name as settlement_account_name', 'pp.payment_date', 'pp.amount',
                'pp.payment_type_code', 'pp.remark', 'pp.updated_at',
                'updated_user.nickname as updated_nickname', 'updated_user.username as updated_username',
                'created_user.nickname as created_nickname', 'created_user.username as created_username',
            ])->map(fn ($row) => [
                'id' => $row->id,
                'payee_name' => $row->payee_name ?? '',
                'account_name' => $row->payee_account_name ?? '',
                'bank_name' => $row->payee_bank_name ?? '',
                'account_no' => $row->payee_account_no ?? '',
                'is_paid_text' => ((int)$row->is_paid) > 0 ? '是' : '否',
                'settlement_account_name' => $row->settlement_account_name ?? '',
                'payment_date' => $row->payment_date ?? '',
                'amount' => $this->money($row->amount),
                'payment_type_code' => $row->payment_type_code ?? '',
                'remark' => $row->remark ?? '',
                'updated_by_name' => SalesOrder::displayName((string)$row->updated_nickname, (string)$row->updated_username, SalesOrder::displayName((string)$row->created_nickname, (string)$row->created_username, '管理员')),
                'updated_at' => $row->updated_at ?? '',
            ])->all();
    }
    private function commissionRows(int $salesOrderId): array
    {
        $query = CommissionRecord::query()
            ->from('commission_records as cr')
            ->leftJoin('users as u', 'u.id', '=', 'cr.user_id')
            ->leftJoin('users as created_user', 'created_user.id', '=', 'cr.created_by')
            ->leftJoin('users as updated_user', 'updated_user.id', '=', 'cr.updated_by')
            ->where('cr.sales_order_id', $salesOrderId)
            ->orderByDesc('cr.id');
        TenantScopeFilter::apply($query, 'cr.tenant_id');

        return $query
            ->get([
                'cr.id', 'cr.user_id', 'cr.other_name', 'cr.commission_rate', 'cr.commission_amount', 'cr.remark',
                'cr.created_at', 'cr.updated_at', 'u.nickname as user_nickname', 'u.username as user_username',
                'created_user.nickname as created_nickname', 'created_user.username as created_username',
                'updated_user.nickname as updated_nickname', 'updated_user.username as updated_username',
            ])->map(fn ($row) => [
                'id' => (int)$row->id,
                'user_id' => (int)$row->user_id,
                'user_name' => SalesOrder::displayName((string)$row->user_nickname, (string)$row->user_username, '管理员'),
                'other_name' => (string)($row->other_name ?? ''),
                'commission_rate' => $this->money($row->commission_rate),
                'commission_amount' => $this->money($row->commission_amount),
                'remark' => (string)($row->remark ?? ''),
                'created_by_name' => SalesOrder::displayName((string)$row->created_nickname, (string)$row->created_username, '管理员'),
                'created_at' => (string)($row->created_at ?? ''),
                'updated_by_name' => SalesOrder::displayName((string)$row->updated_nickname, (string)$row->updated_username, ''),
                'updated_at' => (string)($row->updated_at ?? ''),
            ])->all();
    }
    private function commissionRecord(int $salesOrderId, int $recordId): CommissionRecord
    {
        $query = CommissionRecord::query()
            ->where('sales_order_id', $salesOrderId)
            ->where('id', $recordId);
        TenantScopeFilter::apply($query);
        $record = $query->first();
        if ($record === null) {
            throw new BusinessException('提成记录不存在');
        }

        return $record;
    }
    private function money(mixed $amount, int $scale = 4): string
    {
        $formatted = Money::format($amount, $scale);
        $normalized = rtrim(rtrim($formatted, '0'), '.');

        return $normalized === '' ? '0' : $normalized;
    }

}
