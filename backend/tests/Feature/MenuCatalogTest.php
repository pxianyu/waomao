<?php

declare(strict_types=1);

namespace Tests\Feature;

use app\merchant\service\menu\VueMenuService;
use app\merchant\service\menu\MerchantMenuService;
use app\merchant\service\system\LegacyRolePermissionMatrixService;
use Tests\Support\TestCase;

final class MenuCatalogTest extends TestCase
{
    public function testPermissionCatalogHasUniquePagesAndActions(): void
    {
        $payload = (new VueMenuService())->permissionPayload(['*']);
        $pageMarks = array_column($payload['pages'], 'authMark');
        $actionMarks = array_column($payload['actions'], 'authMark');

        self::assertGreaterThanOrEqual(80, count($pageMarks));
        self::assertGreaterThanOrEqual(300, count($actionMarks));
        self::assertCount(count($pageMarks), array_unique($pageMarks));
        self::assertCount(count($actionMarks), array_unique($actionMarks));
        self::assertCount(count($pageMarks) + count($actionMarks), $payload['permissions']);
    }

    public function testEveryActionBelongsToAnExistingPage(): void
    {
        $payload = (new VueMenuService())->permissionPayload(['*']);
        $pages = array_fill_keys(array_column($payload['pages'], 'authMark'), true);

        foreach ($payload['actions'] as $action) {
            self::assertArrayHasKey($action['pageAuthMark'], $pages, $action['authMark']);
            self::assertStringStartsWith($action['pageAuthMark'] . '.', $action['authMark']);
        }
    }

    public function testQuotationCatalogIncludesImportAndExportActions(): void
    {
        $payload = (new VueMenuService())->permissionPayload(['*']);
        $actionMarks = array_column($payload['actions'], 'authMark');

        self::assertContains('waimao.page.yw_baojiadan_list.import', $actionMarks);
        self::assertContains('waimao.page.yw_baojiadan_list.export', $actionMarks);
    }

    public function testAfterSalesMenuIncludesExportAction(): void
    {
        self::assertContains('export', MerchantMenuService::MENU_ACTIONS['DmsAfterSales']);
    }

    public function testOperationLogPageHasReadPermission(): void
    {
        $payload = (new VueMenuService())->permissionPayload(['*']);
        $actionMarks = array_column($payload['actions'], 'authMark');

        self::assertContains('waimao.page.operation_logs', array_column($payload['pages'], 'authMark'));
        self::assertContains('waimao.page.operation_logs.view', $actionMarks);
    }

    public function testSuperAdminIncludesOrderProfitActions(): void
    {
        $method = new \ReflectionMethod(LegacyRolePermissionMatrixService::class, 'templateCodes');
        $method->setAccessible(true);
        $codes = $method->invoke(new LegacyRolePermissionMatrixService(), 'SUPER_ADMIN');

        foreach (['cw_lirun_add', 'cw_lirun_edit', 'cw_lirun_del', 'cw_lirun_daochu'] as $code) {
            self::assertContains($code, $codes);
        }
    }

    public function testVueMenuDoesNotExposeLegacyHtmlLocations(): void
    {
        $payload = (new VueMenuService())->permissionPayload(['*']);
        $encoded = json_encode($payload['menus'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        self::assertStringNotContainsString('.html', $encoded);
        self::assertStringNotContainsString('/app/admin', $encoded);
        self::assertStringNotContainsString('plugin\\admin', $encoded);
    }
}
