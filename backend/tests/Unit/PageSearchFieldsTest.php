<?php

declare(strict_types=1);

namespace Tests\Unit;

use app\merchant\controller\api\BaseController;
use Tests\Support\TestCase;

final class PageSearchFieldsTest extends TestCase
{
    public function testPreservesMeaningfulPlaceholderMetadata(): void
    {
        $controller = new class extends BaseController {
            public function searchFields(array $fields): array
            {
                return $this->pageSearchFields($fields);
            }
        };

        self::assertSame([
            [
                'key' => 'keyword',
                'label' => '关键字',
                'type' => 'text',
                'placeholder' => '编号/货号/名称/规格',
            ],
        ], $controller->searchFields([
            [
                'key' => 'keyword',
                'label' => '关键字',
                'placeholder' => ' 编号/货号/名称/规格 ',
            ],
        ]));
    }

    public function testOmitsBlankPlaceholderMetadata(): void
    {
        $controller = new class extends BaseController {
            public function searchFields(array $fields): array
            {
                return $this->pageSearchFields($fields);
            }
        };

        self::assertSame([
            ['key' => 'keyword', 'label' => '关键字', 'type' => 'text'],
        ], $controller->searchFields([
            ['key' => 'keyword', 'label' => '关键字', 'placeholder' => '   '],
        ]));
    }
}
