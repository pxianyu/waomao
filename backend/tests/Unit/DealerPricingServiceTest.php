<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use app\exception\BusinessException;
use app\dealer\model\DealerPriceScheme;
use app\merchant\model\Product;
use app\dealer\service\crm\DealerPricingService;
use app\dealer\service\sales\DealerOrderService;

final class DealerPricingServiceTest extends TestCase
{
    public function testMixedCartKeepsUnitsSeparateAndAllocatesExactFulfillmentAmount(): void
    {
        $orders = new DealerOrderService();
        $lines = [
            ['product_id' => 7, 'quantity' => 2, 'unit_code' => '箱'],
            ['product_id' => 7, 'quantity' => 3],
            ['product_id' => 7, 'quantity' => 1, 'unit_code' => '箱'],
        ];
        $counts = $orders->quantities($lines, true, true);
        self::assertSame([7 => 3, '7:箱' => 3], $counts);
        self::assertSame([$lines[1], array_replace($lines[0], ['quantity' => 3])], $orders->orderLines($counts));

        $line = ['quantity' => 7, 'gift_quantity' => 1, 'amount' => '22.0000', 'order_lines' => [
            ['unit_code' => 'PCS', 'order_quantity' => 3, 'order_price' => '4.0000'],
            ['unit_code' => '箱', 'order_quantity' => 1, 'order_price' => '10.0000'],
        ]];
        self::assertSame('3.6667', DealerOrderService::paidLineAmount($line, 1));
        self::assertSame('7.3333', DealerOrderService::paidLineAmount($line, 2));
        self::assertSame('22.0000', DealerOrderService::paidLineAmount($line, 6));
    }

    public function testPackagePriceUsesItsOwnScheduleAndInheritsCustomerOverrides(): void
    {
        $product = (new Product())->newFromBuilder([
            'unit_code' => 'PCS', 'price' => '4.0000', 'price_source' => 'STANDARD',
            'dealer_tiers_enabled' => true, 'dealer_customer_id' => 5,
            'dealer_order_units' => '[{"unit_code":"BOX","factor":3,"price":"10.0000","suggested_retail_price":"15.0000"}]',
        ]);
        $product->setRelation('dealerPriceSchemes', collect([new DealerPriceScheme([
            'unit_code' => 'BOX', 'scope' => 'STANDARD', 'target_id' => 0, 'store_id' => -1,
            'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31',
            'tiers' => [['min_quantity' => 2, 'max_quantity' => null, 'price' => '9.00']],
        ])]));
        $pricing = new DealerPricingService();
        $box = $pricing->priceProduct($product, 'BOX');
        self::assertSame(['10.0000', '15.0000', 3], [$box['price'], $box['suggested_retail_price'], $box['unit_factor']]);
        self::assertSame('9.0000', Product::dealerPriceForQuantity($box, 2)['price']);
        self::assertSame('4.0000', $pricing->priceProduct($product)['price']);

        $product->price_source = 'CUSTOMER';
        $product->price = '2.5000';
        self::assertSame('7.5000', Product::dealerPriceForQuantity($pricing->priceProduct($product, 'BOX'), 2)['price']);
    }

    public function testPackageAmountIsAllocatedInBaseUnitsWithoutChargingTheGift(): void
    {
        $line = ['unit_factor' => 3, 'quantity' => 4, 'gift_quantity' => 1, 'amount' => '10.0000'];
        self::assertSame('0.0000', DealerOrderService::paidLineAmount($line, 0));
        self::assertSame('3.3333', DealerOrderService::paidLineAmount($line, 1));
        self::assertSame('6.6667', DealerOrderService::paidLineAmount($line, 2));
        self::assertSame('10.0000', DealerOrderService::paidLineAmount($line, 3));
    }

    public function testQuantityTiersApplyToWholeLineAndRevisionUsesFrozenSchedule(): void
    {
        $fixed = ['price' => '12.0000', 'price_source' => 'LEVEL'];
        $scheme = ['unit_code' => '箱', 'scope' => 'LEVEL', 'target_id' => 4, 'store_id' => -1,
            'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'tiers' => [
                ['min_quantity' => 100, 'max_quantity' => 499, 'price' => '10'],
                ['min_quantity' => 500, 'max_quantity' => 600, 'price' => '8'],
            ]];
        $schemes = DealerPriceScheme::normalize([$scheme], '箱');
        $product = $fixed + ['quantity_price_schedule' => DealerPriceScheme::priceSchedule($fixed, $schemes)];
        foreach ([99 => '12.0000', 100 => '10.0000', 499 => '10.0000', 500 => '8.0000'] as $quantity => $price) {
            self::assertSame($price, Product::dealerPriceForQuantity($product, $quantity)['price']);
        }
        $line = Product::dealerPriceForQuantity($product, 500, true);
        self::assertSame(500, $line['price_tier_min_quantity']);
        $revised = Product::dealerPriceForQuantity($line, 99);
        self::assertSame('12.0000', $revised['price']);
        self::assertSame('LEVEL', $revised['price_source']);
        self::assertArrayNotHasKey('price_tier_min_quantity', $revised);
        self::assertSame('12.0000', Product::dealerPriceForQuantity($product, 601)['price']);
        $customer = ['price' => '14.0000', 'price_source' => 'CUSTOMER'];
        self::assertSame('14.0000', DealerPriceScheme::priceSchedule($customer, $schemes)[0]['price']);

        $direct = array_replace($scheme, ['store_id' => 0, 'tiers' => [
            ['min_quantity' => 500, 'max_quantity' => null, 'price' => '16'],
        ]]);
        $product['quantity_price_schedule'] = DealerPriceScheme::priceSchedule($fixed, DealerPriceScheme::normalize([$scheme, $direct], '箱'));
        self::assertSame('16.0000', Product::dealerPriceForQuantity($product, 500)['price']);
    }

    public function testQuantityTiersRejectGaps(): void
    {
        $this->expectException(BusinessException::class);
        DealerPriceScheme::normalize([['unit_code' => '箱', 'scope' => 'STANDARD', 'target_id' => 0, 'store_id' => -1,
            'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'tiers' => [
                ['min_quantity' => 100, 'max_quantity' => 498, 'price' => '8.00'],
                ['min_quantity' => 500, 'max_quantity' => null, 'price' => '10.00'],
            ]]], '箱');
    }

    public function testFourTierPriceScopesRespectFixedPriceAtSameOrHigherPriority(): void
    {
        $scheme = ['unit_code' => '箱', 'store_id' => -1, 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31'];
        $rules = [];
        foreach (['STANDARD' => [0, 10, '60'], 'TYPE' => [2, 20, '70'],
            'LEVEL' => [3, 30, '80'], 'CUSTOMER' => [4, 40, '90']] as $scope => [$target, $quantity, $price]) {
            $rules[] = $scheme + ['scope' => $scope, 'target_id' => $target,
                'tiers' => [['min_quantity' => $quantity, 'max_quantity' => null, 'price' => $price]]];
        }
        $rules = DealerPriceScheme::normalize($rules, '箱');
        $fixed = ['price' => '100.0000', 'price_source' => 'STANDARD'];
        $product = $fixed + ['quantity_price_schedule' => DealerPriceScheme::priceSchedule($fixed, $rules)];
        foreach ([9 => '100.0000', 10 => '60.0000', 20 => '70.0000', 30 => '80.0000', 40 => '90.0000'] as $quantity => $price) {
            self::assertSame($price, Product::dealerPriceForQuantity($product, $quantity)['price']);
        }

        $fixed = ['price' => '85.0000', 'price_source' => 'LEVEL'];
        $product = $fixed + ['quantity_price_schedule' => DealerPriceScheme::priceSchedule($fixed, $rules)];
        self::assertSame('85.0000', Product::dealerPriceForQuantity($product, 20)['price']);
        self::assertSame('80.0000', Product::dealerPriceForQuantity($product, 30)['price']);
        self::assertSame('90.0000', Product::dealerPriceForQuantity($product, 40)['price']);
    }

    #[DataProvider('pricePriorityCases')]
    public function testEffectivePriceUsesCustomerThenLevelThenStandardPrice(
        string $standard,
        ?string $level,
        ?string $customer,
        string $expectedPrice,
        string $expectedSource
    ): void {
        self::assertSame(
            ['price' => $expectedPrice, 'source' => $expectedSource],
            DealerPricingService::effectivePrice($standard, $level, $customer)
        );
    }

    public static function pricePriorityCases(): array
    {
        return [
            'customer override' => ['100', '90', '80', '80.0000', '经销商专属价'],
            'level override' => ['100', '90', null, '90.0000', '经销商等级价'],
            'standard fallback' => ['100', null, null, '100.0000', '商品标准价'],
        ];
    }
}
