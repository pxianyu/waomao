<?php

declare(strict_types=1);

namespace app\dealer\dto;

use app\dealer\validate\DealerOrderValidate;

/** 声明自主订货和代客订货共用的请求字段。 */
final readonly class DealerOrderDTO
{
    /** 同一个输入对象供试算和正式订货使用，提交资料仅在正式下单时必填。 */
    protected function __construct(
        public int $storeId,
        public int $customerId,
        public array $items,
        public int $quoteId,
        public int $reorderId,
        public string $requestId,
        public string $previewKey,
        public string $delivery,
        public string $recipient,
        public string $phone,
        public string $address,
        public string $remark,
        public string $requestedDate,
        public string $customerPoNo,
        public array $salesShares,
        public ?int $exchangeReturnId,
        public ?int $addressId,
        public bool $fromCart,
    ) {
    }

    /** 订单入口共用商品行形状，正式提交时同时接收交货和试算资料。 */
    public static function fromArray(array $input, string $scene): self
    {
        $data = DealerOrderValidate::make($input)->goCheck($scene);

        return new self(
            (int)$data['store_id'],
            (int)($data['customer_id'] ?? 0),
            $data['items'] ?? [],
            (int)($data['quote_id'] ?? 0),
            (int)($data['reorder_id'] ?? 0),
            $data['request_id'] ?? '',
            $data['preview_key'] ?? '',
            $data['delivery'] ?? '',
            $data['recipient'] ?? '',
            $data['phone'] ?? '',
            $data['address'] ?? '',
            $data['remark'] ?? '',
            $data['requested_date'] ?? '',
            trim($data['customer_po_no'] ?? ''),
            $data['sales_shares'] ?? [],
            isset($data['exchange_return_id']) ? (int)$data['exchange_return_id'] : null,
            isset($data['address_id']) ? (int)$data['address_id'] : null,
            (bool)($data['from_cart'] ?? false),
        );
    }
}
