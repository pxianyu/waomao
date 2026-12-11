<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use app\merchant\support\PublicImageUrl;
use Tests\Support\TestCase;

final class PublicImageUrlTest extends TestCase
{
    #[DataProvider('normalizationCases')]
    public function testNormalizesCurrentAndLegacyPublicImagePaths(
        string $input,
        string $expected
    ): void {
        self::assertSame($expected, PublicImageUrl::normalize($input));
    }

    public static function normalizationCases(): array
    {
        return [
            ['', ''],
            [' / ', ''],
            ['http://wmerp.dayou9.com/', ''],
            ['https://wmerp.dayou9.com', ''],
            ['https://cdn.example.com/avatar.png', 'https://cdn.example.com/avatar.png'],
            ['data:image/png;base64,AA==', 'data:image/png;base64,AA=='],
            ['/data/imgs/20260823/avatar.png', '/data/imgs/20260823/avatar.png'],
            ['upload/avatar.png', '/upload/avatar.png'],
            ['20211210/avatar.png', '/data/imgs/20211210/avatar.png'],
            ['/20240305/product.png', '/data/imgs/20240305/product.png'],
        ];
    }
}
