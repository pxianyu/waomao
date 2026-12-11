<?php

declare(strict_types=1);

namespace app\merchant\service\crm;

use app\dto\PaginationDTO;
class TradeDocumentService
{
    /** 业务单据进入已下单阶段的状态值。 */
    private const string ORDERED_STATUS = 'ORDERED';
    /** 业务单据结束处理的状态值。 */
    private const string FINISHED_STATUS = 'FINISHED';
    /** 销售单筛选表单可选择的状态。 */
    private const array SALES_STATUS_OPTIONS = [
        ['item_label' => '已下单', 'item_value' => 'ORDERED'],
        ['item_label' => '付预付款', 'item_value' => 'PREPAID'],
        ['item_label' => '已排货', 'item_value' => 'SCHEDULED'],
        ['item_label' => '已付尾款', 'item_value' => 'PAID'],
        ['item_label' => '运输中', 'item_value' => 'SHIPPING'],
        ['item_label' => '已收货', 'item_value' => 'RECEIVED'],
        ['item_label' => '已结束', 'item_value' => 'FINISHED'],
    ];

    public function pagePayload(string $type, int $customerId, int $documentId = 0): array
    {
        $payload = (new TradeDocumentOwnedService())->pagePayload($type, $customerId, $documentId);
        $payload['title'] = $documentId > 0
            ? ($type === 'sales_order' ? '编辑销售订单' : '编辑报价单')
            : ($type === 'sales_order' ? '添加销售订单' : '添加报价单');
        if ($type === 'sales_order') {
            $payload['defaults']['sales_status_code'] = $this->normalizedSalesStatus((string)($payload['defaults']['sales_status_code'] ?? ''));
            $payload['options']['sales_statuses'] = self::SALES_STATUS_OPTIONS;
        }
        return $payload;
    }

    public function salesOrderPagePayloadFromQuotation(int $quotationId): array
    {
        $payload = (new TradeDocumentOwnedService())->salesOrderPagePayloadFromQuotation($quotationId);
        $payload['defaults']['sales_status_code'] = $this->normalizedSalesStatus((string)($payload['defaults']['sales_status_code'] ?? ''));
        $payload['options']['sales_statuses'] = self::SALES_STATUS_OPTIONS;
        return $payload;
    }

    public function salesOrderPagePayloadFromSalesOrder(int $salesOrderId): array
    {
        $payload = (new TradeDocumentOwnedService())->salesOrderPagePayloadFromSalesOrder($salesOrderId);
        $payload['defaults']['sales_status_code'] = $this->normalizedSalesStatus((string)($payload['defaults']['sales_status_code'] ?? ''));
        $payload['options']['sales_statuses'] = self::SALES_STATUS_OPTIONS;
        return $payload;
    }

    public function productPicker(PaginationDTO $pageQuery, array $filters, int $currentUserId): array
    {
        return (new TradeDocumentOwnedService())->productPicker($pageQuery, $filters, $currentUserId);
    }

    public function createQuotation(array $payload, int $currentUserId): array
    {
        return (new TradeDocumentOwnedService())->createQuotation($payload, $currentUserId);
    }

    public function updateQuotation(array $payload, int $currentUserId): array
    {
        return (new TradeDocumentOwnedService())->updateQuotation($payload, $currentUserId);
    }

    public function createSalesOrder(array $payload, int $currentUserId): array
    {
        $payload['sales_status_code'] = $this->normalizedSalesStatus((string)($payload['sales_status_code'] ?? ''));
        return (new TradeDocumentOwnedService())->createSalesOrder($payload, $currentUserId);
    }

    public function updateSalesOrder(array $payload, int $currentUserId): array
    {
        $payload['sales_status_code'] = $this->normalizedSalesStatus((string)($payload['sales_status_code'] ?? ''));
        return (new TradeDocumentOwnedService())->updateSalesOrder($payload, $currentUserId);
    }

    private function normalizedSalesStatus(string $value): string
    {
        $normalized = trim($value);
        if ($normalized === '') {
            return self::ORDERED_STATUS;
        }
        return match (strtoupper($normalized)) {
            'DRAFT', 'PROCESSING', '已下单' => self::ORDERED_STATUS,
            'PREPAID', '付预付款' => 'PREPAID',
            'SCHEDULED', '已排货' => 'SCHEDULED',
            'PAID', '已付尾款' => 'PAID',
            'SHIPPING', '运输中' => 'SHIPPING',
            'RECEIVED', '已收货' => 'RECEIVED',
            'DONE', 'FINISHED', '已结束', '已完成' => self::FINISHED_STATUS,
            default => $normalized,
        };
    }
}
