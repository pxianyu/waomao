<?php

declare(strict_types=1);

use app\platform\controller\api\DashboardController;
use app\platform\controller\api\MaintenanceController;
use app\platform\controller\api\MenuController;
use app\platform\controller\api\OperationLogController;
use app\platform\controller\api\PackageController;
use app\platform\controller\api\SettingController;
use app\platform\controller\api\TenantController;
use app\platform\controller\api\UserController;
use app\platform\middleware\PlatformTokenAuthMiddleware;
use Webman\Route;

// 超管入口使用平台令牌和平台权限，租户操作在对应服务中校验目标商户。
Route::group('/api/platform', function (): void {
    Route::get('/user/info', [UserController::class, 'info']);
    Route::get('/system/menus', [MenuController::class, 'index']);
    Route::get('/dashboard', [DashboardController::class, 'index']);
    Route::get('/tenants', [TenantController::class, 'list']);
    Route::get('/tenants/detail', [TenantController::class, 'detail']);
    Route::post('/tenants/save', [TenantController::class, 'save']);
    Route::post('/tenants/status', [TenantController::class, 'status']);
    Route::post('/tenants/package', [TenantController::class, 'package']);
    Route::post('/tenants/reset-password', [TenantController::class, 'resetPassword']);
    Route::post('/tenants/{id}/impersonate', [TenantController::class, 'impersonate']);
    Route::get('/packages', [PackageController::class, 'list']);
    Route::post('/packages/save', [PackageController::class, 'save']);
    Route::post('/packages/delete', [PackageController::class, 'delete']);
    Route::get('/packages/permissions', [PackageController::class, 'permissions']);
    Route::post('/packages/permissions/save', [PackageController::class, 'savePermissions']);
    Route::get('/settings', [SettingController::class, 'detail']);
    Route::post('/settings/save', [SettingController::class, 'save']);
    Route::get('/maintenance/database-status', [MaintenanceController::class, 'databaseStatus']);
    Route::post('/maintenance/database', [MaintenanceController::class, 'database']);
    Route::post('/maintenance/menu', [MaintenanceController::class, 'menu']);
    Route::get('/operation-logs', [OperationLogController::class, 'list']);
})->middleware([PlatformTokenAuthMiddleware::class]);
