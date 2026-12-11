<?php

declare(strict_types=1);

namespace Tests\Unit;

use app\service\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\TestCase;

final class MoneyTest extends TestCase
{
    #[DataProvider('formatCases')]
    public function testFormatsAndRoundsWithoutFloatDrift(mixed $input, int $scale, string $expected): void
    {
        self::assertSame($expected, Money::format($input, $scale));
    }

    public static function formatCases(): array
    {
        return [
            ['1,234.56785', 4, '1234.5679'],
            ['-1.235', 2, '-1.24'],
            ['', 4, '0.0000'],
            ['invalid', 2, '0.00'],
        ];
    }

    public function testArithmeticUsesDecimalStrings(): void
    {
        self::assertSame('0.3000', Money::add('0.1', '0.2'));
        self::assertSame('9.8765', Money::sub('10', '0.1235'));
        self::assertSame('12.5000', Money::mul('2.5', '5'));
    }

    public function testComparisonUsesRequestedScale(): void
    {
        self::assertSame(0, Money::cmp('1.23441', '1.23439', 3));
        self::assertTrue(Money::gt('1.0001', '1'));
        self::assertFalse(Money::gt('1', '1.0000'));
    }
}
