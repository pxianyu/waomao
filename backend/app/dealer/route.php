<?php

declare(strict_types=1);

use app\dealer\controller\api\DealerAccountController;
use app\dealer\controller\api\DealerFinanceController;
use app\dealer\controller\api\DealerOrderController;
use app\dealer\controller\api\DealerPurchaseListController;
use app\dealer\controller\api\DealerQuotationController;
use app\dealer\controller\api\DealerRfqController;
use app\dealer\controller\api\DealerTradeDocumentController;
use app\dealer\middleware\DealerTokenAuthMiddleware;
use app\merchant\controller\api\ProductCatalogController;
use Webman\Route;

// 经销商开通、登录和报价分享可在未签发会话时访问。
Route::post('/api/dealer/auth/login', [DealerAccountController::class, 'login']);
Route::post('/api/dealer/auth/activate', [DealerAccountController::class, 'activate']);
Route::post('/api/dealer/auth/application', [DealerAccountController::class, 'application']);
Route::post('/api/dealer/auth/logout', [DealerAccountController::class, 'logout']);
Route::post('/api/dealer/quotes/shared', [DealerQuotationController::class, 'shared']);
Route::post('/api/dealer/digital-catalogs/shared', [ProductCatalogController::class, 'shared']);

// 交易操作由经销商会话限定账号和渠道，身份从请求上下文读取。
Route::group('/api/dealer', function () {
    Route::get('/profile', [DealerAccountController::class, 'profile']);
    Route::get('/contact', [DealerAccountController::class, 'contact']);
    Route::get('/members', [DealerAccountController::class, 'members']);
    Route::post('/members/save', [DealerAccountController::class, 'saveMember']);
    Route::get('/catalog', [DealerAccountController::class, 'catalog']);
    Route::get('/digital-catalogs', [DealerAccountController::class, 'digitalCatalogs']);
    Route::get('/addresses', [DealerAccountController::class, 'addresses']);
    Route::post('/addresses/save', [DealerAccountController::class, 'addresses']);
    Route::post('/addresses/delete', [DealerAccountController::class, 'addresses']);
    Route::get('/quotes', [DealerQuotationController::class, 'dealerList']);
    Route::post('/quotes/change', [DealerQuotationController::class, 'dealerChange']);
    Route::get('/rfqs', [DealerRfqController::class, 'index']);
    Route::get('/trade-documents', [DealerTradeDocumentController::class, 'index']);
    Route::get('/trade-documents/detail', [DealerTradeDocumentController::class, 'detail']);
    Route::get('/rfqs/meta', [DealerRfqController::class, 'metadata']);
    Route::post('/rfqs', [DealerRfqController::class, 'create']);
    Route::post('/rfqs/message', [DealerRfqController::class, 'message']);
    Route::post('/rfqs/close', [DealerRfqController::class, 'close']);
    Route::post('/rfqs/accept', [DealerRfqController::class, 'accept']);
    Route::get('/cart', [DealerOrderController::class, 'cart']);
    Route::post('/cart', [DealerOrderController::class, 'cart']);
    Route::get('/purchase-lists', [DealerPurchaseListController::class, 'index']);
    Route::post('/purchase-lists', [DealerPurchaseListController::class, 'save']);
    Route::get('/orders', [DealerOrderController::class, 'dealerList']);
    Route::post('/orders/preview', [DealerOrderController::class, 'preview']);
    Route::post('/orders/submit', [DealerOrderController::class, 'submit']);
    Route::get('/orders/shipments', [DealerOrderController::class, 'shipments']);
    Route::post('/orders/receive', [DealerOrderController::class, 'receive']);
    Route::post('/orders/cancel', [DealerOrderController::class, 'cancel']);
    Route::post('/orders/revise', [DealerOrderController::class, 'revise']);
    Route::get('/orders/returns', [DealerOrderController::class, 'returns']);
    Route::post('/orders/returns', [DealerOrderController::class, 'requestReturn']);
    Route::get('/reports', [DealerOrderController::class, 'report']);
    Route::get('/purchase-statistics', [DealerOrderController::class, 'purchaseStatistics']);
    Route::get('/finance/vouchers', [DealerFinanceController::class, 'vouchers']);
    Route::post('/finance/vouchers/register', [DealerFinanceController::class, 'register']);
})->middleware([DealerTokenAuthMiddleware::class]);

