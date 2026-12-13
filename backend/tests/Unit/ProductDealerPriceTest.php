<?php

declare(strict_types=1);

namespace Tests\Unit;

use app\exception\BusinessException;
use app\merchant\model\Product;
use PHPUnit\Framework\Attributes\DataProvider;
use app\merchant\service\product\ProductCrudService;
use Tests\Support\TestCase;

final class ProductDealerPriceTest extends TestCase
{
    #[DataProvider('invalidStandardPrices')]
    public function testProductSaveRequiresPositiveDealerStandardPrice(string $price, bool $includePrice): void
    {
        $payload = [
            'name_zh' => '产品',
            'category_id' => 1,
            'unit_code' => 'PCS',
            'package_unit' => 'PCS',
        ];
        if ($includePrice) {
            $payload['dealer_standard_price'] = $price;
        }

        $this->expectException(BusinessException::class);
        (new ProductCrudService())->productSave($payload, 1);
    }

    public static function invalidStandardPrices(): array
    {
        return [
            'missing' => ['', false],
            'empty' => ['', true],
            'zero' => ['0', true],
            'negative' => ['-1', true],
            'invalid' => ['invalid', true],
        ];
    }

    public function testProductSaveRejectsNegativeSuggestedRetailPrice(): void
    {
        $this->expectException(BusinessException::class);
        (new ProductCrudService())->productSave([
            'name_zh' => '产品',
            'category_id' => 1,
            'unit_code' => 'PCS',
            'package_unit' => 'PCS',
            'dealer_standard_price' => '10',
            'suggested_retail_price' => '-0.01',
        ], 1);
    }

    public function testNormalizeBarcodesDeduplicatesAndExcludesPrimary(): void
    {
        $barcodes = Product::normalizeBarcodes(
            [' 690001 ', '690002', '690002', 'PRIMARY-01', 'primary-01', ''],
            'PRIMARY-01'
        );
        self::assertSame(['690001', '690002'], $barcodes);

        self::assertSame(
            ['BAR-1', 'BAR-2', 'BAR-3'],
            Product::normalizeBarcodes("BAR-1，BAR-2\nBAR-3;BAR-1")
        );
    }

    public function testNormalizeBarcodesRejectsTooManyOrOversized(): void
    {
        $this->expectException(BusinessException::class);
        Product::normalizeBarcodes([str_repeat('9', 65)]);
    }
}
