<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use app\merchant\controller\api\CustomerDictController;
use app\merchant\controller\api\MasterDataDictController;
use Tests\Support\TestCase;
use Tests\Support\TestEnvironment;
use Webman\Http\Request;

final class DictionaryControllerValidationTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        TestEnvironment::bootWebman();
    }

    #[DataProvider('invalidRequests')]
    public function testInvalidDictionaryRequestsFailBeforePersistence(
        string $controllerClass,
        string $method,
        string $scene,
        array $body,
        string $message
    ): void {
        $json = json_encode($body, JSON_THROW_ON_ERROR);
        $request = new Request(
            "POST / HTTP/1.1\r\n"
            . "Host: localhost\r\n"
            . "Content-Type: application/json\r\n"
            . 'Content-Length: ' . strlen($json) . "\r\n\r\n"
            . $json
        );
        $response = (new $controllerClass())->{$method}($request, $scene);
        $payload = json_decode($response->rawBody(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(1, $payload['code'] ?? null);
        self::assertSame($message, $payload['msg'] ?? null);
    }

    public static function invalidRequests(): iterable
    {
        yield 'customer blank name' => [
            CustomerDictController::class,
            'save',
            'custom_laiyuan',
            ['name' => ' '],
            '客户来源不能为空',
        ];
        yield 'customer blank ids' => [
            CustomerDictController::class,
            'delete',
            'custom_laiyuan',
            ['ids' => ' '],
            '请选择要删除的客户来源',
        ];
        yield 'customer unknown scene' => [
            CustomerDictController::class,
            'list',
            'unknown',
            [],
            '不支持的客户字典场景',
        ];
        yield 'master data blank name' => [
            MasterDataDictController::class,
            'save',
            'yw_zbase_zhuangyungangkou',
            ['name' => ' '],
            '装运港口不能为空',
        ];
        yield 'master data blank ids' => [
            MasterDataDictController::class,
            'delete',
            'yw_zbase_zhuangyungangkou',
            ['ids' => ' '],
            '请选择要删除的装运港口',
        ];
        yield 'master data unknown scene' => [
            MasterDataDictController::class,
            'meta',
            'unknown',
            [],
            '不支持的基础数据场景',
        ];
    }
}
