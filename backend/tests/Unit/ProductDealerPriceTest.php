<?php

declare(strict_types=1);

namespace Tests\Unit;

use app\exception\BusinessException;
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
}
