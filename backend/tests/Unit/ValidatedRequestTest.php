<?php

declare(strict_types=1);

namespace Tests\Unit;

use app\dealer\dto\DealerOrderDTO;
use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\merchant\validate\DealerPricingValidate;
use app\service\ExcelService;
use Tests\Support\TestCase;
use Tests\Support\TestEnvironment;

/** Covers DTO conversion at the HTTP boundary and CSV cell serialization. */
final class ValidatedRequestTest extends TestCase
{
    /** Excessive page size is rejected rather than silently coerced. */
    public function testPaginationRejectsExcessivePageSize(): void
    {
        TestEnvironment::bootWebman();
        $page = PaginationDTO::fromArray(['page' => '2', 'sort_by' => 'id', 'sort_order' => 'asc'], 30);
        self::assertSame([2, 30, 30, 'id', 'asc'], [$page->page, $page->limit, $page->offset(), $page->sortBy, $page->sortOrder]);

        $this->expectException(BusinessException::class);
        $this->expectExceptionCode(422);
        PaginationDTO::fromArray(['limit' => '201']);
    }

    /** Product lines must be a list and contain only their order fields. */
    public function testCheckoutRejectsUnexpectedItemFields(): void
    {
        TestEnvironment::bootWebman();
        $this->expectException(BusinessException::class);
        $this->expectExceptionCode(422);
        DealerOrderDTO::fromArray([
            'store_id' => 0,
            'items' => [['product_id' => 1, 'quantity' => 3, 'price' => '0.01']],
        ], 'preview');
    }

    /** A price-level form and a review on the same validator require different fields. */
    public function testPricingSceneRequiresReviewIdOnlyForReview(): void
    {
        TestEnvironment::bootWebman();
        $validator = DealerPricingValidate::make(['name' => '重点经销商', 'decision' => 'approve', 'reason' => '同意']);
        self::assertSame(['name' => '重点经销商'], $validator->goCheck('saveLevel'));

        $this->expectException(BusinessException::class);
        $this->expectExceptionCode(422);
        $validator->goCheck('reviewPrice');
    }

    /** Formula-like text is escaped and ordinary negative numbers stay numeric. */
    public function testCsvPreservesIdentifierAndEscapesFormulaText(): void
    {
        $csv = ExcelService::csv(['编号', '说明', '金额'], [['00123', '=1+42', '-12.30']]);
        self::assertStringStartsWith("\xEF\xBB\xBF", $csv);
        self::assertSame(['00123', "'=1+42", '-12.30'], str_getcsv(explode("\n", $csv)[1], escape: ''));
    }
}
