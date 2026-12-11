<?php

declare(strict_types=1);

namespace app\merchant\service\procurement;

use app\dto\PaginationDTO;

final class ProcurementOrderFormService
{
    public function pagePayload(int $salesOrderId = 0, int $purchaseOrderId = 0, int $currentUserId = 0): array
    {
        return (new ProcurementOrderFormPayloadService())->pagePayload($salesOrderId, $purchaseOrderId, $currentUserId);
    }

    public function supplierPage(PaginationDTO $pageQuery, array $filters): array
    {
        return (new ProcurementOrderProductPickerService())->supplierPage($pageQuery, $filters);
    }

    public function productPage(PaginationDTO $pageQuery, array $filters): array
    {
        return (new ProcurementOrderProductPickerService())->productPage($pageQuery, $filters);
    }

    public function salesItemsBySupplier(int $salesOrderId, int $supplierId, int $currentUserId): array
    {
        return (new ProcurementOrderFormPayloadService())->salesItemsBySupplier($salesOrderId, $supplierId, $currentUserId);
    }

    public function save(array $payload, int $currentUserId): array
    {
        return (new ProcurementOrderMutationService())->save($payload, $currentUserId);
    }

    public function delete(array $ids, int $currentUserId): int
    {
        return (new ProcurementOrderMutationService())->delete($ids, $currentUserId);
    }
}
