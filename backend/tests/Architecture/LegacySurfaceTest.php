<?php

declare(strict_types=1);

namespace Tests\Architecture;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\Support\TestCase;

final class LegacySurfaceTest extends TestCase
{
    public function testLegacyBackendViewDirectoriesAreAbsent(): void
    {
        self::assertDirectoryDoesNotExist(self::backendPath('app/view'));
        self::assertDirectoryDoesNotExist(self::backendPath('app/controller/admin'));
        self::assertDirectoryDoesNotExist(self::backendPath('plugin/admin'));
    }

    public function testBackendRuntimeContainsNoHtmlTemplates(): void
    {
        $htmlFiles = [];
        foreach (['app'] as $directory) {
            $root = self::backendPath($directory);
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));
            foreach ($iterator as $file) {
                if ($file instanceof SplFileInfo && $file->isFile() && in_array(strtolower($file->getExtension()), ['html', 'htm'], true)) {
                    $htmlFiles[] = $file->getPathname();
                }
            }
        }

        self::assertSame([], $htmlFiles, 'Backend HTML templates remain: ' . implode(', ', $htmlFiles));
    }

    public function testRuntimePhpDoesNotReferenceWebmanAdmin(): void
    {
        $matches = [];
        foreach (['app'] as $directory) {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::backendPath($directory)));
            foreach ($iterator as $file) {
                if (!$file instanceof SplFileInfo || !$file->isFile() || strtolower($file->getExtension()) !== 'php') {
                    continue;
                }
                $source = (string)file_get_contents($file->getPathname());
                if (str_contains($source, 'plugin\\admin') || str_contains($source, '/app/admin')) {
                    $matches[] = $file->getPathname();
                }
            }
        }

        self::assertSame([], $matches, 'Legacy Webman Admin references remain: ' . implode(', ', $matches));
    }

    public function testComposerUsesDatabasePackageWithoutAdminUiPackage(): void
    {
        $composer = json_decode((string)file_get_contents(self::backendPath('composer.json')), true, 512, JSON_THROW_ON_ERROR);

        self::assertArrayHasKey('webman/database', $composer['require']);
        self::assertArrayNotHasKey('webman/admin', $composer['require']);
    }

    public function testRetiredRuntimeShellsAreAbsent(): void
    {
        $paths = [
            'app/database/provider/CorePlatformMigrationProvider.php',
            'app/domain/StatusCodes.php',
            'app/model/AdminLoginLog.php',
            'app/model/Menu.php',
            'app/middleware/OperationLogMiddleware.php',
            'app/model/OperationLog.php',
            'app/repository/system/MenuRepository.php',
            'app/repository/system/PermissionRepository.php',
            'app/service/system/MenuService.php',
            'app/service/system/PermissionService.php',
            'app/merchant/repository/payroll',
            'app/merchant/service/payroll',
            'app/merchant/service/parity/LegacyOrderScope.php',
            'app/merchant/service/system/DatabaseMinimalSeederService.php',
            'app/merchant/service/system/DatabaseMinimalResetService.php',
            'app/merchant/service/system/UnitParitySyncService.php',
            'app/merchant/support/crm/TradeDocumentPageRegistry.php',
            'app/merchant/support/masterdata/MasterDataPageRegistry.php',
            'app/merchant/support/procurement/ProcurementPageRegistry.php',
            'app/merchant/support/product/ProductPageRegistry.php',
            'app/merchant/support/workbench/LegacyPageRegistry.php',
            'app/platform/model/ImpersonationToken.php',
        ];

        foreach ([
            'CustomerBaselineParitySeederService.php',
            'CustomerParitySeederService.php',
            'DocTemplateLegacyParitySeederService.php',
            'LegacyFinanceReceivableParitySeederService.php',
            'LegacyParityDemoSeederService.php',
            'LegacyParityDetailSeederService.php',
            'LegacyProcurementParitySeederService.php',
            'LegacyProductParitySeederService.php',
            'LegacySalesOrderFlowParitySeederService.php',
            'LegacySalesOrderParityData.php',
            'LegacySalesOrderParitySeederService.php',
            'LegacyShippingParitySeederService.php',
            'MasterDataDemoSeederService.php',
            'ProductMasterParityData.php',
            'ProductMasterParitySeederService.php',
            'ProductParitySeederService.php',
            'ServiceProviderLegacyParitySeederService.php',
            'SettlementAccountLegacyParitySeederService.php',
            'SystemBaselineParitySeederService.php',
            'SystemManageLegacyParitySeederService.php',
            'SystemParitySeederService.php',
            'SystemSettingLegacyParitySeederService.php',
            'TradeFinanceDemoSeederService.php',
            'TradeFlowDemoSeederService.php',
            'TradeInventoryDemoSeederService.php',
            'TradeOrderDemoSeederService.php',
        ] as $seeder) {
            $paths[] = 'app/merchant/service/system/seeder/' . $seeder;
        }

        foreach ($paths as $path) {
            self::assertFileDoesNotExist(self::backendPath($path));
            self::assertDirectoryDoesNotExist(self::backendPath($path));
        }
    }

    public function testCurrentBusinessQueriesDoNotFilterByLegacyOrderNumbers(): void
    {
        foreach ([
            'app/merchant/model/PurchaseOrder.php',
            'app/merchant/repository/procurement/ProcurementRepository.php',
            'app/merchant/repository/report/ReportDatasetRepository.php',
        ] as $path) {
            $source = (string)file_get_contents(self::backendPath($path));
            self::assertStringNotContainsString('LegacyOrderScope', $source, $path);
            self::assertStringNotContainsString('applyPurchaseOrderListScope', $source, $path);
        }
    }

    public function testCurrentProductRepositoriesDoNotDependOnDeletedDemoData(): void
    {
        foreach ([
            'app/merchant/repository/product/CompetitorRepository.php',
            'app/merchant/repository/product/SupplierRepository.php',
            'app/merchant/repository/product/UnitRepository.php',
        ] as $path) {
            $source = (string)file_get_contents(self::backendPath($path));
            self::assertStringNotContainsString('ProductMasterParityData', $source, $path);
        }
    }

    public function testCurrentConfigurationContainsNoLegacyAdminEndpoints(): void
    {
        $sceneRegistry = (string)file_get_contents(self::backendPath(
            'app/merchant/service/masterdata/legacy_scene_registry.php'
        ));
        $consoleConfig = (string)file_get_contents(self::backendPath('config/plugin/webman/console/app.php'));

        self::assertStringNotContainsString('list_api', $sceneRegistry);
        self::assertStringNotContainsString('/admin/get_', $sceneRegistry);
        self::assertStringNotContainsString('/vendor/webman/admin/', $consoleConfig);
    }
}
