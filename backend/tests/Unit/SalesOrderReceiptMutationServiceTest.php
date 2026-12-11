<?php

declare(strict_types=1);

namespace Tests\Unit;

use app\exception\BusinessException;
use PHPUnit\Framework\Attributes\DataProvider;
use app\merchant\service\sales\SalesOrderReceiptMutationService;
use Tests\Support\TestCase;

final class SalesOrderReceiptMutationServiceTest extends TestCase
{
    #[DataProvider('invalidReceiptPayloads')]
    public function testReceiptRejectsInvalidPayloadBeforePersistence(array $payload, string $message): void
    {
        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage($message);

        (new SalesOrderReceiptMutationService())->save($payload + [
            'sales_order_id' => 1,
            'payment_date' => '2026-08-24',
            'amount' => '123.45',
            'exchange_rate' => '1',
        ], 1, null);
    }

    public function testReceiptRejectsInvalidStatusBeforePersistence(): void
    {
        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('收款状态无效');

        (new SalesOrderReceiptMutationService())->updateReceiptStatus(1, 'unknown');
    }

    public function testTaxRebateRejectsNegativeAmountBeforePersistence(): void
    {
        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('退税金额不能小于0');

        (new SalesOrderReceiptMutationService())->updateTaxRebateAmount(1, '-0.0001');
    }

    public function testDeleteWithoutOrderOrPaymentIdsIsANoOp(): void
    {
        $service = new SalesOrderReceiptMutationService();

        self::assertSame(0, $service->delete(0, [1]));
        self::assertSame(0, $service->delete(1, [0, -1, 'invalid']));
    }

    public static function invalidReceiptPayloads(): iterable
    {
        yield 'missing order' => [['sales_order_id' => 0], '销售订单不存在'];
        yield 'missing date' => [['payment_date' => ''], '收款日期不能为空'];
        yield 'zero amount' => [['amount' => '0'], '收款金额必须大于0'];
        yield 'negative amount' => [['amount' => '-0.0001'], '收款金额必须大于0'];
        yield 'zero exchange rate' => [['exchange_rate' => '0'], '当前汇率必须大于0'];
        yield 'negative exchange rate' => [['exchange_rate' => '-0.000001'], '当前汇率必须大于0'];
    }
}
