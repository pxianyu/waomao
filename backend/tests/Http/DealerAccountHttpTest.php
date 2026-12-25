<?php

declare(strict_types=1);

namespace Tests\Http;

use app\merchant\model\SystemSetting;
use support\Db;
use Tests\Support\HttpTestCase;
use Tests\Support\TestEnvironment;

final class DealerAccountHttpTest extends HttpTestCase
{
    /** Reject malformed credentials at the form boundary before account lookup. */
    public function testLoginRejectsNonStringCredentials(): void
    {
        [, $response] = $this->json('POST', '/api/dealer/auth/login', [
            'username' => ['dealer'],
            'password' => 'test-only',
        ]);
        self::assertSame(422, $response['code']);
        self::assertSame('账号或密码错误', $response['msg']);
    }

    public function testDealerMemberCanOnlyReadGrantedChannelAndLosesSessionOnDisable(): void
    {
        TestEnvironment::bootWebman();
        $password = 'DealerTest' . bin2hex(random_bytes(6));
        $marker = 'dealer' . bin2hex(random_bytes(6));
        $tenantId = 1;
        $customerId = 0;
        $storeId = 0;
        $transferStoreId = 0;
        $productId = 0;
        $splitProductIds = [];
        $categoryIds = [];
        $brands = [];
        $specTemplateIds = [];
        $internalAttribute = 0;
        $catalogId = 0;
        $selectionCatalogId = 0;
        $directLevelId = 0;
        $storeLevelId = 0;
        $ownerId = 0;
        $ownerRole = 0;
        $rfqEmployeeId = 0;
        $rfqEmployeeRole = 0;
        $transferPermission = Db::table('waimao_package_permissions')->where([
            'package_id' => Db::table('waimao_tenants')->where('id', $tenantId)->value('package_id'),
            'permission_key' => 'waimao.page.custom_list.assign',
        ]);
        $transferAlreadyAllowed = $transferPermission->exists();
        $temporaryPackageGrants = [];
        $creditPackageId = (int)Db::table('waimao_tenants')->where('id', $tenantId)->value('package_id');
        $creditPackageMarks = [
            'waimao.menu.DmsCredit' => 'menu',
            'waimao.page.dealer_credit' => 'page',
            'waimao.page.dealer_credit.view' => 'action',
            'waimao.page.dealer_credit.update' => 'action',
            'waimao.menu.DmsTradeDocuments' => 'menu',
            'waimao.page.dealer_trade_documents' => 'page',
            'waimao.page.dealer_trade_documents.view' => 'action',
            'waimao.page.dealer_trade_documents.create' => 'action',
            'waimao.menu.DmsRebates' => 'menu',
            'waimao.page.dealer_rebates' => 'page',
            'waimao.page.dealer_rebates.view' => 'action',
            'waimao.page.dealer_rebates.create' => 'action',
            'waimao.page.dealer_rebates.update' => 'action',
            'waimao.page.dealer_rebates.export' => 'action',
            'waimao.menu.DmsPromotions' => 'menu',
            'waimao.page.dealer_promotions' => 'page',
            'waimao.page.dealer_promotions.view' => 'action',
            'waimao.page.dealer_promotions.create' => 'action',
            'waimao.page.dealer_promotions.update' => 'action',
            'waimao.menu.DmsCatalogTemplates' => 'menu',
            'waimao.page.product_catalog_templates' => 'page',
            'waimao.page.product_catalog_templates.view' => 'action',
            'waimao.page.product_catalog_templates.create' => 'action',
            'waimao.page.product_catalog_templates.update' => 'action',
            'waimao.page.product_catalog_templates.delete' => 'action',
            'waimao.menu.DmsOperationLogs' => 'menu',
            'waimao.page.operation_logs' => 'page',
            'waimao.page.operation_logs.view' => 'action',
            'waimao.menu.DmsQuoteTemplates' => 'menu',
            'waimao.page.dealer_quote_templates' => 'page',
            'waimao.page.dealer_quote_templates.view' => 'action',
            'waimao.page.dealer_quote_templates.update' => 'action',
        ];
        foreach ($creditPackageMarks as $permissionKey => $permissionType) {
            $grant = ['package_id' => $creditPackageId, 'permission_key' => $permissionKey];
            if (!Db::table('waimao_package_permissions')->where($grant)->exists()) {
                Db::table('waimao_package_permissions')->insert($grant + ['permission_type' => $permissionType]);
                $temporaryPackageGrants[] = $grant;
            }
        }
        $taxSetting = ['tenant_id' => $tenantId, 'setting_key' => 'dealer_tax'];
        $originalTax = Db::table('system_settings')->where($taxSetting)->first(['setting_value']);
        $standardFormatKey = ['tenant_id' => $tenantId, 'setting_key' => \app\dealer\service\sales\DealerQuotationTemplateService::STANDARD_SETTING];
        $originalStandardFormat = Db::table('system_settings')->where($standardFormatKey)->first();
        $catalogDefaultKey = ['tenant_id' => $tenantId, 'setting_key' => \app\merchant\service\product\ProductCatalogTemplateService::DEFAULT_SETTING];
        $originalCatalogDefault = Db::table('system_settings')->where($catalogDefaultKey)->first();
        $afterSalesKey = SystemSetting::DEALER_AFTER_SALES;
        $afterSalesSetting = ['tenant_id' => $tenantId, 'setting_key' => $afterSalesKey];
        $originalAfterSales = Db::table('system_settings')->where($afterSalesSetting)->first();
        $audit = Db::table('operation_logs')->where([
            'module' => 'system_settings', 'action_code' => $afterSalesKey,
            'target_type' => 'tenant', 'target_id' => $tenantId,
        ]);
        $audit->where('id', '>', (int)(clone $audit)->max('id'));
        $session = $this->call('POST', '/api/auth/login', [
            'username' => 'admin', 'password' => getenv('TEST_DEALER_ADMIN_PASSWORD') ?: '111111',
        ]);
        $admin = $session['accessToken'];
        self::assertSame('/waimao/dms-overview/workbench', $session['defaultRoute']);
        $operatorMenu = $this->call('GET', '/api/v3/system/menus', null, $admin);
        self::assertSame('经营总览', $operatorMenu[0]['meta']['title']);
        self::assertNotContains('控制台', array_column(array_column($operatorMenu, 'meta'), 'title'));

        try {
            $customerId = $this->call('POST', '/api/customers/save', ['name_zh' => $marker], $admin)['id'];
            self::assertSame($marker, Db::table('customers')->where(['id' => $customerId, 'tenant_id' => $tenantId])->value('name_zh'));
            $dealerList = '/api/customers?dealer_view=1&keyword=' . $marker;
            self::assertSame([$customerId], array_column($this->call('GET', $dealerList . '&dealer_focus=inactive&dealer_price_level_id=0', null, $admin)['records'], 'id'));
            self::assertContains('电话', array_column($this->call('GET', '/api/customers/meta', null, $admin)['followMethodOptions'], 'label'));
            $this->call('POST', '/api/customers/follow/save', [
                'customer_id' => $customerId, 'follow_method_code' => '电话', 'content' => '经销商需求已确认',
            ], $admin);
            $follow = $this->call('GET', '/api/customers/follow-logs?id=' . $customerId, null, $admin)['items'][0];
            self::assertSame('电话', $follow['follow_method_name']);
            self::assertSame('经销商需求已确认', $follow['content']);
            self::assertSame([], $this->call('GET', $dealerList . '&dealer_focus=follow', null, $admin)['records']);
            foreach (['联系收货人', '核对首单'] as $content) {
                $this->call('POST', '/api/customers/reminder/save', [
                    'customer_id' => $customerId, 'remind_at' => date('Y-m-d') . ' 10:00:00', 'content' => $content,
                ], $admin);
            }
            self::assertSame([$customerId], array_column($this->call('GET', $dealerList . '&dealer_focus=follow', null, $admin)['records'], 'id'));
            $publicApplication = '/api/dealer/auth/application';
            $merchantApplication = '/api/dealer-accounts/application';
            $customerInput = ['customer_id' => $customerId];
            $issue = $customerInput + ['action' => 'issue'];
            $oldCode = $this->call('POST', $merchantApplication, $issue, $admin)['code'];
            $code = $this->call('POST', $merchantApplication, $issue, $admin)['code'];
            self::assertSame(404, $this->json('POST', $publicApplication, ['action' => 'status', 'code' => $oldCode])[1]['code']);
            $apply = ['action' => 'submit', 'code' => $code, 'name' => '测试申请人', 'username' => $marker, 'phone' => '13800000000'];
            $pending = $this->call('POST', $publicApplication, $apply);
            self::assertSame('PENDING', $pending['status']);
            self::assertArrayNotHasKey('phone', $pending);
            self::assertSame($pending, $this->call('POST', $publicApplication, $apply));
            self::assertSame(409, $this->json('POST', $publicApplication, array_replace($apply, ['name' => '其他申请人']))[1]['code']);
            self::assertSame(409, $this->json('POST', $merchantApplication, $issue, $admin)[1]['code']);
            self::assertNotSame(0, $this->json('POST', '/api/dealer/auth/login', ['username' => $marker, 'password' => $password])[1]['code']);
            $application = $this->call('GET', $merchantApplication . '?customer_id=' . $customerId, null, $admin)['records'][0];
            $decision = $customerInput + ['id' => $application['id'], 'action' => 'approve', 'reason' => '经销商信息已核对'];
            self::assertSame(401, $this->json('POST', $merchantApplication, $decision)[0]);
            self::assertSame(409, $this->json('POST', $merchantApplication, array_replace($decision, ['id' => $application['id'] + 1000000]), $admin)[1]['code']);
            Db::table('dealer_applications')->where('id', $application['id'])->update(['expires_at' => '2000-01-01 00:00:00']);
            self::assertSame('PENDING', $this->call('POST', $publicApplication, ['action' => 'status', 'code' => $code])['status']);
            $main = $this->call('POST', $merchantApplication, $decision, $admin);
            $approved = $this->call('POST', $publicApplication, ['action' => 'status', 'code' => $code]);
            self::assertSame('APPROVED', $approved['status']);
            self::assertSame($decision['reason'], $approved['review_reason']);
            self::assertSame(409, $this->json('POST', $merchantApplication, $decision, $admin)[1]['code']);
            $product = (array)Db::table('products')->where(['tenant_id' => $tenantId, 'status' => 1])->whereNull('deleted_at')->first();
            // 测试商品独立建档，避免复制现有规格组中的唯一组合。
            unset($product['id'], $product['custom_attributes'], $product['brand_id'], $product['dealer_sell_scope'], $product['variant_parent_id']);
            $productId = Db::table('products')->insertGetId(array_replace($product, [
                'name_zh' => $marker, 'product_no' => $marker, 'sku_no' => $marker,
                'dealer_standard_price' => '120.0000', 'suggested_retail_price' => '159.0000',
                'dealer_barcode' => 'BAR-' . $marker, 'dealer_min_quantity' => 3,
            ]));
            $storeInput = [
                'name' => $marker, 'mode' => 'INDEPENDENT', 'enabled' => 1, 'manager_id' => 1,
                'product_ids' => [$productId], 'customer_pricing_enabled' => 1,
                'receipt_account' => ['name' => '门店测试收款户', 'bank' => '测试银行', 'number' => '0000008941'],
            ];
            $storeId = $this->call('POST', '/api/stores/save', $storeInput, $admin)['id'];
            $association = ['store_id' => $storeId, 'customer_id' => $customerId, 'reason' => '测试授权门店'];
            $this->call('POST', '/api/channel-customers/save', $association + ['attach_only' => true], $admin);
            $this->call('POST', '/api/channel-customers/save', $association + ['attach_only' => true, 'commission_enabled' => 0, 'remove' => 1], $admin);
            self::assertSame(1, (int)Db::table('sales_store_customers')->where(['tenant_id' => $tenantId, 'store_id' => $storeId, 'customer_id' => $customerId])->value('commission_enabled'));
            $directLevelId = $this->call('POST', '/api/dealer-pricing/levels/save', [
                'store_id' => 0, 'name' => $marker . '直营等级', 'sort' => 1,
            ], $admin)['id'];
            $storeLevelId = $this->call('POST', '/api/dealer-pricing/levels/save', [
                'store_id' => $storeId, 'name' => $marker . '门店等级', 'sort' => 1,
            ], $admin)['id'];
            $statisticsDay = date('Y-m-d');
            $directReport = '/api/dealer-orders/report?from=' . $statisticsDay . '&to=' . $statisticsDay
                . '&customer_id=' . $customerId . '&store_id=0';
            $storeReport = '/api/dealer-orders/report?from=' . $statisticsDay . '&to=' . $statisticsDay
                . '&customer_id=' . $customerId . '&store_id=' . $storeId;
            self::assertSame('商品标准价', $this->call('GET', $directReport, null, $admin)['dealer_levels'][0]['level']);
            self::assertSame('商品标准价', $this->call('GET', $storeReport, null, $admin)['dealer_levels'][0]['level']);
            $this->call('POST', '/api/customers/save', [
                'id' => $customerId, 'name_zh' => $marker, 'dealer_status' => 'ACTIVE',
                'dealer_price_level_id' => $directLevelId,
            ], $admin);
            $this->call('POST', '/api/channel-customers/save', [
                'store_id' => $storeId, 'customer_id' => $customerId, 'level_id' => $storeLevelId,
                'commission_enabled' => 1, 'reason' => '分配门店价格等级',
            ], $admin);
            self::assertSame($marker . '直营等级', $this->call('GET', $directReport, null, $admin)['dealer_levels'][0]['level']);
            $levelRows = $this->call('GET', $dealerList . '&dealer_focus=active&dealer_price_level_id=' . $directLevelId, null, $admin)['records'];
            self::assertSame([$marker . '直营等级'], array_column($levelRows, 'dealer_price_level_name'));
            self::assertSame([], $this->call('GET', $dealerList . '&dealer_price_level_id=0', null, $admin)['records']);
            $customerNo = Db::table('customers')->where(['tenant_id' => $tenantId, 'id' => $customerId])->value('customer_no');
            foreach (['/api/dealer-orders/options', '/api/dealer-quotes/meta'] as $picker) {
                self::assertSame([$customerId], array_column($this->call('GET', $picker . '?store_id=0&keyword=' . $customerNo, null, $admin)['customers'], 'id'));
            }
            self::assertSame($marker . '门店等级', $this->call('GET', $storeReport, null, $admin)['dealer_levels'][0]['level']);
            $this->call('POST', '/api/dealer-pricing/prices/save', [
                'store_id' => $storeId, 'customer_id' => $customerId,
                'items' => [['product_id' => $productId, 'price' => '98.0000']],
            ], $admin);
            $this->call('POST', '/api/dealer/auth/activate', ['invitation' => $main['invitation'], 'password' => $password]);
            [, $replay] = $this->json('POST', '/api/dealer/auth/activate', ['invitation' => $main['invitation'], 'password' => $password]);
            self::assertNotSame(0, $replay['code']);
            $mainToken = $this->call('POST', '/api/dealer/auth/login', ['username' => $marker, 'password' => $password])['token'];
            self::assertSame(403, $this->json('GET', '/api/user/access', null, $mainToken)[0]);
            $child = $this->call('POST', '/api/dealer/members/save', [
                'action' => 'invite', 'username' => $marker . 'staff', 'name' => '员工账号', 'grants' => [$storeId => ['catalog']],
            ], $mainToken);
            $this->call('POST', '/api/dealer/auth/activate', ['invitation' => $child['invitation'], 'password' => $password]);
            $childToken = $this->call('POST', '/api/dealer/auth/login', ['username' => $marker . 'staff', 'password' => $password])['token'];

            $rfqEmployeeId = Db::table('users')->insertGetId([
                'tenant_id' => $tenantId, 'username' => $marker . 'rfqemployee', 'nickname' => '询价验收员工',
                'password' => password_hash($password, PASSWORD_DEFAULT), 'status' => 1,
            ]);
            $rfqEmployeeRole = Db::table('roles')->insertGetId([
                'tenant_id' => $tenantId, 'code' => $marker . 'rfq', 'name' => '询价验收岗位', 'data_scope' => 'ALL', 'status' => 1,
            ]);
            Db::table('user_roles')->insert([
                'tenant_id' => $tenantId, 'role_id' => $rfqEmployeeRole, 'user_id' => $rfqEmployeeId,
            ]);
            Db::table('sales_store_users')->insert([
                'tenant_id' => $tenantId, 'store_id' => $storeId, 'user_id' => $rfqEmployeeId,
            ]);
            $packageId = (int)Db::table('waimao_tenants')->where('id', $tenantId)->value('package_id');
            foreach ([
                'waimao.menu.DmsRfqs',
                'waimao.page.dealer_rfqs', 'waimao.page.dealer_rfqs.view', 'waimao.page.dealer_rfqs.create',
                'waimao.page.dealer_rfqs.update', 'waimao.page.dealer_quotes', 'waimao.page.dealer_quotes.view',
                'waimao.page.dealer_quotes.publish',
            ] as $permission) {
                $grant = ['package_id' => $packageId, 'permission_key' => $permission];
                if (Db::table('waimao_package_permissions')->insertOrIgnore($grant)) {
                    $temporaryPackageGrants[] = $grant;
                }
            }
            $employeeRolePermissions = $this->call('POST', '/api/system/roles/permissions/save', [
                'roleId' => $rfqEmployeeRole,
                'permissions' => [
                    'waimao.page.dealer_rfqs.view', 'waimao.page.dealer_rfqs.create', 'waimao.page.dealer_rfqs.update',
                    'waimao.page.dealer_quotes.view', 'waimao.page.dealer_quotes.publish',
                    'waimao.page.custom_list.view',
                ],
            ], $admin)['permissions'];
            self::assertContains('waimao.page.dealer_rfqs.view', $employeeRolePermissions, json_encode($employeeRolePermissions));
            $rfqEmployeeToken = $this->call('POST', '/api/auth/login', [
                'username' => $marker . 'rfqemployee', 'password' => $password,
            ])['accessToken'];
            $rfqEmployeePermissions = $this->call('GET', '/api/user/info', null, $rfqEmployeeToken)['permissions'];
            self::assertContains('waimao.page.dealer_rfqs.view', $rfqEmployeePermissions, json_encode($rfqEmployeePermissions));

            $rfqInput = [
                'store_id' => $storeId,
                'request_id' => $marker . 'rfq-request',
                'items' => [['product_id' => $productId, 'quantity' => 3]],
                'requested_date' => date('Y-m-d', strtotime('+1 day')),
                'customer_po_no' => $marker . '-PO',
                'delivery_location' => '隔离验收仓库',
                'requirement' => '请确认本次订货交期',
            ];
            $rfq = $this->call('POST', '/api/dealer/rfqs', $rfqInput, $mainToken);
            self::assertSame($rfq, $this->call('POST', '/api/dealer/rfqs', $rfqInput, $mainToken));
            self::assertSame(409, $this->json('POST', '/api/dealer/rfqs', array_replace($rfqInput, [
                'requirement' => '重复请求编号但需求内容不同',
            ]), $mainToken)[1]['code']);
            self::assertSame(404, $this->json('GET', '/api/dealer/rfqs?id=' . $rfq['id'], null, $childToken)[1]['code']);
            $this->call('POST', '/api/dealer/members/save', [
                'action' => 'grant', 'id' => $child['id'],
                'grants' => [$storeId => ['catalog', 'order']],
            ], $mainToken);
            $childOrderToken = $this->call('POST', '/api/dealer/auth/login', [
                'username' => $marker . 'staff', 'password' => $password,
            ])['token'];
            self::assertSame([], $this->call('GET', '/api/dealer/rfqs?keyword=' . $rfqInput['customer_po_no'], null, $childOrderToken)['records']);
            self::assertSame(404, $this->json('GET', '/api/dealer/rfqs?id=' . $rfq['id'], null, $childOrderToken)[1]['code']);
            $this->call('POST', '/api/dealer/members/save', [
                'action' => 'grant', 'id' => $child['id'],
                'grants' => [$storeId => ['catalog']],
            ], $mainToken);
            $childToken = $this->call('POST', '/api/dealer/auth/login', [
                'username' => $marker . 'staff', 'password' => $password,
            ])['token'];
            $directRfq = $this->call('POST', '/api/dealer/rfqs', array_replace($rfqInput, [
                'store_id' => 0, 'request_id' => $marker . 'direct-rfq',
            ]), $mainToken);
            self::assertSame([], $this->call('GET', '/api/dealer-rfqs?store_id=0&keyword=' . $rfqInput['customer_po_no'], null, $rfqEmployeeToken)['records']);
            self::assertSame([$rfq['id']], array_column($this->call('GET', '/api/dealer-rfqs?keyword=' . $rfqInput['customer_po_no'], null, $rfqEmployeeToken)['records'], 'id'));
            self::assertSame(404, $this->json('GET', '/api/dealer-rfqs?id=' . $directRfq['id'], null, $rfqEmployeeToken)[1]['code']);
            $employeeRfqs = $this->call('GET', '/api/dealer-rfqs?store_id=' . $storeId, null, $rfqEmployeeToken);
            self::assertSame([$rfq['id']], array_column($employeeRfqs['records'], 'id'));
            $merchantRfq = $this->call('GET', '/api/dealer-rfqs?id=' . $rfq['id'], null, $rfqEmployeeToken)['rfq'];
            self::assertSame('PENDING', $merchantRfq['status']);
            self::assertSame($rfqInput['customer_po_no'], $merchantRfq['customer_po_no']);
            self::assertSame(1, (int)Db::table('dealer_rfq_items')->where([
                'tenant_id' => $tenantId, 'rfq_id' => $rfq['id'], 'product_id' => $productId,
            ])->count());
            $this->call('POST', '/api/dealer-rfqs/message', [
                'id' => $rfq['id'], 'message' => '本批次可按当前门店价格供货',
            ], $rfqEmployeeToken);
            $rfqQuote = $this->call('POST', '/api/dealer-rfqs/quote', [
                'id' => $rfq['id'],
                'valid_until' => date('Y-m-d', strtotime('+7 days')),
                'terms' => '验收询价正式报价',
                'items' => [['product_id' => $productId, 'unit_price' => '98']],
            ], $rfqEmployeeToken);
            $dealerRfq = $this->call('GET', '/api/dealer/rfqs?id=' . $rfq['id'], null, $mainToken)['rfq'];
            self::assertSame('PUBLISHED', $dealerRfq['current_quote']['status']);
            self::assertSame($rfqQuote['quote_id'], $dealerRfq['current_quote']['id']);
            self::assertSame(3, count($dealerRfq['messages']));
            $quotationRow = Db::table('quotations')->where(['tenant_id' => $tenantId, 'id' => $rfqQuote['quote_id']]);
            $validUntil = $quotationRow->value('valid_until');
            $quotationRow->update(['valid_until' => date('Y-m-d', strtotime('-1 day'))]);
            foreach ([
                ['/api/dealer/rfqs', $mainToken],
                ['/api/dealer-rfqs', $rfqEmployeeToken],
            ] as [$rfqUrl, $token]) {
                $expired = $this->call('GET', $rfqUrl . '?status=EXPIRED&keyword=' . $rfq['id'], null, $token);
                self::assertSame([$rfq['id']], array_column($expired['records'], 'id'));
                self::assertSame('EXPIRED', $expired['records'][0]['status']);
                self::assertSame([], $this->call('GET', $rfqUrl . '?status=QUOTED&keyword=' . $rfq['id'], null, $token)['records']);
                self::assertSame('EXPIRED', $this->call('GET', $rfqUrl . '?id=' . $rfq['id'], null, $token)['rfq']['status']);
            }
            self::assertSame(409, $this->json('POST', '/api/dealer/rfqs/accept', [
                'id' => $rfq['id'], 'quote_id' => $rfqQuote['quote_id'],
            ], $mainToken)[1]['code']);
            $quotationRow->update(['valid_until' => $validUntil]);
            $this->call('POST', '/api/dealer/rfqs/accept', [
                'id' => $rfq['id'], 'quote_id' => $rfqQuote['quote_id'],
            ], $mainToken);
            self::assertSame(409, $this->json('POST', '/api/dealer/rfqs/accept', [
                'id' => $rfq['id'], 'quote_id' => $rfqQuote['quote_id'],
            ], $mainToken)[1]['code']);
            $rfqOrderDraft = [
                'store_id' => $storeId,
                'quote_id' => $rfqQuote['quote_id'],
                'items' => [['product_id' => $productId, 'quantity' => 3]],
            ];
            $rfqOrderPreview = $this->call('POST', '/api/dealer/orders/preview', $rfqOrderDraft, $mainToken);
            $rfqOrderInput = $rfqOrderDraft + [
                'preview_key' => $rfqOrderPreview['preview_key'],
                'request_id' => $marker . 'rfq-order',
                'delivery' => 'PICKUP',
                'recipient' => '验收联系人',
                'phone' => '13800000000',
                'address' => '',
                'remark' => '来自询价的订单',
                'requested_date' => '',
            ];
            $rfqOrder = $this->call('POST', '/api/dealer/orders/submit', $rfqOrderInput, $mainToken);
            self::assertSame($rfqOrder, $this->call('POST', '/api/dealer/orders/submit', $rfqOrderInput, $mainToken));
            $rfqPoOrders = $this->call('GET', '/api/dealer/orders?keyword=' . $rfqInput['customer_po_no'], null, $mainToken)['records'];
            self::assertSame([$rfqOrder['id']], array_column($rfqPoOrders, 'id'));
            self::assertSame($rfqInput['customer_po_no'], $rfqPoOrders[0]['customer_po_no']);
            $convertedRfq = $this->call('GET', '/api/dealer/rfqs?id=' . $rfq['id'], null, $mainToken)['rfq'];
            self::assertSame('CONVERTED', $convertedRfq['status']);
            self::assertSame($rfqOrder['id'], $convertedRfq['order_id']);
            self::assertSame($rfqQuote['quote_id'], (int)Db::table('sales_orders')->where([
                'tenant_id' => $tenantId, 'id' => $rfqOrder['id'], 'customer_id' => $customerId,
            ])->value('quotation_id'));

            self::assertSame(403, $this->json('GET', '/api/dealer/profile', null, $admin)[0]);
            $contactPath = '/api/dealer/contact';
            self::assertSame(401, $this->json('GET', $contactPath)[0]);
            self::assertSame(403, $this->json('GET', $contactPath, null, $admin)[0]);
            self::assertSame(403, $this->json('GET', $contactPath . '?store_id=0', null, $childToken)[1]['code']);
            self::assertSame(403, $this->json('GET', $contactPath . '?store_id=2147483647', null, $mainToken)[1]['code']);
            $storeContact = $this->call('GET', $contactPath . '?store_id=' . $storeId, null, $childToken);
            self::assertSame($marker, $storeContact['channel']);
            self::assertSame(Db::table('users')->where(['tenant_id' => $tenantId, 'id' => 1])->value('nickname'), $storeContact['name']);
            self::assertSame(403, $this->json('GET', '/api/dealer/reports?store_id=' . $storeId, null, $childToken)[1]['code']);
            self::assertSame(403, $this->json('GET', '/api/dealer/reports?statement=1&store_id=' . $storeId, null, $childToken)[1]['code']);
            self::assertSame(403, $this->json('GET', '/api/user/info', null, $mainToken)[0]);
            self::assertSame(403, $this->json('GET', '/api/platform/user/info', null, $mainToken)[0]);
            $direct = '/api/dealer/catalog?store_id=0&product_id=' . $productId;
            $store = '/api/dealer/catalog?store_id=' . $storeId . '&product_id=' . $productId;
            self::assertSame('120.0000', $this->call('GET', $direct, null, $mainToken)['records'][0]['price']);
            self::assertSame(403, $this->json('GET', $direct, null, $childToken)[1]['code']);
            $row = $this->call('GET', $store, null, $childToken)['records'][0];
            self::assertSame('98.0000', $row['price']);
            self::assertSame('159.0000', $row['suggested_retail_price']);
            $cartUrl = '/api/dealer/cart?store_id=' . $storeId . '&details=1';
            self::assertSame(403, $this->json('GET', $cartUrl, null, $childToken)[1]['code']);
            self::assertSame(409, $this->json('POST', '/api/dealer/cart', ['store_id' => $storeId, 'items' => [
                ['product_id' => $productId, 'quantity' => 3],
                ['product_id' => 2147483647, 'quantity' => 1],
            ]], $mainToken)[1]['code']);
            $this->call('POST', '/api/dealer/cart', ['store_id' => $storeId, 'items' => [
                ['product_id' => $productId, 'quantity' => 3],
            ]], $mainToken);
            $cart = $this->call('GET', $cartUrl, null, $mainToken);
            self::assertSame('294.0000', $cart['subtotal']);
            self::assertSame('98.0000', $cart['items'][0]['product']['price']);
            self::assertArrayNotHasKey('price_source', $cart['items'][0]['product']);
            self::assertCount(1, $cart['items']);
            self::assertSame([], $this->call('GET', '/api/dealer/cart?store_id=0', null, $mainToken)['items']);
            $this->call('POST', '/api/dealer/cart', ['store_id' => $storeId, 'items' => []], $mainToken);
            $barcodeHits = $this->call('GET', '/api/dealer/catalog?store_id=' . $storeId . '&keyword=BAR-' . $marker, null, $childToken);
            self::assertSame([$productId], array_column($barcodeHits['records'], 'id'));
            self::assertSame(3, $barcodeHits['records'][0]['dealer_min_quantity']);
            $preview = '/api/dealer/orders/preview';
            $belowMinimum = ['store_id' => $storeId, 'items' => [['product_id' => $productId, 'quantity' => 2]]];
            self::assertStringContainsString('至少订购 3', $this->json('POST', $preview, $belowMinimum, $mainToken)[1]['msg']);
            $belowMinimum['items'][0]['quantity'] = 3;
            self::assertSame('294.0000', $this->call('POST', $preview, $belowMinimum, $mainToken)['total']);

            $promotionUrl = '/api/dealer-promotions';
            $day = date('Y-m-d');
            $promotion = [
                'name' => $marker . '满减', 'store_id' => 0, 'level_id' => $directLevelId,
                'minimum_amount' => '360', 'discount_amount' => '40',
                'start_date' => $day, 'end_date' => $day, 'enabled' => true,
            ];
            self::assertSame(403, $this->json('GET', $promotionUrl, null, $mainToken)[0]);
            self::assertSame(422, $this->json('POST', $promotionUrl . '/save',
                array_replace($promotion, ['level_id' => $storeLevelId]), $admin)[1]['code']);
            $lower = $this->call('POST', $promotionUrl . '/save', array_replace($promotion, [
                'name' => $marker . '低门槛', 'minimum_amount' => '350', 'discount_amount' => '10',
            ]), $admin)['id'];
            $promotionId = $this->call('POST', $promotionUrl . '/save', $promotion, $admin)['id'];
            self::assertSame([$promotionId, $lower], array_column(
                $this->call('GET', $promotionUrl . '?keyword=' . $marker, null, $admin)['records'], 'id'
            ));
            self::assertArrayNotHasKey('promotion', $this->call('POST', $preview, $belowMinimum, $mainToken));
            $priorPreview = $this->call('POST', $preview, [
                'store_id' => 0, 'items' => [['product_id' => $productId, 'quantity' => 3]],
            ], $mainToken);
            self::assertSame($promotionId, $priorPreview['promotion']['id']);
            self::assertSame('320.0000', $priorPreview['total']);

            $creditPolicy = [
                'store_id' => 0, 'customer_id' => $customerId, 'enabled' => 1,
                'credit_limit' => '100', 'payment_terms_days' => 30, 'block_overdue' => 1,
            ];
            $this->call('POST', '/api/dealer-credit/save', $creditPolicy, $admin);
            $creditOrder = [
                'store_id' => 0,
                'items' => [['product_id' => $productId, 'quantity' => 3]],
                'delivery' => 'PICKUP', 'recipient' => '授信验收联系人', 'phone' => '13800000000',
            ];
            $creditPreview = $this->call('POST', $preview, $creditOrder, $mainToken);
            self::assertSame(false, $creditPreview['credit']['can_submit']);
            self::assertSame(409, $this->json('POST', '/api/dealer/orders/submit', $creditOrder + [
                'preview_key' => $creditPreview['preview_key'], 'request_id' => $marker . 'credit-over-limit',
            ], $mainToken)[1]['code']);

            $this->call('POST', $promotionUrl . '/save', array_replace($promotion, [
                'id' => $promotionId, 'discount_amount' => '30',
            ]), $admin);
            self::assertStringContainsString('重新预览', $this->json('POST', '/api/dealer/orders/submit', $creditOrder + [
                'preview_key' => $priorPreview['preview_key'], 'request_id' => $marker . 'promotion-stale',
            ], $mainToken)[1]['msg']);
            $this->call('POST', $promotionUrl . '/save', $promotion + ['id' => $promotionId], $admin);
            $creditPolicy['credit_limit'] = '330';
            $this->call('POST', '/api/dealer-credit/save', $creditPolicy, $admin);
            $discounted = $this->call('POST', $preview, $creditOrder, $mainToken);
            self::assertTrue($discounted['credit']['can_submit']);
            $discountedId = $this->call('POST', '/api/dealer/orders/submit', $creditOrder + [
                'preview_key' => $discounted['preview_key'], 'request_id' => $marker . 'promotion',
            ], $mainToken)['id'];
            foreach ([$promotionId, $lower] as $activityId) {
                Db::table('dealer_promotions')->where(['tenant_id' => $tenantId, 'id' => $activityId])->update(['enabled' => 0]);
            }
            $discountedOrder = Db::table('sales_orders')->where(['tenant_id' => $tenantId, 'id' => $discountedId])->first();
            self::assertSame('320.0000', $discountedOrder->final_amount);
            self::assertSame('40.0000', $discountedOrder->discount_amount);
            self::assertSame($promotion['name'], json_decode($discountedOrder->dealer_order_snapshot, true, flags: JSON_THROW_ON_ERROR)['promotion']['name']);
            $this->call('POST', '/api/dealer-orders/reject', ['id' => $discountedId, 'reason' => '验收释放授信'], $admin);

            $creditPolicy['credit_limit'] = '500';
            $this->call('POST', '/api/dealer-credit/save', $creditPolicy, $admin);
            $creditPreview = $this->call('POST', $preview, $creditOrder, $mainToken);
            self::assertSame(true, $creditPreview['credit']['can_submit']);
            $creditOrderResult = $this->call('POST', '/api/dealer/orders/submit', $creditOrder + [
                'preview_key' => $creditPreview['preview_key'], 'request_id' => $marker . 'credit-in-limit',
            ], $mainToken);
            $creditSnapshot = Db::table('sales_orders')->where(['tenant_id' => $tenantId, 'id' => $creditOrderResult['id']])
                ->value('dealer_order_snapshot');
            self::assertSame(true, json_decode($creditSnapshot, true, flags: JSON_THROW_ON_ERROR)['credit']['enabled']);
            $creditRows = $this->call('GET', '/api/dealer-credit?store_id=0&page=1&limit=20', null, $admin)['items'];
            $creditRow = current(array_filter($creditRows, static fn (array $item): bool => $item['customer_id'] === $customerId));
            self::assertNotFalse($creditRow);
            self::assertSame($creditPreview['total'], $creditRow['pending_amount']);
            self::assertSame('140.0000', $creditRow['available_amount']);
            $creditPolicy['credit_limit'] = '1000000';
            $this->call('POST', '/api/dealer-credit/save', $creditPolicy, $admin);
            $creditGuardPreview = $this->call('POST', $preview, $creditOrder, $mainToken);
            $creditGuardOrder = $this->call('POST', '/api/dealer/orders/submit', array_replace($creditOrder, [
                'preview_key' => $creditGuardPreview['preview_key'], 'request_id' => $marker . 'credit-overdue-confirm',
            ]), $mainToken);

            self::assertArrayNotHasKey('dealer_standard_price', $row);
            self::assertArrayNotHasKey('purchase_price', $row);
            self::assertSame(403, $this->json('GET', '/api/dealer/members', null, $childToken)[1]['code']);
            $priceScope = ['store_id' => $storeId, 'customer_id' => $customerId];
            $priceUrl = '/api/dealer-pricing/prices?store_id=' . $storeId . '&customer_id=' . $customerId;
            $today = date('Y-m-d');
            $tomorrow = date('Y-m-d', strtotime('+1 day'));
            $current = $this->call('GET', $priceUrl, null, $admin)['records'][0];
            $futurePrice = $priceScope + ['items' => [['product_id' => $productId, 'price' => '102', 'starts_on' => $tomorrow]]];
            self::assertSame(409, $this->json('POST', '/api/dealer-pricing/prices/save', $futurePrice, $admin)[1]['code']);
            $this->call('POST', '/api/dealer-pricing/prices/save', $priceScope + ['items' => [[
                'product_id' => $productId, 'price' => '98', 'version_id' => $current['version_id'], 'ends_on' => $today,
            ]]], $admin);
            $this->call('POST', '/api/dealer-pricing/prices/save', $futurePrice, $admin);
            self::assertSame('102.0000', $this->call('GET', $priceUrl . '&on=' . $tomorrow, null, $admin)['records'][0]['effective_price']);
            self::assertSame('98.0000', $this->call('GET', $store, null, $childToken)['records'][0]['price']);
            $address = $this->call('POST', '/api/dealer/addresses/save', [
                'store_id' => 0, 'recipient' => '测试联系人', 'phone' => '13800000000', 'address' => '隔离测试地址',
            ], $mainToken);
            $addresses = $this->call('GET', '/api/dealer/addresses?store_id=0&checkout=true', null, $mainToken)['items'];
            self::assertSame($address['id'], $addresses[0]['id']);
            $assistedAddresses = $this->call(
                'GET', '/api/dealer-orders/options?kind=addresses&store_id=0&customer_id=' . $customerId, null, $admin
            )['addresses'];
            self::assertSame($addresses, $assistedAddresses);
            $addressOptions = '/api/dealer-orders/options?kind=addresses&store_id=0&customer_id=' . $customerId;
            self::assertSame(403, $this->json('GET', $addressOptions, null, $mainToken)[0]);
            self::assertSame(403, $this->json('GET', $addressOptions . '99999', null, $admin)[1]['code']);
            self::assertSame(403, $this->json('GET', '/api/dealer/addresses?store_id=' . $storeId . '&checkout=true', null, $childToken)[1]['code']);

            $attachment = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jExsAAAAASUVORK5CYII=';
            $voucherPath = '/api/dealer/finance/vouchers';
            $storeVouchers = $voucherPath . '?store_id=' . $storeId;
            $receiptAccount = $this->call('GET', $storeVouchers, null, $mainToken)['receipt_account'];
            self::assertSame('0000008941', $receiptAccount['number']);
            self::assertNotSame($receiptAccount, $this->call('GET', $voucherPath . '?store_id=0', null, $mainToken)['receipt_account']);
            self::assertSame(403, $this->json('GET', $storeVouchers, null, $childToken)[1]['code']);
            $directVouchers = $voucherPath . '?store_id=0';
            $directReceipt = $this->call('GET', $directVouchers, null, $mainToken)['receipt_account'];
            $prepaid = $this->call('POST', $voucherPath . '/register', [
                'store_id' => 0, 'amount' => '15', 'payment_date' => $today, 'reference' => $marker . '-advance',
                'receipt_account_key' => $directReceipt['key'] ?? null,
            ], $mainToken)['id'];
            $this->call('POST', '/api/dealer-finance/vouchers/review', [
                'id' => $prepaid, 'action' => 'confirm', 'reason' => '核实首单前预付款',
            ], $admin);
            self::assertSame('15.0000', $this->call('GET', $directVouchers, null, $mainToken)['unallocated']);
            $voucherInput = [
                'store_id' => $storeId, 'amount' => '12.34', 'payment_date' => $today,
                'reference' => $marker, 'attachment' => $attachment, 'receipt_account_key' => $receiptAccount['key'],
            ];
            $voucher = $this->call('POST', $voucherPath . '/register', $voucherInput, $mainToken);
            $storeInput['receipt_account']['number'] = '0000001098';
            $this->call('POST', '/api/stores/save', $storeInput + ['id' => $storeId], $admin);
            self::assertSame($voucher, $this->call('POST', $voucherPath . '/register', $voucherInput, $mainToken));
            $stale = array_replace($voucherInput, ['reference' => $marker . '-stale']);
            self::assertSame(409, $this->json('POST', $voucherPath . '/register', $stale, $mainToken)[1]['code']);
            $vouchers = $this->call('GET', $storeVouchers, null, $mainToken);
            self::assertSame('0000001098', $vouchers['receipt_account']['number']);
            self::assertEquals($receiptAccount, $vouchers['records'][0]['receipt_account']);
            self::assertSame('12.3400', $vouchers['pending_amount']);
            self::assertEquals(0, $vouchers['unallocated']);
            self::assertTrue((bool)$vouchers['records'][0]['has_attachment']);
            self::assertArrayNotHasKey('attachment', $vouchers['records'][0]);
            $attachmentQuery = '&attachment_id=' . $voucher['id'];
            $attachmentPath = $voucherPath . '?store_id=' . $storeId . $attachmentQuery;
            self::assertSame($attachment, $this->call('GET', $attachmentPath, null, $mainToken)['attachment']);
            self::assertSame(403, $this->json('GET', $attachmentPath, null, $childToken)[1]['code']);
            self::assertSame(404, $this->json('GET', $voucherPath . '?store_id=0' . $attachmentQuery, null, $mainToken)[1]['code']);
            [, $invalid] = $this->json('POST', $voucherPath . '/register', array_replace($voucherInput, [
                'attachment' => 'data:image/png;base64,' . base64_encode('not an image'),
            ]), $mainToken);
            self::assertNotSame(0, $invalid['code']);

            $this->call('POST', '/api/dealer/members/save', ['id' => $child['id'], 'action' => 'disable'], $mainToken);
            self::assertSame(401, $this->json('GET', '/api/dealer/profile', null, $childToken)[0]);
            self::assertTrue($this->call('GET', '/api/dealer/profile', null, $mainToken)['isMain']);

            $ownerId = Db::table('users')->insertGetId([
                'tenant_id' => $tenantId, 'username' => $marker . 'owner', 'nickname' => '接手员工',
                'password' => password_hash($password, PASSWORD_DEFAULT), 'status' => 0,
            ]);
            $transferPath = '/api/customers/batch/owner';
            $transfer = ['ids' => (string)$customerId, 'owner_user_id' => $ownerId, 'reason' => '直营客户移交'];
            self::assertSame(403, $this->json('POST', $transferPath, $transfer, $mainToken)[0]);
            if (!$transferAlreadyAllowed) {
                self::assertSame(403, $this->json('POST', $transferPath, $transfer, $admin)[0]);
                $transferPermission->insert([
                    'package_id' => Db::table('waimao_tenants')->where('id', $tenantId)->value('package_id'),
                    'permission_key' => 'waimao.page.custom_list.assign',
                ]);
            }
            self::assertStringContainsString('启用的员工', $this->json('POST', $transferPath, $transfer, $admin)[1]['msg']);
            Db::table('users')->where(['tenant_id' => $tenantId, 'id' => $ownerId])->update(['status' => 1]);
            self::assertSame(403, $this->json('POST', $transferPath,
                array_replace($transfer, ['ids' => $customerId . ',2147483647']), $admin)[1]['code']);
            self::assertSame(1, (int)Db::table('customers')->where('id', $customerId)->value('owner_user_id'));
            $order = ['store_id' => 0, 'items' => [['product_id' => $productId, 'quantity' => 3]]];
            $order += ['preview_key' => $this->call('POST', $preview, $order, $mainToken)['preview_key'],
                'delivery' => 'PICKUP', 'recipient' => '隔离测试', 'phone' => '13800000000'];
            $this->call('POST', '/api/dealer/cart', ['store_id' => 0, 'items' => [
                ['product_id' => $productId, 'quantity' => 7],
            ]], $mainToken);
            $customerPo = strtoupper($marker) . '-DIRECT';
            $withPo = $order + ['request_id' => $marker . 'before', 'customer_po_no' => '  ' . $customerPo . '  '];
            self::assertSame(422, $this->json('POST', '/api/dealer/orders/submit',
                array_replace($withPo, ['customer_po_no' => str_repeat('P', 121)]), $mainToken)[1]['code']);
            $before = $this->call('POST', '/api/dealer/orders/submit', $withPo, $mainToken)['id'];
            self::assertSame($before, $this->call('POST', '/api/dealer/orders/submit', $withPo, $mainToken)['id']);
            self::assertSame(409, $this->json('POST', '/api/dealer/orders/submit',
                array_replace($withPo, ['customer_po_no' => $customerPo . '-2']), $mainToken)[1]['code']);
            $foundPo = $this->call('GET', '/api/dealer-orders?keyword=' . $customerPo, null, $admin)['records'];
            self::assertSame([$before], array_column($foundPo, 'id'));
            self::assertSame($customerPo, $foundPo[0]['customer_po_no']);
            [$orderExportStatus, $orderCsv] = $this->request('GET', '/api/dealer-orders/export?format=csv&keyword=' . $customerPo,
                ['Authorization' => 'Bearer ' . $admin]);
            self::assertSame(200, $orderExportStatus);
            self::assertStringContainsString($customerPo, $orderCsv);
            self::assertSame([['product_id' => $productId, 'quantity' => 4]], $this->call('GET', '/api/dealer/cart?store_id=0', null, $mainToken)['items']);
            $this->call('POST', '/api/dealer/cart', ['store_id' => 0, 'items' => []], $mainToken);
            self::assertSame(1, $this->call('POST', $transferPath, $transfer, $admin)['updated_count']);
            Db::table('users')->where(['tenant_id' => $tenantId, 'id' => $ownerId])->update(['mobile' => '13800001234']);
            self::assertSame([
                'channel' => '厂家直营',
                'name' => Db::table('users')->where(['tenant_id' => $tenantId, 'id' => $ownerId])->value('nickname'),
                'phone' => '13800001234',
            ], $this->call('GET', $contactPath . '?store_id=0', null, $mainToken));
            self::assertSame(0, $this->call('POST', $transferPath, $transfer, $admin)['updated_count']);
            $after = $this->call('POST', '/api/dealer/orders/submit', $order + ['request_id' => $marker . 'after'], $mainToken)['id'];
            foreach ([$before => 1, $after => $ownerId] as $orderId => $expectedOwner) {
                $snapshot = Db::table('sales_orders')->where(['tenant_id' => $tenantId, 'id' => $orderId])->first();
                self::assertSame($expectedOwner, (int)$snapshot->owner_user_id);
                self::assertSame($expectedOwner, (int)json_decode($snapshot->dealer_order_snapshot, true)['customer_owner_id']);
            }
            $history = $this->call('GET', '/api/customers/overview?id=' . $customerId, null, $admin)['owner_transfers'];
            self::assertCount(1, $history);
            self::assertSame('直营客户移交', $history[0]['reason']);
            self::assertSame('接手员工', $history[0]['owner']);

            $storeOrder = array_replace($order, ['store_id' => $storeId]);
            $storeOrder['preview_key'] = $this->call('POST', $preview, $storeOrder, $mainToken)['preview_key'];
            $id = $this->call('POST', '/api/dealer/orders/submit',
                $storeOrder + ['request_id' => $marker . 'independent'], $mainToken)['id'];
            $stock = ['tenant_id' => $tenantId, 'store_id' => $storeId, 'product_id' => $productId,
                'source_type' => 'TEST', 'occurred_at' => date('Y-m-d H:i:s')];
            Db::table('dealer_store_stock_ledgers')->insert($stock + ['source_id' => 1, 'change_qty' => 3]);
            $this->call('POST', '/api/dealer-orders/confirm', ['id' => $id], $admin);
            $shipped = $this->call('POST', '/api/dealer-orders/ship', [
                'id' => $id, 'request_id' => $marker . 'shipment', 'items' => $storeOrder['items'],
            ], $admin)['id'];
            $documents = '/api/dealer-trade-documents';
            $dealerDocuments = '/api/dealer/trade-documents';
            $source = $this->call('GET', $documents . '/sources?order_id=' . $id, null, $admin);
            self::assertSame([$shipped], array_column($source['shipments'], 'id'));
            $documentForm = ['order_id' => $id, 'type' => 'PI', 'locale' => 'en-US', 'currency' => 'USD',
                'exchange_rate' => '7', 'customer_po_no' => 'PO-TRADE-123', 'terms' => 'FOB Shanghai'];
            $ordersBefore = Db::table('sales_orders')->where('id', $id)->first();
            $billBefore = Db::table('receivables')->where(['tenant_id' => $tenantId, 'source_type' => 'DEALER_SHIPMENT', 'source_id' => $shipped])->first();
            $stockBefore = Db::table('dealer_store_stock_ledgers')->where(['tenant_id' => $tenantId, 'store_id' => $storeId])->count();
            $commissionBefore = Db::table('dealer_commission_events')->where(['tenant_id' => $tenantId, 'order_id' => $id])->count();
            $pi = $this->call('POST', $documents . '/issue', $documentForm, $admin)['id'];
            self::assertSame(409, $this->json('POST', $documents . '/issue', $documentForm, $admin)[1]['code']);
            self::assertSame(422, $this->json('POST', $documents . '/issue', array_replace($documentForm, ['type' => 'INV', 'shipment_id' => $shipped + 999999]), $admin)[1]['code']);
            $invoice = $this->call('POST', $documents . '/issue', array_replace($documentForm, ['type' => 'INV', 'shipment_id' => $shipped]), $admin)['id'];
            $packing = $this->call('POST', $documents . '/issue', array_replace($documentForm, ['type' => 'PL', 'shipment_id' => $shipped]), $admin)['id'];
            $billDocument = $this->call('GET', $dealerDocuments . '/detail?id=' . $invoice, null, $mainToken)['document'];
            self::assertSame([$shipped, 'PO-TRADE-123', 3, '42.00'], [
                $billDocument['shipment_id'], $billDocument['customer_po_no'], $billDocument['items'][0]['quantity'], $billDocument['total'],
            ]);
            $packingDocument = $this->call('GET', $dealerDocuments . '/detail?id=' . $packing, null, $mainToken)['document'];
            self::assertArrayNotHasKey('unit_price', $packingDocument['items'][0]);
            self::assertSame(3, $packingDocument['items'][0]['quantity']);
            $this->call('POST', '/api/dealer/members/save', ['id' => $child['id'], 'action' => 'enable'], $mainToken);
            $catalogOnlyToken = $this->call('POST', '/api/dealer/auth/login', [
                'username' => $marker . 'staff', 'password' => $password,
            ])['token'];
            self::assertSame(404, $this->json('GET', $dealerDocuments . '/detail?id=' . $pi, null, $catalogOnlyToken)[1]['code']);
            $this->call('POST', '/api/dealer/members/save', ['id' => $child['id'], 'action' => 'disable'], $mainToken);
            self::assertSame(403, $this->json('POST', $documents . '/issue', $documentForm, $mainToken)[0]);
            self::assertSame(3, $this->call('GET', $dealerDocuments . '?keyword=' . $ordersBefore->sales_no . '&limit=1', null, $mainToken)['total']);
            [$pdfStatus, $pdf] = $this->request('GET', $dealerDocuments . '/detail?id=' . $invoice . '&format=pdf',
                ['Authorization' => 'Bearer ' . $mainToken]);
            self::assertSame(200, $pdfStatus);
            self::assertStringStartsWith('%PDF-', $pdf);
            self::assertEquals($ordersBefore, Db::table('sales_orders')->where('id', $id)->first());
            self::assertEquals($billBefore, Db::table('receivables')->where(['tenant_id' => $tenantId, 'source_type' => 'DEALER_SHIPMENT', 'source_id' => $shipped])->first());
            self::assertSame($stockBefore, Db::table('dealer_store_stock_ledgers')->where(['tenant_id' => $tenantId, 'store_id' => $storeId])->count());
            self::assertSame($commissionBefore, Db::table('dealer_commission_events')->where(['tenant_id' => $tenantId, 'order_id' => $id])->count());
            $returnPath = '/api/dealer/orders/returns';
            $changePath = '/api/dealer-orders/returns/change';
            $case = ['order_id' => $id, 'shipment_id' => $shipped, 'request_id' => $marker . 'short',
                'kind' => 'SHORT', 'reason' => '收到两件，缺一件', 'items' => [['product_id' => $productId, 'quantity' => 1]]];
            $settingsPath = '/api/system/settings/after-sales';
            $disableAfterSales = [$afterSalesKey => '0'];
            $enableAfterSales = [$afterSalesKey => '1'];
            self::assertSame(403, $this->json('POST', $settingsPath, $disableAfterSales, $mainToken)[0]);
            self::assertSame(422, $this->json('POST', $settingsPath, [$afterSalesKey => true], $admin)[1]['code']);
            $this->call('POST', $settingsPath, $disableAfterSales, $admin);
            $disabledProfile = $this->call('GET', '/api/dealer/profile', null, $mainToken);
            self::assertFalse($disabledProfile['afterSalesEnabled']);
            self::assertFalse($disabledProfile['afterSalesVisible']);
            self::assertSame(409, $this->json('POST', $returnPath, $case, $mainToken)[1]['code']);
            $this->call('POST', $settingsPath, $enableAfterSales, $admin);
            self::assertTrue($this->call('GET', '/api/dealer/profile', null, $mainToken)['afterSalesVisible']);
            $returnId = $this->call('POST', $returnPath, $case, $mainToken)['id'];
            $staffReturns = '/api/dealer-orders/returns';
            $pending = $this->call('GET', $staffReturns . '?status=PENDING', null, $admin)['records'];
            self::assertContains($returnId, array_column($pending, 'id'));
            $salesNo = (string)Db::table('sales_orders')->where(['tenant_id' => $tenantId, 'id' => $id])->value('sales_no');
            $ownReturns = $returnPath . '?status=PROCESSING&month=' . date('Y-m');
            $found = $this->call('GET', $ownReturns . '&keyword=' . $salesNo, null, $mainToken);
            self::assertSame(1, $found['total']);
            self::assertSame([$returnId, $salesNo, 'PENDING'], [
                $found['records'][0]['id'], $found['records'][0]['sales_no'], $found['records'][0]['status'],
            ]);
            self::assertSame([$returnId], array_column($this->call('GET', $ownReturns . '&keyword=' . $marker, null, $mainToken)['records'], 'id'));
            self::assertSame(0, $this->call('GET', $returnPath . '?status=COMPLETED&keyword=' . $salesNo, null, $mainToken)['total']);
            self::assertSame('请选择有效的售后状态', $this->json('GET', $returnPath . '?status=INVALID', null, $mainToken)[1]['msg']);
            self::assertSame(401, $this->request('GET', $returnPath)[0]);
            self::assertSame(403, $this->json('GET', $returnPath . '?keyword=' . $salesNo, null, $admin)[0]);
            [$unauthorizedStatus] = $this->request('GET', $staffReturns . '/export');
            self::assertSame(401, $unauthorizedStatus);
            [$dealerStatus] = $this->request('GET', $staffReturns . '/export', ['Authorization' => 'Bearer ' . $mainToken]);
            self::assertSame(403, $dealerStatus);
            [$returnExportStatus, $returnWorkbook] = $this->request('GET', $staffReturns . '/export?status=PENDING&month=' . date('Y-m') . '&keyword=' . $salesNo,
                ['Authorization' => 'Bearer ' . $admin]);
            self::assertSame(200, $returnExportStatus);
            $returnWorkbookPath = tempnam(sys_get_temp_dir(), 'waimao-return-');
            file_put_contents($returnWorkbookPath, $returnWorkbook);
            $returnArchive = new \ZipArchive();
            try {
                self::assertTrue($returnArchive->open($returnWorkbookPath));
                $returnSheet = $returnArchive->getFromName('xl/worksheets/sheet1.xml');
                self::assertIsString($returnSheet);
                self::assertStringContainsString('售后编号', $returnSheet);
                self::assertStringContainsString((string)$returnId, $returnSheet);
                self::assertStringContainsString($salesNo, $returnSheet);
                self::assertStringContainsString('收到两件，缺一件', $returnSheet);
                self::assertStringContainsString('少发补货', $returnSheet);
                self::assertStringContainsString('待审核', $returnSheet);
            } finally {
                if ($returnArchive->filename !== '') {
                    $returnArchive->close();
                }
                unlink($returnWorkbookPath);
            }
            $this->call('POST', $changePath, ['id' => $returnId, 'action' => 'approve', 'reason' => '核实少发'], $admin);
            $pending = $this->call('GET', $staffReturns . '?status=PENDING', null, $admin)['records'];
            self::assertNotContains($returnId, array_column($pending, 'id'));
            $details = $this->call('GET', $staffReturns . '?order_id=' . $id, null, $admin);
            self::assertSame($returnId, $details['items'][0]['id']);
            self::assertSame('REPLACEMENT_PENDING', $details['items'][0]['status']);
            $grant = [
                'package_id' => Db::table('waimao_tenants')->where('id', $tenantId)->value('package_id'),
                'permission_key' => 'waimao.page.dealer_orders.create_return',
            ];
            $assisted = array_replace($case, ['request_id' => $marker . 'assisted-return', 'reason' => '厂家代办售后']);
            self::assertSame(401, $this->json('POST', $staffReturns, $assisted)[0]);
            self::assertSame(403, $this->json('POST', $staffReturns, $assisted, $mainToken)[0]);
            if (Db::table('waimao_package_permissions')->insertOrIgnore($grant)) {
                $temporaryPackageGrants[] = $grant;
            }
            $assistedId = $this->call('POST', $staffReturns, $assisted, $admin)['id'];
            self::assertSame($assistedId, $this->call('POST', $staffReturns, $assisted, $admin)['id']);
            $stored = Db::table('dealer_returns')->where(['tenant_id' => $tenantId, 'id' => $assistedId])->first();
            self::assertSame(0, $stored->dealer_user_id);
            self::assertSame('applied_by_staff', json_decode($stored->history, true, flags: JSON_THROW_ON_ERROR)[0]['action']);
            $twoCases = $this->call('GET', $staffReturns . '?status=PROCESSING&keyword=' . $salesNo, null, $admin);
            self::assertSame([$assistedId, $returnId], array_column($twoCases['records'], 'id'));
            self::assertSame([$marker, $marker], array_column($twoCases['records'], 'customer'));
            $exactReturn = $this->call('GET', $staffReturns . '?kind=SHORT&keyword=' . urlencode('#' . $assistedId), null, $admin);
            self::assertSame([$assistedId], array_column($exactReturn['records'], 'id'));
            self::assertSame(['ASSISTED'], array_column($exactReturn['records'], 'source'));
            self::assertSame(0, $this->call('GET', $staffReturns . '?kind=RETURN&keyword=' . urlencode('#' . $assistedId), null, $admin)['total']);
            self::assertSame([$assistedId], array_column($this->call('GET', $returnPath . '?status=PENDING&keyword=' . $salesNo, null, $mainToken)['records'], 'id'));
            $this->call('POST', $settingsPath, $disableAfterSales, $admin);
            $profile = $this->call('GET', '/api/dealer/profile', null, $mainToken);
            self::assertFalse($profile['afterSalesEnabled']);
            self::assertTrue($profile['afterSalesVisible']);
            $staffProfile = $this->call('GET', '/api/user/info', null, $admin);
            self::assertFalse($staffProfile['afterSalesEnabled']);
            self::assertTrue($staffProfile['afterSalesVisible']);
            self::assertSame($returnId, $this->call('POST', $returnPath, $case, $mainToken)['id']);
            self::assertSame($assistedId, $this->call('POST', $staffReturns, $assisted, $admin)['id']);
            $fresh = array_replace($case, ['request_id' => $marker . 'closed']);
            foreach ([[$returnPath, $mainToken], [$staffReturns, $admin]] as [$path, $token]) {
                $response = $this->json('POST', $path, $fresh, $token)[1];
                self::assertSame(409, $response['code']);
                self::assertStringContainsString('关闭新增售后', $response['msg']);
            }
            self::assertFalse(Db::table('dealer_returns')->where(['tenant_id' => $tenantId, 'request_id' => $fresh['request_id']])->exists());
            $this->call('POST', $changePath, ['id' => $assistedId, 'action' => 'reject', 'reason' => '复核后拒绝'], $admin);
            $replacement = ['id' => $returnId, 'action' => 'replace', 'reason' => '按批准数量补发',
                'carrier' => '测试快递', 'tracking_no' => $marker];
            self::assertSame(409, $this->json('POST', $changePath, $replacement, $admin)[1]['code']);
            Db::table('dealer_store_stock_ledgers')->insert($stock + ['source_id' => 2, 'change_qty' => 1]);
            $this->call('POST', $changePath, $replacement, $admin);
            $this->call('POST', $changePath, $replacement, $admin);
            self::assertSame(409, $this->json('POST', $changePath,
                array_replace($replacement, ['tracking_no' => '冲突运单']), $admin)[1]['code']);
            $shipments = $this->call('GET', '/api/dealer/orders/shipments?id=' . $id, null, $mainToken)['items'];
            self::assertCount(2, $shipments);
            self::assertSame($returnId, $shipments[1]['replacement_return_id']);
            $shipmentExport = '/api/dealer-orders/export?document=shipments&keyword=' . $salesNo;
            [$exportStatus, $exported] = $this->request('GET', $shipmentExport, ['Authorization' => 'Bearer ' . $admin]);
            self::assertSame(200, $exportStatus);
            self::assertStringStartsWith("\xEF\xBB\xBF", $exported);
            $csvStream = fopen('php://temp', 'r+');
            fwrite($csvStream, substr($exported, 3));
            rewind($csvStream);
            $csv = [];
            while (($row = fgetcsv($csvStream, escape: '')) !== false) {
                $csv[] = $row;
            }
            fclose($csvStream);
            self::assertCount(3, $csv, $exported);
            self::assertSame([$salesNo, $salesNo], array_column(array_slice($csv, 1), 0));
            self::assertSame(['补发', '发货'], array_column(array_slice($csv, 1), 4));
            self::assertSame(['1', '3'], array_column(array_slice($csv, 1), 12));
            [$xlsxStatus, $workbook] = $this->request('GET', $shipmentExport . '&format=xlsx', ['Authorization' => 'Bearer ' . $admin]);
            self::assertSame(200, $xlsxStatus);
            $workbookPath = tempnam(sys_get_temp_dir(), 'waimao-shipment-');
            file_put_contents($workbookPath, $workbook);
            $archive = new \ZipArchive();
            try {
                self::assertTrue($archive->open($workbookPath));
                $sheet = $archive->getFromName('xl/worksheets/sheet1.xml');
                self::assertIsString($sheet);
                self::assertStringContainsString('订单编号', $sheet);
                self::assertSame(2, substr_count($sheet, $salesNo));
                self::assertStringContainsString('<pane', $sheet);
            } finally {
                if ($archive->filename !== '') {
                    $archive->close();
                }
                unlink($workbookPath);
            }
            self::assertSame(403, $this->request('GET', $shipmentExport, ['Authorization' => 'Bearer ' . $mainToken])[0]);
            self::assertEquals(0, Db::table('dealer_store_stock_ledgers')->where([
                'tenant_id' => $tenantId, 'store_id' => $storeId, 'product_id' => $productId,
            ])->sum('change_qty'));
            $bill = Db::table('receivables')->where(['tenant_id' => $tenantId, 'source_type' => 'DEALER_SHIPMENT']);
            self::assertFalse((clone $bill)->where('source_id', $shipments[1]['id'])->exists());
            self::assertFalse(Db::table('dealer_commission_events')->where([
                'tenant_id' => $tenantId, 'order_id' => $id, 'shipment_id' => $shipments[1]['id'],
            ])->exists());
            self::assertSame('DEALER_COMPLETED', $this->call('POST', '/api/dealer/orders/receive',
                ['id' => $id, 'shipment_id' => $shipped], $mainToken)['status']);
            $this->call('POST', '/api/dealer/orders/receive', ['id' => $id, 'shipment_id' => $shipments[1]['id']], $mainToken);
            $returnRows = $this->call('GET', $returnPath . '?order_id=' . $id, null, $mainToken)['items'];
            self::assertSame('COMPLETED', array_column($returnRows, 'status', 'id')[$returnId]);
            $this->call('POST', $settingsPath, $enableAfterSales, $admin);
            $lastAudit = (clone $audit)->orderByDesc('id')->first();
            self::assertSame($staffProfile['userId'], $lastAudit->user_id);
            self::assertSame(['previous' => '0', 'value' => '1', 'platform_admin_id' => 0],
                json_decode($lastAudit->request_payload, true, flags: JSON_THROW_ON_ERROR));
            $visibleAudit = $this->call('GET', '/api/system/operation-logs?keyword=dealer_after_sales', null, $admin);
            self::assertContains($lastAudit->id, array_column($visibleAudit['records'], 'id'));
            $quality = $this->call('POST', $returnPath, array_replace($case, ['request_id' => $marker . 'quality',
                'shipment_id' => $shipments[1]['id'], 'kind' => 'QUALITY', 'reason' => '补发商品质量问题']), $mainToken)['id'];
            $this->call('POST', $changePath, ['id' => $quality, 'action' => 'approve', 'reason' => '同意退货'], $admin);
            $this->call('POST', $changePath, ['id' => $quality, 'action' => 'receive', 'reason' => '残品已验收'], $admin);
            self::assertSame('196.0000', (clone $bill)->where('source_id', $shipped)->value('total_amount'));
            $activity = $this->call('GET', $dealerList . '&dealer_focus=unpaid', null, $admin)['records'][0];
            self::assertSame('196.0000', $activity['dealer_unpaid_amount']);
            self::assertSame(date('Y-m-d'), $activity['dealer_last_order_date']);
            self::assertSame([], $this->call('GET', $dealerList . '&dealer_focus=inactive', null, $admin)['records']);
            $restrictedActivity = $this->call('GET', $dealerList, null, $rfqEmployeeToken)['records'][0];
            self::assertSame('', $restrictedActivity['dealer_unpaid_amount']);
            self::assertSame('', $restrictedActivity['dealer_month_amount']);
            self::assertSame([], $this->call('GET', $dealerList . '&dealer_focus=unpaid', null, $rfqEmployeeToken)['records']);
            $export = '/api/customers/export-all?dealer_view=1&dealer_focus=unpaid&keyword=' . $marker;
            self::assertSame(403, $this->json('POST', $export, null, $rfqEmployeeToken)[0]);
            [$exportStatus, $download] = $this->request('POST', $export, ['Authorization' => 'Bearer ' . $admin]);
            self::assertSame(200, $exportStatus);
            $exportPath = tempnam(sys_get_temp_dir(), 'dealer-list-');
            file_put_contents($exportPath, $download);
            $archive = new \ZipArchive();
            try {
                self::assertTrue($archive->open($exportPath));
                $sheet = $archive->getFromName('xl/worksheets/sheet1.xml');
                self::assertIsString($sheet);
                self::assertSame(2, substr_count($sheet, '<row '));
                self::assertStringContainsString('196.0000', $sheet);
            } finally {
                if ($archive->filename !== '') {
                    $archive->close();
                }
                unlink($exportPath);
            }
            $statementPath = '/api/dealer/reports?statement=1&store_id=';
            $storeStatement = $this->call('GET', $statementPath . $storeId, null, $mainToken);
            self::assertSame('0.0000', $storeStatement['opening_balance']);
            self::assertSame('196.0000', $storeStatement['closing_balance']);
            self::assertSame('294.0000', $storeStatement['totals']['SHIPMENT']);
            self::assertSame('98.0000', $storeStatement['totals']['CREDIT']);
            self::assertEquals([$shipped, $shipped], array_column($storeStatement['entries'], 'shipment_id'));
            $deliveryReport = $this->call('GET', '/api/dealer/reports?products=1&store_id=' . $storeId, null, $mainToken);
            self::assertSame(1, (int)$deliveryReport['channels'][0]['ordering_dealers']);
            self::assertCount(1, $deliveryReport['shipped_quantities']);
            self::assertSame($productId, $deliveryReport['shipped_quantities'][0]['product_id']);
            self::assertEquals(3, $deliveryReport['shipped_quantities'][0]['quantity']);
            self::assertEquals(1, $deliveryReport['shipped_quantities'][0]['replaced_quantity']);
            self::assertSame(1, $deliveryReport['affected_quantities'][0]['returned_quantity']);
            self::assertSame([], $this->call('GET', '/api/dealer/reports?products=1&store_id=0', null, $mainToken)['shipped_quantities']);
            $purchasePath = '/api/dealer/purchase-statistics?store_id=';
            $purchaseDay = '&from=' . $today . '&to=' . $today;
            $purchase = $this->call('GET', $purchasePath . $storeId . $purchaseDay, null, $mainToken);
            self::assertSame([1, '294.0000', '294.0000', 1],
                [$purchase['order_count'], $purchase['order_amount'], $purchase['shipped_amount'], $purchase['total']]);
            self::assertSame([$productId, '3.0000'], [$purchase['records'][0]['product_id'], $purchase['records'][0]['quantity']]);
            $secondPage = $this->call('GET', $purchasePath . $storeId . $purchaseDay . '&limit=1&page=2', null, $mainToken);
            self::assertSame([1, []], [$secondPage['total'], $secondPage['records']]);
            $emptyPurchase = $this->call('GET', $purchasePath . $storeId . '&from=2000-01-01&to=2000-01-01', null, $mainToken);
            self::assertSame([0, '0.0000', '0.0000', []],
                [$emptyPurchase['order_count'], $emptyPurchase['order_amount'], $emptyPurchase['shipped_amount'], $emptyPurchase['records']]);
            self::assertSame(422, $this->json('GET', $purchasePath . $storeId . '&from=2000-01-02&to=2000-01-01', null, $mainToken)[1]['code']);
            self::assertSame(401, $this->json('GET', $purchasePath . $storeId)[0]);
            self::assertSame(403, $this->json('GET', $purchasePath . $storeId, null, $admin)[0]);
            $orderReader = $this->call('POST', '/api/dealer/members/save', [
                'action' => 'invite', 'username' => $marker . 'orders', 'name' => '采购统计子账号', 'grants' => [$storeId => ['orders']],
            ], $mainToken);
            $this->call('POST', '/api/dealer/auth/activate', ['invitation' => $orderReader['invitation'], 'password' => $password]);
            $orderReaderToken = $this->call('POST', '/api/dealer/auth/login', ['username' => $marker . 'orders', 'password' => $password])['token'];
            self::assertSame($purchase, $this->call('GET', $purchasePath . $storeId . $purchaseDay, null, $orderReaderToken));
            self::assertSame(403, $this->json('GET', $purchasePath . '0', null, $orderReaderToken)[1]['code']);
            self::assertSame(403, $this->json('GET', '/api/dealer/reports?store_id=' . $storeId, null, $orderReaderToken)[1]['code']);
            $drill = '/api/dealer/orders?confirmed=1&store_id=' . $storeId . '&product_id=' . $productId . $purchaseDay;
            self::assertSame([$id], array_column($this->call('GET', $drill . '&unit_code=' . urlencode((string)$purchase['records'][0]['unit_code']), null, $orderReaderToken)['records'], 'id'));
            self::assertSame([], $this->call('GET', $drill . '&unit_code=unknown-unit', null, $orderReaderToken)['records']);
            $agingPath = '/api/dealer/reports?store_id=' . $storeId;
            $storeBill = (clone $bill)->where('source_id', $shipped);
            $agingFields = ['not_due', 'overdue_1_30', 'overdue_31_60', 'overdue_61_90', 'overdue_over_90', 'no_due_date'];
            foreach ([0 => 'not_due', 30 => 'overdue_1_30', 31 => 'overdue_31_60', 60 => 'overdue_31_60',
                61 => 'overdue_61_90', 90 => 'overdue_61_90', 91 => 'overdue_over_90', -1 => 'no_due_date'] as $days => $bucket) {
                $storeBill->update(['due_date' => $days < 0 ? null : date('Y-m-d', strtotime("-{$days} days"))]);
                $balance = $this->call('GET', $agingPath, null, $mainToken)['balances'][0];
                self::assertSame($storeId, $balance['accounting_store_id']);
                self::assertSame($days > 0 ? '196.0000' : '0.0000', $balance['overdue']);
                foreach ($agingFields as $field) {
                    self::assertSame($field === $bucket ? '196.0000' : '0.0000', $balance[$field], $field . ' for day ' . $days);
                }
            }

            $performancePath = '/api/dealer-compensation/performance';
            $warehouse = $this->call('GET', '/api/dealer-orders/warehouses', null, $admin)['items'][0]['value'];
            Db::table('stock_ledgers')->insert([
                'tenant_id' => $tenantId, 'warehouse_id' => $warehouse, 'product_id' => $productId,
                'change_type' => 'IN', 'source_type' => 'TEST', 'source_id' => $after,
                'change_qty' => 3, 'occurred_at' => date('Y-m-d H:i:s'),
            ]);
            $this->call('POST', '/api/dealer-orders/confirm', ['id' => $after, 'warehouse_id' => $warehouse], $admin);
            $batchId = $this->call('POST', '/api/dealer-orders/ship', [
                'id' => $after, 'request_id' => $marker . 'performance', 'items' => [['product_id' => $productId, 'quantity' => 1]],
            ], $admin)['id'];
            $receivable = (clone $bill)->where('source_id', $batchId)->value('id');
            $payment = $this->call('POST', $voucherPath . '/register', [
                'store_id' => 0, 'amount' => '60', 'payment_date' => $today, 'reference' => $marker . 'receipt',
                'receipt_account_key' => $directReceipt['key'] ?? null,
            ], $mainToken)['id'];
            self::assertSame('15.0000', $this->call('GET', $directVouchers, null, $mainToken)['unallocated']);
            $this->call('POST', '/api/dealer-finance/vouchers/review', ['id' => $payment, 'action' => 'confirm', 'reason' => '已收款'], $admin);
            self::assertSame('75.0000', $this->call('GET', $directVouchers, null, $mainToken)['unallocated']);
            self::assertEquals(0, $this->call('GET', $voucherPath . '?store_id=' . $storeId, null, $mainToken)['unallocated']);
            $entry = $this->call('POST', '/api/dealer-finance/vouchers/allocate', [
                'id' => $payment, 'receivable_id' => $receivable, 'amount' => '60', 'request_id' => $marker . 'allocate',
            ], $admin)['id'];
            self::assertSame('15.0000', $this->call('GET', $directVouchers, null, $mainToken)['unallocated']);
            $directStatement = $this->call('GET', $statementPath . '0', null, $mainToken);
            self::assertSame('60.0000', $directStatement['closing_balance']);
            self::assertSame('120.0000', $directStatement['totals']['SHIPMENT']);
            self::assertSame('60.0000', $directStatement['totals']['ALLOCATION']);
            self::assertEquals([$batchId, $batchId], array_column($directStatement['entries'], 'shipment_id'));
            $target = ['user_id' => $ownerId, 'accounting_store_id' => 0, 'month' => substr($today, 0, 7),
                'sales_target' => '1000', 'collection_target' => '300'];
            $this->call('POST', $performancePath, $target, $admin);
            $ownerRole = Db::table('roles')->insertGetId([
                'tenant_id' => $tenantId, 'code' => $marker, 'name' => '业绩只读', 'data_scope' => 'SELF', 'status' => 1,
            ]);
            Db::table('user_roles')->insert(['tenant_id' => $tenantId, 'role_id' => $ownerRole, 'user_id' => $ownerId]);
            $this->call('POST', '/api/system/roles/permissions/save', [
                'roleId' => $ownerRole, 'permissions' => ['waimao.page.dealer_compensation.view'],
            ], $admin);
            $ownerToken = $this->call('POST', '/api/auth/login', ['username' => $marker . 'owner', 'password' => $password])['accessToken'];
            $own = $this->call('GET', $performancePath, null, $ownerToken);
            self::assertSame('360.0000', $own['sales']);
            self::assertSame('60.0000', $own['collections']);
            self::assertSame('1000.0000', $own['sales_target']);
            self::assertSame('300.0000', $own['collection_target']);
            self::assertSame(403, $this->json('GET', $performancePath . '?user_id=1', null, $ownerToken)[1]['code']);
            self::assertSame(403, $this->json('POST', $performancePath, $target, $ownerToken)[0]);
            self::assertSame(403, $this->json('POST', $settingsPath, $disableAfterSales, $ownerToken)[0]);
            self::assertSame('0.0000', $this->call('GET', $performancePath . '?accounting_store_id=' . $storeId, null, $ownerToken)['sales']);
            $this->call('POST', '/api/dealer-finance/vouchers/allocate', [
                'id' => $payment, 'reverses_id' => $entry, 'request_id' => $marker . 'reversed',
            ], $admin);
            self::assertSame('0.0000', $this->call('GET', $performancePath, null, $ownerToken)['collections']);
            $reversed = $this->call('GET', $statementPath . '0', null, $mainToken);
            self::assertSame('120.0000', $reversed['closing_balance']);
            self::assertSame('60.0000', $reversed['totals']['REVERSAL']);
            $opening = $this->call('GET', $statementPath . "0&from=$tomorrow&to=$tomorrow", null, $mainToken);
            self::assertSame('120.0000', $opening['opening_balance']);
            self::assertSame($opening['opening_balance'], $opening['closing_balance']);
            self::assertSame([], $opening['entries']);

            $this->call('POST', '/api/dealer-finance/vouchers/allocate', [
                'id' => $payment, 'receivable_id' => $receivable, 'amount' => '60', 'request_id' => $marker . 'reallocate',
            ], $admin);
            $rebatePath = '/api/dealer-rebates';
            $rebateInput = ['name' => $marker . '返利', 'level_id' => $directLevelId, 'start_date' => $today,
                'end_date' => $today, 'minimum_amount' => '60.0000', 'rate' => '5.1250'];
            self::assertSame(422, $this->json('POST', $rebatePath . '/save',
                array_replace($rebateInput, ['start_date' => $tomorrow]), $admin)[1]['code']);
            $rebateId = $this->call('POST', $rebatePath . '/save', $rebateInput, $admin)['id'];
            $rebateList = $this->call('GET', $rebatePath . '?keyword=' . $marker, null, $admin);
            self::assertSame([$rebateId], array_column($rebateList['records'], 'id'));
            $rebateCalculation = $rebatePath . '/calculate?id=' . $rebateId;
            self::assertSame([], $this->call('GET', $rebateCalculation, null, $admin)['records']);
            self::assertSame(403, $this->json('GET', $rebateCalculation, null, $ownerToken)[0]);
            self::assertSame(403, $this->json('GET', $rebateCalculation, null, $mainToken)[0]);
            $this->call('POST', '/api/dealer/orders/receive', ['id' => $after, 'shipment_id' => $batchId], $mainToken);
            self::assertSame([], $this->call('GET', $rebateCalculation, null, $admin)['records']);
            $refundId = $this->call('POST', $returnPath, array_replace($case, ['order_id' => $after, 'shipment_id' => $batchId,
                'request_id' => $marker . 'refund', 'kind' => 'REFUND_ONLY', 'reason' => '仅退已部分付款商品的款项']), $mainToken)['id'];
            $this->call('POST', $changePath, ['id' => $refundId, 'action' => 'approve', 'reason' => '同意仅退款'], $admin);
            self::assertSame(409, $this->json('POST', $changePath, [
                'id' => $refundId, 'action' => 'receive', 'reason' => '不可进行实物验收',
            ], $admin)[1]['code']);
            self::assertFalse(Db::table('stock_ledgers')->where([
                'tenant_id' => $tenantId, 'source_type' => 'DEALER_RETURN', 'source_id' => $refundId,
            ])->exists());
            $approvedRefund = $this->call('GET', $staffReturns . '?kind=REFUND_ONLY&keyword=' . urlencode('#' . $refundId), null, $admin);
            self::assertSame(['id' => $refundId, 'status' => 'REFUND_PENDING', 'amount' => '120.0000', 'refund_amount' => '60.0000'],
                array_intersect_key($approvedRefund['records'][0], array_flip(['id', 'status', 'amount', 'refund_amount'])));
            $pendingRefund = $this->call('GET', $statementPath . '0', null, $mainToken);
            self::assertSame('120.0000', $pendingRefund['totals']['SHIPMENT']);
            self::assertSame('60.0000', $pendingRefund['totals']['CREDIT']);
            self::assertSame('0.0000', $pendingRefund['totals']['REFUND']);
            self::assertSame('0.0000', $pendingRefund['closing_balance']);
            $this->call('POST', $changePath, ['id' => $refundId, 'action' => 'refund', 'reason' => '已线下退款'], $admin);
            $refunded = $this->call('GET', $statementPath . '0', null, $mainToken);
            self::assertSame('120.0000', $refunded['totals']['SHIPMENT']);
            self::assertSame('60.0000', $refunded['totals']['CREDIT']);
            self::assertSame('60.0000', $refunded['totals']['REFUND']);
            self::assertSame('0.0000', $refunded['closing_balance']);
            $merchantStatement = '/api/dealer-orders/report?statement=1&customer_id=' . $customerId . '&accounting_store_id=';
            self::assertSame($refunded['entries'], $this->call('GET', $merchantStatement . '0', null, $admin)['entries']);
            self::assertSame($storeStatement['entries'], $this->call('GET', $merchantStatement . $storeId, null, $admin)['entries']);
            self::assertSame(403, $this->json('GET', $merchantStatement . '0', null, $ownerToken)[0]);

            Db::table('stock_ledgers')->insert([
                'tenant_id' => $tenantId, 'warehouse_id' => $warehouse, 'product_id' => $productId,
                'change_type' => 'IN', 'source_type' => 'TEST', 'source_id' => $creditOrderResult['id'],
                'change_qty' => 3, 'occurred_at' => date('Y-m-d H:i:s'),
            ]);
            $this->call('POST', '/api/dealer-orders/confirm', [
                'id' => $creditOrderResult['id'], 'warehouse_id' => $warehouse,
            ], $admin);
            $creditShipment = $this->call('POST', '/api/dealer-orders/ship', [
                'id' => $creditOrderResult['id'], 'request_id' => $marker . 'credit-shipment',
                'items' => [['product_id' => $productId, 'quantity' => 3]],
            ], $admin)['id'];
            $this->call('POST', '/api/dealer/orders/receive', [
                'id' => $creditOrderResult['id'], 'shipment_id' => $creditShipment,
            ], $mainToken);
            $creditReceivable = Db::table('receivables')->where([
                'tenant_id' => $tenantId, 'source_type' => 'DEALER_SHIPMENT', 'source_id' => $creditShipment,
            ]);
            self::assertSame($creditPreview['total'], $creditReceivable->value('total_amount'));
            self::assertSame(date('Y-m-d', strtotime('+30 days')), $creditReceivable->value('due_date'));
            $balanceBeforeCreditRefund = $this->call('GET', '/api/dealer-credit?store_id=0&page=1&limit=20', null, $admin)['items'];
            $creditRowBeforeRefund = current(array_filter($balanceBeforeCreditRefund,
                static fn (array $item): bool => $item['customer_id'] === $customerId));

            $creditRefund = $this->call('POST', $returnPath, array_replace($case, [
                'order_id' => $creditOrderResult['id'], 'shipment_id' => $creditShipment,
                'request_id' => $marker . 'credit-refund', 'kind' => 'REFUND_ONLY', 'reason' => '授信应收售后冲减',
            ]), $mainToken)['id'];
            $this->call('POST', $changePath, [
                'id' => $creditRefund, 'action' => 'approve', 'reason' => '同意冲减未收应收',
            ], $admin);
            self::assertSame('240.0000', $creditReceivable->value('total_amount'));
            self::assertSame('0.0000', $creditReceivable->value('received_amount'));
            $balanceAfterCreditRefund = $this->call('GET', '/api/dealer-credit?store_id=0&page=1&limit=20', null, $admin)['items'];
            $creditRowAfterRefund = current(array_filter($balanceAfterCreditRefund,
                static fn (array $item): bool => $item['customer_id'] === $customerId));
            self::assertSame('120.0000', \app\service\Money::sub(
                $creditRowBeforeRefund['receivable_amount'], $creditRowAfterRefund['receivable_amount']
            ));

            $creditReceivable->update(['due_date' => date('Y-m-d', strtotime('-1 day'))]);
            $overduePreview = $this->call('POST', $preview, $creditOrder, $mainToken);
            self::assertFalse($overduePreview['credit']['can_submit']);
            $overdueRows = $this->call('GET', '/api/dealer-credit?store_id=0&page=1&limit=20', null, $admin)['items'];
            $creditRowOverdue = current(array_filter($overdueRows,
                static fn (array $item): bool => $item['customer_id'] === $customerId));
            self::assertSame('240.0000', $creditRowOverdue['overdue_amount']);
            self::assertSame(409, $this->json('POST', '/api/dealer/orders/submit', array_replace($creditOrder, [
                'preview_key' => $overduePreview['preview_key'], 'request_id' => $marker . 'credit-overdue-submit',
            ]), $mainToken)[1]['code']);
            self::assertSame(409, $this->json('POST', '/api/dealer-orders/confirm', [
                'id' => $creditGuardOrder['id'], 'warehouse_id' => $warehouse,
            ], $admin)[1]['code']);

            $pendingBeforeCancel = $this->call('GET', '/api/dealer-credit?store_id=0&page=1&limit=20', null, $admin)['items'];
            $creditRowBeforeCancel = current(array_filter($pendingBeforeCancel,
                static fn (array $item): bool => $item['customer_id'] === $customerId));
            $cancelledCreditOrder = $this->call('POST', '/api/dealer/orders/cancel', [
                'id' => $creditGuardOrder['id'], 'reason' => '验证取消释放授信占用',
            ], $mainToken);
            self::assertSame('DEALER_CANCELLED', $cancelledCreditOrder['status']);
            $pendingAfterCancel = $this->call('GET', '/api/dealer-credit?store_id=0&page=1&limit=20', null, $admin)['items'];
            $creditRowAfterCancel = current(array_filter($pendingAfterCancel,
                static fn (array $item): bool => $item['customer_id'] === $customerId));
            self::assertSame('360.0000', \app\service\Money::sub(
                $creditRowBeforeCancel['pending_amount'], $creditRowAfterCancel['pending_amount']
            ));

            $creditPayment = $this->call('POST', $voucherPath . '/register', [
                'store_id' => 0, 'amount' => '240', 'payment_date' => $today, 'reference' => $marker . '-credit-receipt',
                'receipt_account_key' => $directReceipt['key'] ?? null,
            ], $mainToken)['id'];
            $this->call('POST', '/api/dealer-finance/vouchers/review', [
                'id' => $creditPayment, 'action' => 'confirm', 'reason' => '授信账期款项已到账',
            ], $admin);
            $this->call('POST', '/api/dealer-finance/vouchers/allocate', [
                'id' => $creditPayment, 'receivable_id' => $creditReceivable->value('id'), 'amount' => '240',
                'request_id' => $marker . 'credit-allocation',
            ], $admin);
            self::assertSame('240.0000', $creditReceivable->value('received_amount'));
            $settledCreditRows = $this->call('GET', '/api/dealer-credit?store_id=0&page=1&limit=20', null, $admin)['items'];
            $settledCreditRow = current(array_filter($settledCreditRows,
                static fn (array $item): bool => $item['customer_id'] === $customerId));
            self::assertSame('0.0000', $settledCreditRow['overdue_amount']);
            self::assertSame('240.0000', \app\service\Money::sub(
                $creditRowAfterCancel['receivable_amount'], $settledCreditRow['receivable_amount']
            ));
            self::assertTrue($this->call('POST', $preview, $creditOrder, $mainToken)['credit']['can_submit']);

            $this->call('POST', $rebatePath . '/save', array_replace($rebateInput, ['id' => $rebateId, 'minimum_amount' => '240.0000']), $admin);
            $rebate = $this->call('GET', $rebateCalculation, null, $admin)['records'][0];
            self::assertSame([$customerId, 0, '240.0000', '12.30'],
                [$rebate['customer_id'], $rebate['accounting_store_id'], $rebate['net_amount'], $rebate['rebate_amount']]);
            $this->call('POST', $rebatePath . '/save', array_replace($rebateInput, ['id' => $rebateId, 'minimum_amount' => '240.0001']), $admin);
            self::assertSame('0.00', $this->call('GET', $rebateCalculation, null, $admin)['records'][0]['rebate_amount']);
            $this->call('POST', $rebatePath . '/save', array_replace($rebateInput, ['id' => $rebateId, 'level_id' => null]), $admin);
            $accounts = array_filter($this->call('GET', $rebateCalculation, null, $admin)['records'],
                static fn (array $row): bool => $row['customer_id'] === $customerId);
            self::assertSame([0 => '240.0000', $storeId => '0.0000'], array_column($accounts, 'net_amount', 'accounting_store_id'));
            [$rebateExportStatus, $rebateExport] = $this->request('GET', $rebatePath . '/export?id=' . $rebateId, ['Authorization' => 'Bearer ' . $admin]);
            self::assertSame(200, $rebateExportStatus);
            self::assertStringStartsWith('PK', $rebateExport);

            Db::table('system_settings')->updateOrInsert($taxSetting, ['setting_group' => 'system', 'setting_value' =>
                json_encode(['mode' => 'EXCLUSIVE', 'rate' => '10.0000', 'tax_fees' => false, 'scale' => 2])]);
            $taxPreview = $this->call('POST', $preview, $order, $mainToken);
            self::assertSame('396.0000', $taxPreview['total']);
            self::assertSame('36.0000', $taxPreview['tax']['amount']);
            $taxed = $this->call('POST', '/api/dealer/orders/submit', array_replace($order, [
                'preview_key' => $taxPreview['preview_key'], 'request_id' => $marker . 'taxed',
            ]), $mainToken)['id'];
            $quoteDraft = ['store_id' => 0, 'customer_id' => $customerId, 'valid_until' => $tomorrow, 'fees' => '10', 'items' => $order['items']];
            $templatePath = '/api/dealer-quote-templates';
            self::assertSame(403, $this->json('GET', $templatePath, null, $mainToken)[0]);
            $standardTemplate = $this->call('GET', $templatePath, null, $admin)['standard'];
            self::assertSame(0, $this->call('POST', $templatePath . '/save', array_replace($standardTemplate, [
                'company' => '验收标准抬头', 'standard' => true,
            ]), $admin)['id']);
            self::assertSame('验收标准抬头', $this->call('GET', $templatePath, null, $admin)['standard']['company']);
            self::assertSame(422, $this->json('POST', $templatePath . '/save', array_replace($standardTemplate, [
                'standard' => true, 'enabled' => false,
            ]), $admin)[1]['code']);
            $templateForm = ['id' => 0, 'name' => $marker . '报价模板', 'company' => '测试商务抬头',
                'title' => '测试订货报价', 'subject' => '【{{ company }}】{{quote_no}}',
                'body' => '{{customer}}，有效期至 {{valid}}', 'pdf' => true, 'xlsx' => true, 'enabled' => true];
            self::assertSame(422, $this->json('POST', $templatePath . '/save',
                array_replace($templateForm, ['subject' => '{{unknown}}']), $admin)[1]['code']);
            $templateId = $this->call('POST', $templatePath . '/save', $templateForm, $admin)['id'];
            self::assertSame([$templateId], array_column($this->call('GET', $templatePath . '?keyword=' . $marker, null, $admin)['records'], 'id'));
            $quoteMeta = '/api/dealer-quotes/meta';
            $originalDefault = $this->call('GET', $quoteMeta, null, $admin)['default_template_id'];
            $this->call('POST', $templatePath . '/change', ['id' => $templateId, 'action' => 'default'], $admin);
            self::assertSame($templateId, $this->call('GET', $quoteMeta, null, $admin)['default_template_id']);
            $quote = $this->call('POST', '/api/dealer-quotes/save', $quoteDraft, $admin)['id'];
            $this->call('POST', $templatePath . '/change', ['id' => $originalDefault, 'action' => 'default'], $admin);
            $staleQuote = $this->call('POST', '/api/dealer-quotes/save', $quoteDraft, $admin)['id'];
            $ownDrafts = $this->call('GET', '/api/dealer-quotes?mine=1&status=DRAFT&keyword=' . $marker, null, $admin)['records'];
            self::assertEquals([$staleQuote, $quote], array_column($ownDrafts, 'id'));
            self::assertSame([true, true], array_column($ownDrafts, 'is_owner'));
            self::assertTrue($this->call('GET', '/api/dealer-quotes?id=' . $quote, null, $admin)['quote']['is_owner']);
            $discountDraft = $this->call('POST', '/api/dealer-quotes/save', $quoteDraft + ['discount' => '1'], $admin)['id'];
            $selfApproval = $this->json('POST', '/api/dealer-quotes/change', ['id' => $discountDraft, 'action' => 'publish'], $admin)[1];
            self::assertSame(403, $selfApproval['code']);
            self::assertSame('PENDING', $this->call('GET', '/api/dealer-quotes?id=' . $discountDraft, null, $admin)['quote']['status']);
            self::assertSame([], $this->call('GET', '/api/dealer/quotes?status=DRAFT', null, $mainToken)['records']);
            $published = $this->call('POST', '/api/dealer-quotes/change', ['id' => $quote, 'action' => 'publish'], $admin);
            $this->call('POST', '/api/dealer/quotes/change', ['id' => $quote, 'action' => 'accept'], $mainToken);
            $this->call('POST', $templatePath . '/save', array_replace($templateForm, [
                'id' => $templateId, 'company' => '新的抬头', 'enabled' => false,
            ]), $admin);
            self::assertSame(422, $this->json('POST', '/api/dealer-quotes/save', $quoteDraft + ['template_id' => $templateId], $admin)[1]['code']);
            $sharedQuote = $this->call('POST', '/api/dealer/quotes/shared', $published);
            self::assertSame(['id' => $templateId, 'company' => '测试商务抬头', 'title' => '测试订货报价'], $sharedQuote['format']);
            self::assertArrayNotHasKey('template', $sharedQuote);
            $document = '/api/dealer-quotes/document';
            $mail = $this->call('GET', $document . '?id=' . $quote, null, $admin);
            self::assertSame('【测试商务抬头】' . $sharedQuote['quotation_no'], $mail['subject']);
            self::assertSame($marker . '，有效期至 ' . $tomorrow, $mail['body']);
            self::assertSame(403, $this->json('GET', $document . '?id=' . $quote, null, $mainToken)[0]);
            [$pdfStatus, $pdf] = $this->request('GET', $document . '?id=' . $quote . '&format=pdf', ['Authorization' => 'Bearer ' . $admin]);
            self::assertSame(200, $pdfStatus, substr($pdf, 0, 100));
            self::assertStringStartsWith('%PDF-', $pdf);
            self::assertStringContainsString('WaimaoQuoteSans', $pdf);
            [$mailStatus, $mime] = $this->request('POST', $document, ['Authorization' => 'Bearer ' . $admin],
                array_replace($mail, ['id' => $quote, 'to' => 'test@example.com']));
            self::assertSame(200, $mailStatus, substr($mime, 0, 100));
            self::assertStringContainsString('X-Unsent: 1', $mime);
            self::assertStringContainsString('application/pdf', $mime);
            self::assertStringContainsString('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $mime);
            $standardMail = $this->call('GET', $document . '?id=' . $quote . '&template_id=0', null, $admin);
            self::assertStringContainsString('验收标准抬头', $standardMail['subject']);
            self::assertNotContains($templateId, array_column($standardMail['templates'], 'id'));
            self::assertSame(422, $this->json('GET', $document . '?id=' . $quote . '&template_id=' . $templateId, null, $admin)[1]['code']);
            [$standardStatus, $standardMime] = $this->request('POST', $document,
                ['Authorization' => 'Bearer ' . $admin], array_replace($standardMail, [
                    'id' => $quote, 'template_id' => 0, 'to' => 'buyer@example.com', 'body' => '二次预览保存的内容',
                ]));
            self::assertSame(200, $standardStatus);
            self::assertStringContainsString('X-Unsent: 1', $standardMime);
            $this->call('POST', $templatePath . '/change', ['id' => $templateId, 'action' => 'delete'], $admin);
            $mailHistoryUrl = $document . '?id=' . $quote . '&format=mail-history';
            $mailHistory = $this->call('GET', $mailHistoryUrl, null, $admin)['records'];
            self::assertSame(['buyer@example.com', 'test@example.com'], array_column($mailHistory, 'to'));
            self::assertSame(['标准商务报价', $templateForm['name']], array_column($mailHistory, 'template'));
            self::assertSame('二次预览保存的内容', $mailHistory[0]['body']);
            self::assertSame(403, $this->json('GET', $mailHistoryUrl, null, $mainToken)[0]);
            Db::table('system_settings')->where($taxSetting)->update(['setting_value' =>
                json_encode(['mode' => 'INCLUSIVE', 'rate' => '20.0000', 'tax_fees' => true, 'scale' => 2])]);
            $staleResult = $this->json('POST', '/api/dealer-quotes/change', ['id' => $staleQuote, 'action' => 'publish'], $admin)[1];
            self::assertSame(409, $staleResult['code']);
            self::assertStringContainsString('计税设置', $staleResult['msg']);
            $this->call('POST', '/api/dealer-quotes/save', $quoteDraft + ['id' => $staleQuote], $admin);
            $newShare = $this->call('POST', '/api/dealer-quotes/change', ['id' => $staleQuote, 'action' => 'publish'], $admin);
            $inclusive = $this->call('POST', '/api/dealer/quotes/shared', $newShare);
            self::assertSame('370.0000', $inclusive['final_amount']);
            self::assertSame('61.6700', $inclusive['tax']['amount']);
            self::assertSame('406.0000', $this->call('POST', '/api/dealer/quotes/shared', $published)['final_amount']);
            $quoteOrder = $this->call('POST', $preview, ['store_id' => 0, 'quote_id' => $quote], $mainToken);
            self::assertSame('EXCLUSIVE', $quoteOrder['tax']['mode']);
            self::assertSame('406.0000', $quoteOrder['total']);
            self::assertSame(409, $this->json('POST', '/api/dealer/orders/submit', array_replace($order, [
                'preview_key' => $taxPreview['preview_key'], 'request_id' => $marker . 'staletax',
            ]), $mainToken)[1]['code']);
            Db::table('stock_ledgers')->insert(['tenant_id' => $tenantId, 'warehouse_id' => $warehouse, 'product_id' => $productId,
                'change_type' => 'IN', 'source_type' => 'TEST', 'source_id' => $taxed, 'change_qty' => 5, 'occurred_at' => date('Y-m-d H:i:s')]);
            $this->call('POST', '/api/dealer-orders/confirm', ['id' => $taxed, 'warehouse_id' => $warehouse], $admin);
            $changed = $this->call('POST', '/api/dealer/orders/revise', ['id' => $taxed, 'reason' => '追加一件',
                'items' => [['product_id' => $productId, 'quantity' => 4]]], $mainToken);
            self::assertSame('528.0000', $changed['revisions'][0]['total']);
            $accepted = $this->call('POST', '/api/dealer-orders/revise', ['id' => $taxed, 'action' => 'approve',
                'version' => 1, 'reason' => '确认追加'], $admin);
            self::assertSame('480.0000', $accepted['subtotal']);
            self::assertSame('48.0000', $accepted['tax']['amount']);
            self::assertSame('528.0000', $accepted['total']);
            $taxedBatch = $this->call('POST', '/api/dealer-orders/ship', ['id' => $taxed, 'request_id' => $marker . 'taxshipment',
                'items' => [['product_id' => $productId, 'quantity' => 1]]], $admin)['id'];
            self::assertSame('132.0000', (clone $bill)->where('source_id', $taxedBatch)->value('total_amount'));

            $directScope = 'store_id=0&customer_id=' . $customerId . '&from=' . $today . '&to=' . $today;
            $assisted = array_replace($order, ['customer_id' => $customerId, 'quote_id' => $quote]);
            $assisted['preview_key'] = $this->call('POST', '/api/sales-orders/assisted', $assisted, $admin)['preview_key'];
            $quoteOrderId = $this->call('POST', '/api/sales-orders/assisted', $assisted + ['submit' => true, 'request_id' => $marker . 'quotation'], $admin)['id'];
            self::assertSame('CONVERTED', $this->call('GET', '/api/dealer-quotes?id=' . $quote, null, $admin)['quote']['status']);
            self::assertEqualsCanonicalizing([$quote, $rfqQuote['quote_id']], array_column($this->call('GET', '/api/dealer-quotes?status=CONVERTED&keyword=' . $marker, null, $admin)['records'], 'id'));
            self::assertEqualsCanonicalizing([$quote, $rfqQuote['quote_id']], array_column($this->call('GET', '/api/dealer/quotes?status=CONVERTED', null, $mainToken)['records'], 'id'));
            self::assertSame([], $this->call('GET', '/api/dealer/quotes?status=ACCEPTED', null, $mainToken)['records']);
            self::assertSame(409, $this->json('POST', '/api/dealer-quotes/change', ['id' => $quote, 'action' => 'revoke'], $admin)[1]['code']);
            $quoteExport = '/api/dealer-quotes/export?status=CONVERTED&keyword=' . $marker;
            [$exportStatus, $workbook] = $this->request('GET', $quoteExport, ['Authorization' => 'Bearer ' . $admin]);
            self::assertSame(200, $exportStatus);
            self::assertStringStartsWith('PK', $workbook);
            self::assertSame(403, $this->request('GET', $quoteExport, ['Authorization' => 'Bearer ' . $mainToken])[0]);
            self::assertEquals([$quoteOrderId], array_column($this->call('GET', '/api/dealer/orders?quote_id=' . $quote, null, $mainToken)['records'], 'id'));
            self::assertSame([], $this->call('GET', '/api/dealer/orders?quote_id=' . $staleQuote, null, $mainToken)['records']);
            $activity = $this->call('GET', '/api/dealer-orders/report?' . $directScope, null, $admin);
            self::assertSame(1, $activity['channels'][0]['repeat_dealers']);
            self::assertSame(1, $activity['dealer_activity'][0]['new_dealers']);
            self::assertSame(2, $activity['quote_activity'][0]['published_quotes']);
            self::assertSame(1, $activity['quote_activity'][0]['accepted_quotes']);
            self::assertSame(1, $activity['quote_activity'][0]['converted_quotes']);
            $products = $this->call('GET', '/api/dealer-orders/report?options=product&keyword=' . $marker, null, $admin)['items'];
            self::assertSame([$productId], array_column($products, 'id'));
            $matching = $this->call('GET', '/api/dealer-orders/report?products=1&' . $directScope . '&product_id=' . $productId, null, $admin);
            self::assertSame($activity['channels'], $matching['channels']);
            self::assertSame([$productId], array_column($matching['quantities'], 'product_id'));
            $unmatched = $this->call('GET', '/api/dealer-orders/report?products=1&' . $directScope . '&product_id=2147483647', null, $admin);
            self::assertSame([], $unmatched['channels']);
            self::assertSame([], $unmatched['balances']);
            $periodQuotes = $this->call('GET', '/api/dealer-quotes?' . $directScope, null, $admin);
            self::assertEqualsCanonicalizing([$quote, $staleQuote], array_column($periodQuotes['records'], 'id'));
            $storeScope = 'store_id=' . $storeId . '&customer_id=' . $customerId . '&from=' . $today . '&to=' . $today;
            self::assertSame(1, $this->call('GET', '/api/dealer-orders/report?' . $storeScope, null, $admin)['dealer_activity'][0]['new_dealers']);

            Db::table('sales_store_users')->insert(['tenant_id' => $tenantId, 'store_id' => $storeId, 'user_id' => $ownerId]);
            $this->call('POST', '/api/dealer-compensation/salary', ['user_id' => $ownerId, 'accounting_store_id' => $storeId,
                'basic_salary' => '3000', 'payroll_day' => 10, 'dealer_commission_enabled' => 1], $admin);
            $ruleRoute = '/api/dealer-compensation/rule';
            $rule = ['recipient_type' => 'EMPLOYEE', 'recipient_id' => $ownerId, 'calculation' => 'FIXED_PER_UNIT',
                'value' => '2', 'starts_on' => $today, 'ends_on' => $tomorrow];
            $expired = array_replace($rule, ['starts_on' => date('Y-m-d', strtotime('-1 day'))]);
            self::assertSame('提成规则生效日期不能早于今天', $this->json('POST', $ruleRoute, $expired, $admin)[1]['msg']);
            $reversed = array_replace($rule, ['starts_on' => $tomorrow, 'ends_on' => $today]);
            self::assertSame('截止日期不能早于生效日期', $this->json('POST', $ruleRoute, $reversed, $admin)[1]['msg']);
            $this->call('POST', $ruleRoute, $rule, $admin);
            $specificRule = array_replace($rule, ['customer_id' => $customerId, 'product_id' => $productId, 'value' => '4']);
            $specificRuleId = $this->call('POST', $ruleRoute, $specificRule, $admin)['id'];
            $employees = $this->call('GET', '/api/dealer-compensation/options?kind=employee&keyword=' . rawurlencode('接手员工'), null, $admin);
            self::assertSame('接手员工 · ' . $marker . 'owner', array_column($employees['items'], 'label', 'id')[$ownerId]);
            $rules = $this->call('GET', '/api/dealer-compensation?kind=rules', null, $admin)['records'];
            $savedRule = array_column($rules, null, 'id')[$specificRuleId];
            self::assertSame('接手员工', $savedRule['employee_name']);
            self::assertSame($marker, $savedRule['product_name']);
            self::assertSame(409, $this->json('POST', $ruleRoute, $specificRule, $admin)[1]['code']);
            $sellerOptions = '/api/dealer-orders/options?kind=employee&store_id=';
            self::assertSame([$ownerId], array_column($this->call('GET', $sellerOptions . $storeId, null, $admin)['employees'], 'id'));
            self::assertNotContains($ownerId, array_column($this->call('GET', $sellerOptions . '0', null, $admin)['employees'], 'id'));
            $assigned = $storeOrder + ['customer_id' => $customerId, 'request_id' => $marker . 'seller', 'submit' => true,
                'customer_po_no' => $marker . '-STAFF'];
            $assigned['preview_key'] = $this->call('POST', '/api/sales-orders/assisted', array_replace($assigned, ['submit' => false]), $admin)['preview_key'];
            self::assertStringContainsString('销售归属员工', $this->json('POST', '/api/sales-orders/assisted',
                $assigned + ['sales_shares' => [2147483647 => '100']], $admin)[1]['msg']);
            $attributed = $this->call('POST', '/api/sales-orders/assisted', $assigned + ['sales_shares' => [$ownerId => '100']], $admin)['id'];
            $attribution = Db::table('sales_orders')->where(['tenant_id' => $tenantId, 'id' => $attributed])->value('dealer_order_snapshot');
            $orderSnapshot = json_decode($attribution, true, flags: JSON_THROW_ON_ERROR);
            self::assertSame($assigned['customer_po_no'], $orderSnapshot['customer_po_no']);
            $participants = $orderSnapshot['commission']['participants'];
            self::assertCount(1, $participants);
            self::assertSame([$ownerId, 'EMPLOYEE', '100', true], [
                $participants[0]['id'], $participants[0]['type'], $participants[0]['share'], $participants[0]['commission'],
            ]);
            $this->call('POST', '/api/system/roles/permissions/save', ['roleId' => $ownerRole, 'permissions' => [
                'waimao.page.dealer_orders.report', 'waimao.page.dealer_orders.create', 'waimao.page.dealer_orders.approve',
                'waimao.page.dealer_accounts.view', 'waimao.page.dealer_quotes.view', 'waimao.page.dealer_compensation.view',
            ]], $admin);
            $storeToken = $this->call('POST', '/api/auth/login', ['username' => $marker . 'owner', 'password' => $password])['accessToken'];
            $limited = $this->call('GET', '/api/dealer-orders/report?customer_id=' . $customerId, null, $storeToken);
            self::assertSame([$storeId], array_column($limited['dealer_activity'], 'store_id'));
            self::assertSame([[
                'store_id' => $storeId, 'channel' => $marker,
                'published_quotes' => 1, 'accepted_quotes' => 1, 'converted_quotes' => 1,
            ]], $limited['quote_activity']);
            self::assertSame([], $this->call('GET', '/api/dealer-quotes?' . $directScope, null, $storeToken)['records']);
            self::assertSame(403, $this->json('GET', $sellerOptions . '0', null, $storeToken)[1]['code']);

            $reorder = array_replace($assigned, ['reorder_id' => $id, 'request_id' => $marker . 'staffrepeat']);
            $reordered = $this->call('POST', '/api/sales-orders/assisted', $reorder, $admin)['id'];
            $snapshot = Db::table('sales_orders')->where(['tenant_id' => $tenantId, 'id' => $reordered])->value('dealer_order_snapshot');
            self::assertSame($id, json_decode($snapshot, true, flags: JSON_THROW_ON_ERROR)['reorder_id']);
            $this->call('POST', '/api/dealer/orders/cancel', ['id' => $reordered, 'reason' => '取消复购订单'], $mainToken);
            $affected = $this->call('GET', '/api/dealer/reports?products=1&store_id=' . $storeId, null, $mainToken)['affected_quantities'][0];
            self::assertSame($productId, $affected['product_id']);
            self::assertSame(3, $affected['cancelled_quantity']);
            self::assertSame(1, $affected['returned_quantity']);
            foreach ([$after, 2147483647] as $invalidOrder) {
                self::assertSame(403, $this->json('POST', '/api/sales-orders/assisted', array_replace($reorder, [
                    'reorder_id' => $invalidOrder, 'request_id' => $marker . 'repeat-' . $invalidOrder,
                ]), $admin)[1]['code']);
            }
            $this->call('POST', '/api/dealer-pricing/prices/save', [
                'store_id' => $storeId, 'customer_id' => $customerId,
                'items' => [['product_id' => $productId, 'price' => '99.0000']],
            ], $admin);
            self::assertSame(409, $this->json('POST', '/api/sales-orders/assisted', array_replace($reorder, [
                'request_id' => $marker . 'repeat-reprice',
            ]), $admin)[1]['code']);

            $commission = '/api/dealer-compensation';
            $summary = $commission . '?kind=store_summary&month=' . substr($today, 0, 7);
            self::assertSame(403, $this->json('GET', $summary, null, $storeToken)[1]['code']);
            $event = Db::table('dealer_commission_events')->insertGetId([
                'tenant_id' => $tenantId, 'order_id' => $id, 'shipment_id' => $taxedBatch,
                'product_id' => $productId, 'recipient_type' => 'STORE', 'recipient_id' => $storeId,
                'accounting_store_id' => $storeId, 'rule_id' => 1, 'calculation' => 'FIXED_PER_UNIT',
                'rule_value' => '9.50', 'amount' => '9.50', 'event_key' => hash('sha256', $marker),
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            $storeCommission = $this->call('GET', $summary . '&store_id=' . $storeId, null, $admin)['records'][0];
            self::assertSame('9.5000', $storeCommission['earned']);
            self::assertSame('0.0000', $storeCommission['settled']);
            self::assertSame('9.5000', $storeCommission['outstanding']);
            $eventScope = '?kind=events&month=' . substr($today, 0, 7) . '&store_id=' . $storeId . '&accounting_store_id=' . $storeId;
            self::assertSame([$event], array_column($this->call('GET', $commission . $eventScope, null, $admin)['records'], 'id'));

            // 用真实发货和退货产生流水，只移动计提月份以验证历史月锁期。
            $month = date('Y-m', strtotime('first day of last month'));
            $payroll = ['user_id' => $ownerId, 'month' => $month];
            $payrollRoute = $commission . '/payroll';
            $slipId = $this->call('POST', $payrollRoute, $payroll + ['action' => 'draft'], $admin)['id'];
            $slip = Db::table('payroll_slips')->where(['tenant_id' => $tenantId, 'id' => $slipId]);
            Db::table('dealer_store_stock_ledgers')->insert($stock + ['source_id' => 3, 'change_qty' => 3]);
            self::assertSame(403, $this->json('POST', '/api/dealer-orders/confirm', ['id' => $attributed], $admin)[1]['code']);
            $this->call('POST', '/api/dealer-orders/confirm', ['id' => $attributed], $storeToken);
            $paidBatch = $this->call('POST', '/api/dealer-orders/ship', [
                'id' => $attributed, 'request_id' => $marker . 'employee-earn', 'items' => $assigned['items'],
            ], $admin)['id'];
            $employeeEvents = Db::table('dealer_commission_events')->where([
                'tenant_id' => $tenantId, 'recipient_type' => 'EMPLOYEE', 'recipient_id' => $ownerId,
                'accounting_store_id' => $storeId, 'order_id' => $attributed, 'shipment_id' => $paidBatch,
            ]);
            $earned = (clone $employeeEvents)->whereNull('reverses_id')->sole(['id', 'rule_id', 'amount']);
            self::assertSame([$specificRuleId, '12.0000'], [$earned->rule_id, $earned->amount]);
            (clone $employeeEvents)->where('id', $earned->id)->update(['created_at' => $month . '-28 10:00:00']);
            $review = $payroll + ['action' => 'review'];
            $lock = $payroll + ['action' => 'lock'];
            self::assertSame(409, $this->json('POST', $payrollRoute, $review, $admin)[1]['code']);
            self::assertSame($slipId, $this->call('POST', $payrollRoute, $payroll + ['action' => 'draft'], $admin)['id']);
            self::assertSame('3012.0000', $slip->value('net_salary'));
            $this->call('POST', $payrollRoute, $review, $admin);
            $this->call('POST', '/api/dealer/orders/receive', ['id' => $attributed, 'shipment_id' => $paidBatch], $mainToken);
            $commissionReturn = $this->call('POST', $returnPath, array_replace($case, ['order_id' => $attributed,
                'shipment_id' => $paidBatch, 'kind' => 'REFUND_ONLY', 'request_id' => $marker . 'employee-reverse']), $mainToken)['id'];
            $this->call('POST', $changePath, ['id' => $commissionReturn, 'action' => 'approve', 'reason' => '同意仅退款'], $admin);
            self::assertSame('COMPLETED', Db::table('dealer_returns')->where(['tenant_id' => $tenantId, 'id' => $commissionReturn])->value('status'));
            self::assertFalse(Db::table('dealer_store_stock_ledgers')->where([
                'tenant_id' => $tenantId, 'source_type' => 'DEALER_RETURN', 'source_id' => $commissionReturn,
            ])->exists());
            $reversedEvent = (clone $employeeEvents)->where('reverses_id', $earned->id);
            self::assertSame('-4.0000', (clone $reversedEvent)->value('amount'));
            $reversedEvent->update(['created_at' => $month . '-28 11:00:00']);
            $nextReturn = $this->call('POST', $returnPath, array_replace($case, ['order_id' => $attributed,
                'shipment_id' => $paidBatch, 'kind' => 'QUALITY', 'request_id' => $marker . 'employee-reverse-next']), $mainToken)['id'];
            $this->call('POST', $changePath, ['id' => $nextReturn, 'action' => 'approve', 'reason' => '同意第二次退货'], $admin);
            $this->call('POST', $changePath, ['id' => $nextReturn, 'action' => 'receive', 'reason' => '第二次退货已验收'], $admin);
            self::assertSame(['-4.0000', '-4.0000'], $reversedEvent->orderBy('id')->pluck('amount')->all());
            self::assertSame(409, $this->json('POST', $payrollRoute, $lock, $admin)[1]['code']);
            $this->call('POST', $payrollRoute, $payroll + ['action' => 'draft'], $admin);
            $this->call('POST', $payrollRoute, $review, $admin);
            $this->call('POST', $payrollRoute, $lock, $admin);
            $locked = $slip->first(['status', 'commission_amount', 'net_salary']);
            self::assertSame(['CONFIRMED', '8.0000', '3008.0000'], [$locked->status, $locked->commission_amount, $locked->net_salary]);
            $payrollList = $commission . '?kind=slips&month=' . $month;
            $ownSlip = $this->call('GET', $payrollList . '&mine=1', null, $storeToken)['records'][0];
            self::assertSame([$slipId, '3008.0000'], [$ownSlip['id'], $ownSlip['net_salary']]);
            $payrollExport = $payrollList . '&format=xlsx';
            self::assertSame(401, $this->request('GET', $payrollExport)[0]);
            self::assertSame(403, $this->json('GET', $payrollExport, null, $storeToken)[0]);
            self::assertSame(403, $this->json('GET', $payrollExport, null, $mainToken)[0]);
            [$salaryExportStatus, $salaryWorkbook] = $this->request('GET', $payrollExport, ['Authorization' => 'Bearer ' . $admin]);
            self::assertSame(200, $salaryExportStatus);
            $salaryWorkbookPath = tempnam(sys_get_temp_dir(), 'waimao-salary-');
            file_put_contents($salaryWorkbookPath, $salaryWorkbook);
            $salaryArchive = new \ZipArchive();
            try {
                self::assertTrue($salaryArchive->open($salaryWorkbookPath));
                $salarySheet = $salaryArchive->getFromName('xl/worksheets/sheet1.xml');
                self::assertIsString($salarySheet);
                self::assertStringContainsString($month, $salarySheet);
                self::assertStringContainsString('3008.0000', $salarySheet);
                self::assertStringContainsString('已锁定', $salarySheet);
            } finally {
                if ($salaryArchive->filename !== '') {
                    $salaryArchive->close();
                }
                unlink($salaryWorkbookPath);
            }

            $packageId = Db::table('waimao_tenants')->where('id', $tenantId)->value('package_id');
            $exportAction = 'waimao.page.dealer_compensation.export_commissions';
            foreach (['waimao.menu.DmsCommissions', $exportAction] as $permission) {
                $grant = ['package_id' => $packageId, 'permission_key' => $permission];
                if (Db::table('waimao_package_permissions')->insertOrIgnore($grant)) {
                    $temporaryPackageGrants[] = $grant;
                }
            }
            $commissionList = $commission . '?kind=events&mine=1&month=' . $month . '&accounting_store_id=' . $storeId;
            $personal = $this->call('GET', $commissionList . '&keyword=' . urlencode($marker), null, $storeToken);
            self::assertSame(2, $personal['total']);
            self::assertSame(['-4.0000', '12.0000'], array_column($personal['records'], 'amount'));
            self::assertSame(['-1.0000', '3.0000'], array_column($personal['records'], 'calculation_base'));
            self::assertSame([$marker, $marker], array_column($personal['records'], 'customer_name'));
            $salesNo = $personal['records'][0]['sales_no'];
            $reversalFilter = $commissionList . '&event_type=REVERSED&keyword=' . urlencode($salesNo);
            $reversals = $this->call('GET', $reversalFilter, null, $storeToken);
            self::assertSame(1, $reversals['total']);
            self::assertSame('0.0000', $reversals['summary']['earned']);
            self::assertSame('-4.0000', $reversals['summary']['net']);
            $commissionExport = $reversalFilter . '&format=xlsx';
            self::assertSame(401, $this->request('GET', $commissionExport)[0]);
            self::assertSame(403, $this->json('GET', $commissionExport, null, $mainToken)[0]);
            self::assertSame(403, $this->json('GET', $commissionExport, null, $storeToken)[0]);
            $this->call('POST', '/api/system/roles/permissions/save', [
                'roleId' => $ownerRole, 'permissions' => ['waimao.page.dealer_compensation.view', $exportAction],
            ], $admin);
            [$commissionExportStatus, $commissionWorkbook] = $this->request('GET', $commissionExport, ['Authorization' => 'Bearer ' . $storeToken]);
            self::assertSame(200, $commissionExportStatus);
            self::assertSame(403, $this->json('GET', $payrollExport, null, $storeToken)[0]);
            $commissionWorkbookPath = tempnam(sys_get_temp_dir(), 'waimao-commission-');
            file_put_contents($commissionWorkbookPath, $commissionWorkbook);
            $commissionArchive = new \ZipArchive();
            try {
                self::assertTrue($commissionArchive->open($commissionWorkbookPath));
                $commissionSheet = $commissionArchive->getFromName('xl/worksheets/sheet1.xml');
                self::assertIsString($commissionSheet);
                self::assertSame(2, substr_count($commissionSheet, '<row '));
                self::assertStringContainsString($salesNo, $commissionSheet);
                self::assertStringContainsString($marker, $commissionSheet);
                self::assertStringContainsString('售后冲减', $commissionSheet);
                self::assertStringContainsString('计提基数', $commissionSheet);
                self::assertStringContainsString('-1.0000', $commissionSheet);
                self::assertStringContainsString('-4.0000', $commissionSheet);
                self::assertStringNotContainsString('发货计提', $commissionSheet);
            } finally {
                $commissionArchive->close();
                unlink($commissionWorkbookPath);
            }
            $this->call('POST', '/api/system/roles/permissions/save', ['roleId' => $ownerRole, 'permissions' => [
                'waimao.page.dealer_orders.report', 'waimao.page.dealer_orders.create', 'waimao.page.dealer_orders.approve',
                'waimao.page.dealer_accounts.view', 'waimao.page.dealer_quotes.view', 'waimao.page.dealer_compensation.view',
                'waimao.page.product_catalog_list.view',
            ]], $admin);

            $orderAccess = '/api/dealer-orders?id=' . $id;
            self::assertSame([$id], array_column($this->call('GET', $orderAccess, null, $admin)['records'], 'id'));

            $tiersRoute = '/api/products/save';
            $tierScheme = ['unit_code' => $product['unit_code'], 'scope' => 'CUSTOMER',
                'target_id' => $customerId, 'store_id' => 0, 'starts_on' => $today, 'ends_on' => '9999-12-31',
                'tiers' => [
                    ['min_quantity' => 100, 'max_quantity' => 499, 'price' => '10'],
                    ['min_quantity' => 500, 'max_quantity' => null, 'price' => '8'],
                ]];
            $tierInput = array_replace($product, ['id' => $productId, 'name_zh' => $marker, 'product_no' => $marker,
                'sku_no' => $marker, 'dealer_barcode' => 'BAR-' . $marker, 'dealer_min_quantity' => 3,
                'dealer_standard_price' => '120.0000', 'suggested_retail_price' => '159.0000',
                'dealer_tiers_enabled' => true, 'dealer_price_schemes' => [$tierScheme]]);
            self::assertSame(403, $this->json('POST', $tiersRoute, $tierInput, $mainToken)[0]);
            $this->call('POST', $tiersRoute, $tierInput, $admin);
            [$exportStatus, $productCsv] = $this->request('GET', '/api/products/export-current?keyword=' . rawurlencode($marker),
                ['Authorization' => 'Bearer ' . $admin]);
            self::assertSame(200, $exportStatus);
            self::assertStringContainsString('BAR-' . $marker . ',3,', $productCsv);
            $savedTiers = $this->call('GET', $direct, null, $mainToken)['records'][0]['quantity_tiers'];
            self::assertSame([1, 100, 500], array_column($savedTiers, 'min_quantity'));
            self::assertSame([99, 499, null], array_column($savedTiers, 'max_quantity'));
            self::assertSame([], $this->call('GET', $store, null, $mainToken)['records'][0]['quantity_tiers']);
            foreach ([99 => '120.0000', 100 => '10.0000', 499 => '10.0000', 500 => '8.0000'] as $quantity => $price) {
                $basket = ['store_id' => 0, 'items' => [['product_id' => $productId, 'quantity' => $quantity]]];
                $pricedLine = $this->call('POST', $preview, $basket, $mainToken)['items'][0];
                self::assertSame($price, $pricedLine['price']);
                self::assertArrayNotHasKey('quantity_price_basis', $pricedLine);
            }
            $combined = $this->call('POST', $preview, ['store_id' => 0, 'items' => [
                ['product_id' => $productId, 'quantity' => 250],
                ['product_id' => $productId, 'quantity' => 250],
            ]], $mainToken);
            self::assertSame([500], array_column($combined['items'], 'quantity'));
            self::assertSame(['8.0000'], array_column($combined['items'], 'price'));
            $cartEndpoint = '/api/dealer/cart';
            $this->call('POST', $cartEndpoint, ['store_id' => 0, 'items' => [['product_id' => $productId, 'quantity' => 250]]], $mainToken);
            $import = $this->call('POST', $cartEndpoint, ['store_id' => 0, 'action' => 'preview_import',
                'text' => "SKU\tunit\tqty\n{$marker}\t\t100\n{$marker}\t\t150"], $mainToken);
            self::assertSame([], $import['errors']);
            self::assertSame([500], array_column($import['items'], 'merged_quantity'));
            self::assertSame(['8.0000'], array_column($import['items'], 'unit_price'));
            $add = ['store_id' => 0, 'action' => 'import', 'preview_key' => $import['preview_key'],
                'items' => [['product_id' => $productId, 'quantity' => 250]]];
            $this->call('POST', $cartEndpoint, $add, $mainToken);
            self::assertSame(409, $this->json('POST', $cartEndpoint, $add, $mainToken)[1]['code']);
            $this->call('POST', '/api/dealer/cart', $basket, $mainToken);
            $tierCart = $this->call('GET', '/api/dealer/cart?store_id=0&details=1', null, $mainToken);
            self::assertSame('4000.0000', $tierCart['subtotal']);
            self::assertSame(500, $tierCart['items'][0]['product']['price_tier_min_quantity']);
            $tierOrder = array_replace($order, $basket, [
                'preview_key' => $this->call('POST', $preview, $basket, $mainToken)['preview_key'],
                'request_id' => $marker . 'tier-order',
            ]);
            $tierOrderId = $this->call('POST', '/api/dealer/orders/submit', $tierOrder, $mainToken)['id'];
            $tierLine = Db::table('sales_order_items')->where(['tenant_id' => $tenantId, 'sales_order_id' => $tierOrderId])->first();
            self::assertSame('8.0000', $tierLine->unit_price);
            self::assertSame('4000.0000', $tierLine->amount);
            $tierQuote = array_replace($quoteDraft, ['items' => $basket['items']]);
            $frozenQuote = $this->call('POST', '/api/dealer-quotes/save', $tierQuote, $admin)['id'];
            $staleTierQuote = $this->call('POST', '/api/dealer-quotes/save', $tierQuote, $admin)['id'];
            $this->call('POST', '/api/dealer-quotes/change', ['id' => $frozenQuote, 'action' => 'publish'], $admin);
            $this->call('POST', '/api/dealer/quotes/change', ['id' => $frozenQuote, 'action' => 'accept'], $mainToken);
            $this->call('POST', $tiersRoute, array_replace($tierInput, ['dealer_tiers_enabled' => false]), $admin);
            $disabled = $this->call('GET', '/api/products/detail?id=' . $productId, null, $admin)['detail'];
            self::assertFalse($disabled['dealer_tiers_enabled']);
            self::assertCount(1, $disabled['dealer_price_schemes']);
            self::assertSame(409, $this->json('POST', '/api/dealer/orders/submit',
                array_replace($tierOrder, ['request_id' => $marker . 'stale-tier']), $mainToken)[1]['code']);
            self::assertSame(409, $this->json('POST', '/api/dealer-quotes/change', ['id' => $staleTierQuote, 'action' => 'publish'], $admin)[1]['code']);
            self::assertSame('8.0000', $this->call('POST', $preview, ['store_id' => 0, 'quote_id' => $frozenQuote], $mainToken)['items'][0]['price']);
            $channels = $this->call('GET', '/api/dealer-orders?with_channels=1&awaiting_shipment=1', null, $admin)['channels'];
            self::assertContains($storeId, array_column($channels, 'id'));
            $storeTierInput = array_replace($tierInput, ['dealer_price_schemes' => [array_replace($tierScheme, ['store_id' => $storeId])]]);
            self::assertSame(403, $this->json('POST', $tiersRoute, $storeTierInput, $storeToken)[0]);
            $this->call('POST', $tiersRoute, $storeTierInput, $admin);
            $storeTiers = $this->call('GET', $store, null, $mainToken)['records'][0]['quantity_tiers'];
            self::assertSame(array_slice($savedTiers, 1), array_slice($storeTiers, 1));
            self::assertSame([], $this->call('GET', $direct, null, $mainToken)['records'][0]['quantity_tiers']);

            $standardScheme = array_replace($tierScheme, ['scope' => 'STANDARD', 'target_id' => 0, 'store_id' => -1,
                'tiers' => [['min_quantity' => 100, 'max_quantity' => null, 'price' => '110.00']]]);
            $this->call('POST', $tiersRoute, array_replace($tierInput, ['dealer_price_schemes' => [$standardScheme, $tierScheme]]), $admin);
            $catalogRoute = '/api/product/catalogs';
            $dealerCatalogRoute = '/api/dealer/digital-catalogs';
            $this->call('POST', '/api/system/roles/permissions/save', ['roleId' => $ownerRole, 'permissions' => [
                'waimao.page.dealer_orders.report', 'waimao.page.dealer_orders.create', 'waimao.page.dealer_orders.approve',
                'waimao.page.dealer_accounts.view', 'waimao.page.dealer_quotes.view', 'waimao.page.dealer_compensation.view',
                'waimao.page.product_catalog_list.view',
            ]], $admin);
            $dedicatedName = $marker . '专属目录';
            $dedicatedForm = [
                'name' => $dedicatedName, 'customer_id' => $customerId, 'store_id' => $storeId,
                'product_scope' => 'ALL', 'show_company_info' => 1,
            ];
            $draft = $this->call('POST', $catalogRoute . '/preview', $dedicatedForm + ['show_price' => false], $admin)['preview'];
            self::assertSame($dedicatedName, $draft['name']);
            self::assertNull($draft['products'][0]['dealer_standard_price']);
            self::assertSame([], $draft['products'][0]['quantity_tiers']);
            self::assertFalse(Db::table('product_catalogs')->where(['tenant_id' => $tenantId, 'name' => $dedicatedName])->exists());
            self::assertSame(403, $this->json('POST', $catalogRoute . '/preview', $dedicatedForm, $storeToken)[1]['code']);
            self::assertSame(403, $this->json('POST', $catalogRoute . '/preview', $dedicatedForm, $mainToken)[0]);
            $this->call('POST', $catalogRoute . '/save', $dedicatedForm, $admin);
            $dedicatedId = (int)Db::table('product_catalogs')->where(['tenant_id' => $tenantId, 'name' => $dedicatedName])->value('id');
            try {
                $found = $this->call('GET', $dealerCatalogRoute . '?keyword=' . $marker, null, $mainToken)['records'];
                self::assertSame([$dedicatedId], array_column($found, 'id'));
                $catalogCounts = $this->call('GET', $dealerCatalogRoute . '?keyword=' . $dedicatedName . '&limit=1&page=2', null, $mainToken);
                self::assertSame([], $catalogCounts['records']);
                self::assertSame(['ALL' => 1, 'ACTIVE' => 1, 'EXPIRED' => 0, 'REVOKED' => 0, 'ACCESS_CHANGED' => 0], $catalogCounts['status_counts']);
                $merchantCatalogCounts = $this->call('GET', $catalogRoute . '?name=' . $dedicatedName, null, $admin);
                self::assertSame($catalogCounts['status_counts'], $merchantCatalogCounts['status_counts']);
                self::assertSame(0, $this->call('GET', $catalogRoute . '?name=' . $dedicatedName . '&kind=PUBLIC', null, $admin)['status_counts']['ALL']);
                $dedicated = $this->call('GET', $dealerCatalogRoute . '?id=' . $dedicatedId, null, $mainToken)['preview'];
                $priced = $this->call('GET', $store, null, $mainToken)['records'][0];
                self::assertSame($priced['price'], $dedicated['products'][0]['dealer_standard_price']);
                self::assertArrayNotHasKey('template_snapshot', $dedicated);
                self::assertSame([$dedicatedId], array_column($this->call('GET',
                    $catalogRoute . '?kind=DEALER&name=' . $dedicatedName, null, $storeToken)['records'], 'id'));
                self::assertSame(403, $this->json('GET', $catalogRoute . '/customers?store_id=0', null, $storeToken)[1]['code']);
                self::assertSame(409, $this->json('POST', $catalogRoute . '/share', ['id' => $dedicatedId], $admin)[1]['code']);
                self::assertSame([], $this->call('GET', $dealerCatalogRoute . '?keyword=' . $marker, null, $orderReaderToken)['records']);
                self::assertSame(404, $this->json('GET', $dealerCatalogRoute . '?id=' . $dedicatedId, null, $orderReaderToken)[1]['code']);
                $assortment = Db::table('sales_store_products')->where([
                    'tenant_id' => $tenantId, 'store_id' => $storeId, 'product_id' => $productId,
                ]);
                $entry = (array)(clone $assortment)->first();
                $assortment->delete();
                try {
                    foreach ([[$catalogRoute, $storeToken], [$dealerCatalogRoute, $mainToken]] as [$listing, $token]) {
                        $query = $listing . '?keyword=' . $dedicatedName . '&limit=1';
                        $changed = $this->call('GET', $query . '&status=ACCESS_CHANGED', null, $token);
                        self::assertSame(1, $changed['total']);
                        self::assertSame($dedicatedId, $changed['records'][0]['id']);
                        self::assertSame('ACCESS_CHANGED', $changed['records'][0]['status']);
                        $active = $this->call('GET', $query . '&status=ACTIVE', null, $token);
                        self::assertSame(0, $active['total']);
                        self::assertSame(['ALL' => 1, 'ACTIVE' => 0, 'EXPIRED' => 0, 'REVOKED' => 0, 'ACCESS_CHANGED' => 1], $active['status_counts']);
                        self::assertSame($active['status_counts'], $changed['status_counts']);
                    }
                    $invalidated = $this->json('GET', $dealerCatalogRoute . '?id=' . $dedicatedId, null, $mainToken)[1];
                    self::assertSame(409, $invalidated['code']);
                    self::assertStringContainsString('可售范围已变化', $invalidated['msg']);
                    self::assertSame(409, $this->request('GET', $catalogRoute . '/download-pdf?id=' . $dedicatedId,
                        ['Authorization' => 'Bearer ' . $admin])[0]);
                    $editCatalog = $this->call('GET', $catalogRoute . '/detail?id=' . $dedicatedId, null, $admin)['detail'];
                    self::assertSame([], $editCatalog['product_ids']);
                    self::assertSame(1, $editCatalog['unavailable_count']);
                } finally {
                    Db::table('sales_store_products')->insert($entry);
                }
                self::assertSame([$dedicatedId], array_column($this->call('GET',
                    $dealerCatalogRoute . '?keyword=' . $dedicatedName . '&status=ACTIVE', null, $mainToken)['records'], 'id'));
                $this->call('POST', $catalogRoute . '/save', [
                    'id' => $dedicatedId, 'name' => $dedicatedName, 'customer_id' => $customerId, 'store_id' => $storeId,
                    'product_scope' => 'ALL', 'valid_until' => date('Y-m-d', strtotime('-1 day')),
                ], $admin);
                $expired = $this->call('GET', $dealerCatalogRoute . '?keyword=' . $dedicatedName, null, $mainToken);
                self::assertSame(['ALL' => 1, 'ACTIVE' => 0, 'EXPIRED' => 1, 'REVOKED' => 0, 'ACCESS_CHANGED' => 0], $expired['status_counts']);
                self::assertSame(1, $this->call('GET', $dealerCatalogRoute . '?keyword=' . $dedicatedName . '&status=EXPIRED', null, $mainToken)['total']);
                $this->call('POST', $catalogRoute . '/save', [
                    'id' => $dedicatedId, 'name' => $dedicatedName, 'customer_id' => $customerId, 'store_id' => $storeId,
                    'product_scope' => 'ALL', 'valid_until' => null,
                ], $admin);
                $this->call('POST', $catalogRoute . '/revoke', ['id' => $dedicatedId], $admin);
                self::assertSame(1, $this->call('GET', $dealerCatalogRoute . '?keyword=' . $dedicatedName, null, $mainToken)['status_counts']['REVOKED']);
                self::assertSame(404, $this->json('GET', $dealerCatalogRoute . '?id=' . $dedicatedId, null, $mainToken)[1]['code']);
            } finally {
                Db::table('product_catalog_items')->where(['tenant_id' => $tenantId, 'catalog_id' => $dedicatedId])->delete();
                Db::table('product_catalogs')->where(['tenant_id' => $tenantId, 'id' => $dedicatedId])->delete();
            }
            $catalogTemplateRoute = '/api/product/catalog-templates';
            $catalogTemplateForm = [
                'name' => $marker . '目录模板', 'company' => '目录验收抬头', 'layout' => 'ALBUM', 'show_image' => true,
                'enabled' => true, 'subject' => '{{catalog}}', 'body' => '{{company}}，目录已附上。',
            ];
            $catalogTemplateId = $this->call('POST', $catalogTemplateRoute . '/save', $catalogTemplateForm, $admin)['id'];
            self::assertSame([$catalogTemplateId], array_column($this->call('GET', $catalogTemplateRoute . '?keyword=' . $marker, null, $admin)['items'], 'id'));
            $this->call('POST', $catalogTemplateRoute . '/default', ['id' => $catalogTemplateId], $admin);
            self::assertSame($catalogTemplateId, $this->call('GET', $catalogRoute . '/meta', null, $admin)['formDefaults']['template_id']);
            self::assertSame(409, $this->json('POST', $catalogTemplateRoute . '/delete', ['id' => $catalogTemplateId], $admin)[1]['code']);
            $catalogSave = ['name' => $marker, 'show_company_info' => 1, 'product_ids' => json_encode([$productId])];
            $this->call('POST', $catalogRoute . '/save', $catalogSave, $admin);
            $catalogId = (int)Db::table('product_catalogs')->where(['tenant_id' => $tenantId, 'name' => $marker])->value('id');
            $oldShare = $this->call('POST', $catalogRoute . '/share', ['id' => $catalogId], $admin)['share'];
            $catalogShare = $this->call('POST', $catalogRoute . '/share', ['id' => $catalogId], $admin)['share'];
            $sharedCatalog = '/api/dealer/digital-catalogs/shared';
            self::assertSame(404, $this->json('POST', $sharedCatalog, ['share' => $oldShare])[1]['code']);
            $publicCatalog = $this->call('POST', $sharedCatalog, ['share' => $catalogShare]);
            self::assertSame(['name', 'company', 'valid_until', 'show_image', 'products'], array_keys($publicCatalog));
            self::assertSame('120.0000', $publicCatalog['products'][0]['dealer_standard_price']);
            self::assertArrayNotHasKey('hs_code', $publicCatalog['products'][0]);
            $this->call('POST', $catalogTemplateRoute . '/save',
                array_replace($catalogTemplateForm, ['id' => $catalogTemplateId, 'layout' => 'LIST', 'company' => '编辑后抬头']), $admin);
            $this->call('POST', $catalogTemplateRoute . '/default', ['id' => 0], $admin);
            $this->call('POST', $catalogTemplateRoute . '/delete', ['id' => $catalogTemplateId], $admin);
            $this->call('POST', $catalogRoute . '/save', $catalogSave + ['id' => $catalogId, 'template_id' => $catalogTemplateId], $admin);
            $catalogPreview = $this->call('GET', $catalogRoute . '/preview?id=' . $catalogId, null, $admin)['preview'];
            self::assertSame(['ALBUM', '目录验收抬头', 1], [
                $catalogPreview['template_snapshot']['layout'], $catalogPreview['template_snapshot']['company'], $catalogPreview['template_snapshot']['version'],
            ]);
            $ordinary = $catalogPreview['products'][0];
            self::assertSame('120.0000', $ordinary['dealer_standard_price']);
            self::assertSame(['120.0000', '110.0000'], array_column($ordinary['quantity_tiers'], 'price'));
            self::assertArrayNotHasKey('reference_price', $ordinary);
            $this->call('POST', $tiersRoute, array_replace($tierInput, ['dealer_tiers_enabled' => false]), $admin);
            $savedPublicProduct = $this->call('GET', $catalogRoute . '/preview?id=' . $catalogId, null, $admin)['preview']['products'][0];
            self::assertSame($ordinary['quantity_tiers'], $savedPublicProduct['quantity_tiers']);
            $this->call('POST', $tiersRoute, array_replace($tierInput, ['dealer_price_schemes' => [$standardScheme, $tierScheme]]), $admin);
            [$catalogMailStatus, $catalogMail] = $this->request('POST', $catalogRoute . '/download-mail',
                ['Authorization' => 'Bearer ' . $admin], ['id' => $catalogId, 'to' => 'catalog@example.com']);
            self::assertSame(200, $catalogMailStatus);
            self::assertStringContainsString('To: catalog@example.com', $catalogMail);
            self::assertStringContainsString('Content-Type: application/pdf', $catalogMail);
            self::assertSame(403, $this->json('GET', $catalogTemplateRoute, null, $mainToken)[0]);
            $excelRoute = $catalogRoute . '/download-excel?id=' . $catalogId;
            self::assertSame(403, $this->request('GET', $excelRoute, ['Authorization' => 'Bearer ' . $mainToken])[0]);
            $this->call('POST', $catalogRoute . '/save', $catalogSave + ['id' => $catalogId, 'show_price' => false], $admin);
            $hiddenProduct = $this->call('GET', $catalogRoute . '/preview?id=' . $catalogId, null, $admin)['preview']['products'][0];
            self::assertNull($hiddenProduct['dealer_standard_price']);
            self::assertSame([], $hiddenProduct['quantity_tiers']);
            [$excelStatus, $excel] = $this->request('GET', $excelRoute, ['Authorization' => 'Bearer ' . $admin]);
            self::assertSame(200, $excelStatus);
            self::assertStringStartsWith('PK', $excel);
            $pastDate = date('Y-m-d', strtotime('-1 day'));
            $this->call('POST', $catalogRoute . '/save', $catalogSave + ['id' => $catalogId, 'valid_until' => $pastDate], $admin);
            $expiredUrl = $catalogRoute . '?name=' . $marker . '&status=EXPIRED';
            self::assertSame([$catalogId], array_column($this->call('GET', $expiredUrl, null, $admin)['records'], 'id'));
            self::assertSame(409, $this->request('GET', $catalogRoute . '/download-pdf?id=' . $catalogId, ['Authorization' => 'Bearer ' . $admin])[0]);
            $this->call('POST', $catalogRoute . '/save', $catalogSave + ['id' => $catalogId], $admin);

            $sellScope = ['enabled' => true, 'customer_scope' => 'CUSTOMER', 'target_ids' => [$customerId], 'regions' => ['CN-NORTH'],
                'store_ids' => [0], 'public_catalog' => true];
            $this->call('POST', $tiersRoute, array_replace($tierInput, [
                'dealer_sell_scope' => $sellScope, 'dealer_order_multiple' => 2, 'dealer_max_quantity' => 500,
            ]), $admin);
            self::assertSame([], $this->call('GET', $direct, null, $mainToken)['records']);
            self::assertNull($this->call('GET', '/api/dealer/cart?store_id=0&details=1', null, $mainToken)['items'][0]['product']);
            self::assertSame([], $this->call('POST', '/api/dealer/cart', ['store_id' => 0, 'items' => []], $mainToken)['items']);
            $this->call('POST', '/api/customers/save', [
                'id' => $customerId, 'name_zh' => $marker, 'dealer_status' => 'ACTIVE',
                'dealer_price_level_id' => $directLevelId, 'dealer_sales_region' => 'CN-NORTH',
            ], $admin);
            self::assertSame([$productId], array_column($this->call('GET', $direct, null, $mainToken)['records'], 'id'));
            self::assertSame([], $this->call('GET', $store, null, $mainToken)['records']);
            $importRoute = '/api/sales-orders/assisted/import';
            $importInput = ['store_id' => 0, 'customer_id' => $customerId,
                'text' => "SKU,单位,数量\n{$marker},2\nBAR-{$marker},498\n不存在的SKU,2"];
            $imported = $this->call('POST', $importRoute, $importInput, $admin);
            self::assertSame([$productId], array_column($imported['items'], 'product_id'));
            self::assertSame([500], array_column($imported['items'], 'quantity'));
            self::assertSame([0], array_column($imported['items'], 'cart_quantity'));
            self::assertSame('4000.0000', $imported['items'][0]['amount']);
            self::assertSame([4], array_column($imported['errors'], 'line'));
            self::assertNull($imported['preview_key']);
            $storeImport = $this->call('POST', $importRoute, array_replace($importInput, ['store_id' => $storeId]), $admin);
            self::assertSame([], $storeImport['items']);
            self::assertSame([2, 3, 4], array_column($storeImport['errors'], 'line'));
            self::assertSame(403, $this->json('POST', $importRoute, $importInput, $mainToken)[0]);
            self::assertSame(401, $this->json('POST', $importRoute, $importInput)[0]);
            self::assertSame('4000.0000', $this->call('POST', $preview, $basket, $mainToken)['subtotal']);
            foreach ([3, 502] as $quantity) {
                $badBasket = ['store_id' => 0, 'items' => [['product_id' => $productId, 'quantity' => $quantity]]];
                self::assertNotSame(0, $this->json('POST', $preview, $badBasket, $mainToken)[1]['code']);
                self::assertNotSame(0, $this->json('POST', '/api/dealer/cart', $badBasket, $mainToken)[1]['code']);
            }
            $scopeDetail = $this->call('GET', '/api/products/detail?id=' . $productId, null, $admin)['detail'];
            self::assertEquals(array_replace($sellScope, ['public_catalog' => false]), $scopeDetail['dealer_sell_scope']);
            self::assertSame([], $this->call('GET', $catalogRoute . '/products?ids=' . $productId, null, $admin)['records']);
            self::assertSame([], $this->call('GET', $catalogRoute . '/preview?id=' . $catalogId, null, $admin)['preview']['products']);
            self::assertSame([], $this->call('POST', $sharedCatalog, ['share' => $catalogShare])['products']);
            [$pdfStatus, $pdf] = $this->request('GET', $catalogRoute . '/download-pdf?id=' . $catalogId, ['Authorization' => 'Bearer ' . $admin]);
            self::assertSame(200, $pdfStatus);
            self::assertStringStartsWith('%PDF-', $pdf);
            $workbench = $this->call('GET', '/api/dealer-orders/report?workbench=1&store_id=' . $storeId
                . '&customer_id=' . $customerId . '&from=1000-01-01&to=' . $today . '&trend_period=month', null, $admin);
            self::assertArrayHasKey('trend', $workbench);
            $queues = '/api/dealer-orders?awaiting_shipment=1&store_id=' . $storeId . '&customer_id=' . $customerId;
            self::assertSame($workbench['queue']['ship'], $this->call('GET', $queues, null, $admin)['total']);
            self::assertSame($workbench['queue']['overdue'], $this->call('GET', $queues . '&overdue=1', null, $admin)['total']);
            $afterSales = $this->call('GET', '/api/dealer-orders?after_sales=1&customer_id=' . $customerId, null, $admin);
            self::assertContains($id, array_column($afterSales['records'], 'id'));
            self::assertNotContains($tierOrderId, array_column($afterSales['records'], 'id'));

            $this->call('POST', $catalogRoute . '/revoke', ['id' => $catalogId], $admin);
            self::assertSame(404, $this->json('POST', $sharedCatalog, ['share' => $catalogShare])[1]['code']);
            $revokedUrl = $catalogRoute . '?name=' . $marker . '&status=REVOKED';
            self::assertSame([$catalogId], array_column($this->call('GET', $revokedUrl, null, $admin)['records'], 'id'));
            self::assertSame(409, $this->json('POST', $catalogRoute . '/save', $catalogSave + ['id' => $catalogId], $admin)[1]['code']);
            self::assertSame(409, $this->json('GET', $excelRoute, null, $admin)[1]['code']);
            self::assertSame(409, $this->json('POST', $catalogRoute . '/download-mail', ['id' => $catalogId, 'to' => 'catalog@example.com'], $admin)[1]['code']);

            // 发完一个商品后，其他商品的预占仍应使订单保持部分发货。
            $splitItems = [];
            foreach ([1, 2] as $position) {
                $sku = $marker . '-split-' . $position;
                $splitProductId = Db::table('products')->insertGetId(array_replace($product, [
                    'name_zh' => $sku, 'product_no' => $sku, 'sku_no' => $sku,
                    'dealer_standard_price' => '10.0000',
                ]));
                $splitProductIds[] = $splitProductId;
                $splitItems[] = ['product_id' => $splitProductId, 'quantity' => 1];
                Db::table('stock_ledgers')->insert([
                    'tenant_id' => $tenantId, 'warehouse_id' => $warehouse, 'product_id' => $splitProductId,
                    'change_type' => 'IN', 'source_type' => 'TEST', 'source_id' => $after,
                    'change_qty' => 1, 'occurred_at' => date('Y-m-d H:i:s'),
                ]);
            }
            $split = array_replace($order, ['items' => $splitItems]);
            $split['preview_key'] = $this->call('POST', $preview, $split, $mainToken)['preview_key'];
            $splitOrderId = $this->call('POST', '/api/dealer/orders/submit', $split + ['request_id' => $marker . 'split'], $mainToken)['id'];
            $this->call('POST', '/api/dealer-orders/confirm', ['id' => $splitOrderId, 'warehouse_id' => $warehouse], $admin);
            foreach (['PARTIAL', 'SHIPPED'] as $index => $expectedStatus) {
                $batch = $this->call('POST', '/api/dealer-orders/ship', [
                    'id' => $splitOrderId, 'request_id' => $marker . 'split-' . $index, 'items' => [$splitItems[$index]],
                ], $admin);
                self::assertSame($expectedStatus, $batch['shipping_status']);
                $batchDocumentId = $this->call('POST', $documents . '/issue', array_replace($documentForm, [
                    'order_id' => $splitOrderId, 'type' => 'INV', 'shipment_id' => $batch['id'],
                    'locale' => 'zh-CN', 'currency' => 'CNY', 'exchange_rate' => '1',
                ]), $admin)['id'];
                $detailPath = $dealerDocuments . '/detail?id=' . $batchDocumentId;
                $batchDocument = $this->call('GET', $detailPath, null, $mainToken)['document'];
                self::assertSame([$marker . '-split-' . ($index + 1)], array_column($batchDocument['items'], 'sku'));
                self::assertSame('10.00', $batchDocument['total']);
                Db::table('products')->where(['tenant_id' => $tenantId, 'id' => $splitProductIds[$index]])
                    ->update(['hs_code' => '123456']);
                self::assertSame($batchDocument, $this->call('GET', $detailPath, null, $mainToken)['document']);
            }

            $brandPath = '/api/products/brands';
            $brandMenu = Db::table('waimao_package_permissions')->where([
                'package_id' => Db::table('waimao_tenants')->where('id', $tenantId)->value('package_id'),
                'permission_key' => 'waimao.menu.DmsProductBrands',
            ]);
            $grant = (array)$brandMenu->first();
            self::assertNotEmpty($grant);
            $brandMenu->delete();
            try {
                self::assertSame(403, $this->json('GET', $brandPath, null, $admin)[0]);
            } finally {
                Db::table('waimao_package_permissions')->insert($grant);
            }
            $brandId = $this->call('POST', $brandPath . '/save', ['name' => $marker . ' brand'], $admin)['id'];
            $brands[] = $brandId;
            self::assertSame(409, $this->json('POST', $brandPath . '/save', ['name' => $marker . ' brand'], $admin)[1]['code']);
            $foreignBrand = Db::table('product_brands')->insertGetId(['tenant_id' => $tenantId + 1000000, 'name' => $marker]);
            $brands[] = $foreignBrand;
            $edited = array_replace($product, ['id' => $splitProductIds[0], 'name_zh' => $marker . '-split-1',
                'product_no' => $marker . '-split-1', 'sku_no' => $marker . '-split-1',
                'dealer_standard_price' => '10.0000', 'brand_id' => $foreignBrand]);
            self::assertSame(422, $this->json('POST', '/api/products/save', $edited, $admin)[1]['code']);
            $this->call('POST', '/api/products/save', array_replace($edited, ['brand_id' => $brandId]), $admin);
            $this->call('POST', $brandPath . '/save', ['id' => $brandId, 'name' => $marker . ' renamed'], $admin);
            self::assertSame(1, $this->call('GET', $brandPath . '?keyword=' . $marker, null, $admin)['records'][0]['product_count']);
            self::assertSame(409, $this->json('POST', $brandPath . '/delete', ['id' => $brandId], $admin)[1]['code']);
            $productList = $this->call('GET', '/api/products?brand_id=' . $brandId, null, $admin)['records'];
            self::assertSame([$splitProductIds[0]], array_column($productList, 'id'));
            self::assertSame($marker . ' renamed', $productList[0]['brand_name']);
            $brandsForStore = $this->call('GET', '/api/dealer/catalog?store_id=' . $storeId, null, $mainToken)['brands'];
            self::assertNotContains($brandId, array_column($brandsForStore, 'id'));
            $catalogByBrand = $this->call('GET', '/api/dealer/catalog?store_id=0&brand_id=' . $brandId, null, $mainToken);
            self::assertContains($brandId, array_column($catalogByBrand['brands'], 'id'));
            self::assertSame([$splitProductIds[0]], array_column($catalogByBrand['records'], 'id'));
            $staffProducts = '/api/dealer-orders/options?store_id=0&customer_id=' . $customerId . '&brand_id=' . $brandId;
            self::assertSame([$splitProductIds[0]], array_column($this->call('GET', $staffProducts, null, $admin)['records'], 'id'));
            $selectionName = $marker . '-selection';
            $this->call('POST', $catalogRoute . '/save', [
                'name' => $selectionName, 'product_scope' => 'BRAND', 'brand_id' => $brandId,
            ], $admin);
            $selectionCatalogId = (int)Db::table('product_catalogs')->where(['tenant_id' => $tenantId, 'name' => $selectionName])->value('id');
            $selectionDetails = $catalogRoute . '/detail?id=' . $selectionCatalogId;
            self::assertSame([$splitProductIds[0]], $this->call('GET', $selectionDetails, null, $admin)['detail']['product_ids']);
            self::assertSame(422, $this->json('POST', $catalogRoute . '/save', [
                'id' => $selectionCatalogId, 'name' => $selectionName, 'product_scope' => 'BRAND', 'brand_id' => $foreignBrand,
            ], $admin)[1]['code']);
            $internalAttribute = Db::table('product_attributes')->insertGetId([
                'tenant_id' => $tenantId, 'name' => '内部标记', 'code' => $marker, 'type' => 'text',
                'options' => '[]', 'dealer_visible' => false,
            ]);
            Db::table('products')->where('id', $splitProductIds[0])
                ->update(['custom_attributes' => json_encode([$internalAttribute => '内部值'], JSON_THROW_ON_ERROR)]);
            $detail = $this->call('GET', '/api/dealer/catalog?store_id=0&product_id=' . $splitProductIds[0], null, $mainToken)['records'][0];
            self::assertArrayNotHasKey('custom_attributes', $detail);
            self::assertNotContains($internalAttribute, array_column($detail['attributes'], 'id'));
            $this->call('POST', '/api/products/save', array_replace($edited, ['brand_id' => null]), $admin);
            $this->call('POST', $brandPath . '/delete', ['id' => $brandId], $admin);

            $categories = '/api/products/types';
            $parentName = $marker . ' parent';
            $childName = $marker . ' child';
            $this->call('POST', $categories . '/save', ['name' => $parentName], $admin);
            $parent = $this->call('GET', $categories . '?name=' . urlencode($parentName), null, $admin)['records'][0];
            $categoryIds[] = $parent['id'];
            $this->call('POST', $categories . '/save', ['name' => $childName, 'parent_id' => $parent['id']], $admin);
            $tree = $this->call('GET', $categories . '?name=' . urlencode($childName), null, $admin)['records'];
            self::assertSame($parent['id'], $tree[0]['id']);
            $child = $tree[0]['children'][0];
            self::assertSame($childName, $child['name']);
            $categoryIds[] = $child['id'];
            $this->call('POST', '/api/products/save', array_replace($edited, ['brand_id' => null, 'category_id' => $child['id']]), $admin);
            $this->call('POST', $catalogRoute . '/save', [
                'id' => $selectionCatalogId, 'name' => $selectionName, 'product_scope' => 'CATEGORY', 'category_id' => $parent['id'],
            ], $admin);
            self::assertSame([$splitProductIds[0]], $this->call('GET', $selectionDetails, null, $admin)['detail']['product_ids']);
            $picker = $catalogRoute . '/products?keyword=' . $marker . '-split-&limit=1';
            $first = $this->call('GET', $picker, null, $admin);
            $second = $this->call('GET', $picker . '&page=2', null, $admin);
            self::assertSame(2, $first['total']);
            self::assertSame(array_reverse($splitProductIds), [...array_column($first['records'], 'id'), ...array_column($second['records'], 'id')]);
            $tree = $this->call('GET', $categories . '?name=' . urlencode($childName), null, $admin)['records'];
            self::assertSame(1, $tree[0]['children'][0]['product_count']);
            $descendants = $this->call('GET', '/api/products?category_id=' . $parent['id'], null, $admin)['records'];
            self::assertSame([$splitProductIds[0]], array_column($descendants, 'id'));
            $dealerCategory = $this->call('GET', '/api/dealer/catalog?store_id=0&category_id=' . $parent['id'], null, $mainToken);
            self::assertContains($parent['id'], array_column($dealerCategory['categories'], 'id'));
            self::assertSame([$splitProductIds[0]], array_column($dealerCategory['records'], 'id'));

            $templates = '/api/products/spec-templates';
            $axes = "口味=原味,海盐\n规格=250g,500g";
            $specTemplateIds[] = $this->call('POST', $templates . '/save', ['name' => $marker, 'axes' => $axes], $admin)['id'];
            $specTemplateIds[] = Db::table('product_spec_templates')->insertGetId([
                'tenant_id' => $tenantId + 1000000, 'name' => $marker, 'axes' => '[]',
            ]);
            $templateList = $this->call('GET', $templates . '?keyword=' . $marker, null, $admin)['records'];
            self::assertSame([$specTemplateIds[0]], array_column($templateList, 'id'));
            self::assertSame(['name' => '口味', 'values' => ['原味', '海盐']], $templateList[0]['axes'][0]);
            $this->call('POST', $templates . '/save', [
                'id' => $specTemplateIds[0], 'name' => $marker . ' updated', 'axes' => $axes,
            ], $admin);
            self::assertSame($marker . ' updated', $this->call('GET', $templates . '?keyword=' . $marker, null, $admin)['records'][0]['name']);
            self::assertSame(422, $this->json('POST', $templates . '/save', [
                'name' => $marker, 'axes' => "口味=原味\n口味=海盐",
            ], $admin)[1]['code']);
            self::assertSame(404, $this->json('POST', $templates . '/save', [
                'id' => $specTemplateIds[1], 'name' => $marker, 'axes' => $axes,
            ], $admin)[1]['code']);

            $productIdToExpand = $splitProductIds[0];
            $specInput = array_replace($edited, [
                'brand_id' => null, 'category_id' => $child['id'], 'spec_zh' => '口味：原味 / 规格：250g',
                'detail_html' => '<p><strong>冲泡说明</strong></p>',
            ]);
            $variants = [
                ['sku_no' => $marker . '-original-500', 'spec_zh' => '口味：原味 / 规格：500g'],
                ['sku_no' => $marker . '-salt-250', 'spec_zh' => '口味：海盐 / 规格：250g'],
                ['sku_no' => $marker . '-salt-500', 'spec_zh' => '口味：海盐 / 规格：500g'],
            ];
            $createGrant = Db::table('waimao_package_permissions')->where([
                'package_id' => Db::table('waimao_tenants')->where('id', $tenantId)->value('package_id'),
                'permission_key' => 'waimao.page.product_list.create',
            ]);
            $grant = (array)$createGrant->first();
            self::assertNotEmpty($grant);
            $createGrant->delete();
            try {
                self::assertSame(403, $this->json('POST', '/api/products/save', $specInput + ['variants' => $variants], $admin)[1]['code']);
            } finally {
                Db::table('waimao_package_permissions')->insert($grant);
            }
            $conflict = $variants;
            $conflict[2]['spec_zh'] = $specInput['spec_zh'];
            $failure = $this->json('POST', '/api/products/save', $specInput + ['variants' => $conflict], $admin)[1];
            self::assertSame(409, $failure['code'], $failure['msg']);
            self::assertNull(Db::table('products')->where('id', $productIdToExpand)->value('variant_parent_id'));
            self::assertFalse(Db::table('products')->whereIn('product_no', array_column($variants, 'sku_no'))->exists());
            self::assertSame($productIdToExpand, $this->call('POST', '/api/products/save', $specInput + ['variants' => $variants], $admin)['product_id']);
            $group = $this->call('GET', '/api/products/detail?id=' . $productIdToExpand, null, $admin)['detail']['variants'];
            $splitProductIds = [...$splitProductIds, ...array_column($group, 'id')];
            self::assertSame(array_column($variants, 'sku_no'), array_column($group, 'sku_no'));
            $secondSku = $this->call('GET', '/api/products/detail?id=' . $group[1]['id'], null, $admin)['detail'];
            self::assertContains($productIdToExpand, array_column($secondSku['variants'], 'id'));
            $bulkConflict = $this->json('POST', '/api/products/bulk-content', [
                'ids' => implode(',', array_column($group, 'id')),
                'field_key' => 'sku_no', 'mode' => 'replace', 'content' => $marker . '-same',
            ], $admin)[1];
            self::assertSame(409, $bulkConflict['code'], $bulkConflict['msg']);
            self::assertSame(array_column($variants, 'sku_no'), Db::table('products')->whereIn('id', array_column($group, 'id'))
                ->orderBy('id')->pluck('sku_no')->all());
            $dealerSku = $this->call('GET', '/api/dealer/catalog?store_id=0&product_id=' . $group[1]['id'], null, $mainToken)['records'][0];
            self::assertSame($variants[1]['spec_zh'], $dealerSku['spec_zh']);
            self::assertSame($specInput['detail_html'], $dealerSku['detail_html']);
            $catalog = $this->call('GET', '/api/dealer/catalog?store_id=0&keyword=' . $marker, null, $mainToken)['records'];
            self::assertNotEmpty($catalog);
            self::assertArrayNotHasKey('detail_html', $catalog[0]);

            // 第三件走换货，前两件已有仅退款与退货流水。
            Db::table('products')->where(['tenant_id' => $tenantId, 'id' => $productId])
                ->update(['dealer_min_quantity' => 1, 'dealer_order_multiple' => 1, 'dealer_sell_scope' => null]);
            $exchangeId = $this->call('POST', $returnPath, array_replace($case, [
                'order_id' => $attributed, 'shipment_id' => $paidBatch, 'kind' => 'EXCHANGE',
                'request_id' => $marker . 'exchange', 'reason' => '换出订单回归测试',
            ]), $mainToken)['id'];
            $exchangeDraft = array_replace($assigned, [
                'submit' => false, 'exchange_return_id' => $exchangeId, 'request_id' => $marker . 'exchangeorder',
                'items' => [['product_id' => $productId, 'quantity' => 1]], 'sales_shares' => [$ownerId => '100'],
            ]);
            $assistedRoute = '/api/sales-orders/assisted';
            self::assertSame(409, $this->json('POST', $assistedRoute, $exchangeDraft, $admin)[1]['code']);
            $this->call('POST', $changePath, ['id' => $exchangeId, 'action' => 'approve', 'reason' => '同意换货'], $admin);
            $this->call('POST', $changePath, ['id' => $exchangeId, 'action' => 'receive', 'reason' => '换货原件验收', 'good' => $exchangeDraft['items']], $admin);
            $exchangeQuery = Db::table('dealer_returns')->where(['tenant_id' => $tenantId, 'id' => $exchangeId]);
            self::assertSame('EXCHANGE_READY', $exchangeQuery->value('status'));
            self::assertEquals(1, Db::table('dealer_store_stock_ledgers')->where([
                'tenant_id' => $tenantId, 'store_id' => $storeId, 'source_type' => 'DEALER_RETURN', 'source_id' => $exchangeId,
            ])->value('change_qty'));
            self::assertSame(409, $this->json('POST', $assistedRoute, array_replace($exchangeDraft, ['store_id' => 0]), $admin)[1]['code']);
            self::assertSame(422, $this->json('POST', $assistedRoute, array_replace($exchangeDraft, [
                'items' => [['product_id' => $productId, 'quantity' => 2]],
            ]), $admin)[1]['code']);
            $exchangePreview = $this->call('POST', $assistedRoute, $exchangeDraft, $admin);
            self::assertSame($exchangeQuery->value('amount'), $exchangePreview['exchange_credit']);
            self::assertNotSame('0.0000', $exchangePreview['exchange_difference']);
            self::assertSame(\app\service\Money::sub($exchangePreview['total'], $exchangePreview['exchange_credit']), $exchangePreview['exchange_difference']);
            $exchangeSubmit = array_replace($exchangeDraft, ['submit' => true, 'preview_key' => $exchangePreview['preview_key']]);
            $exchangeOrder = $this->call('POST', $assistedRoute, $exchangeSubmit, $admin);
            self::assertSame($exchangeOrder, $this->call('POST', $assistedRoute, $exchangeSubmit, $admin));
            self::assertSame(409, $this->json('POST', $assistedRoute, array_replace($exchangeSubmit, ['request_id' => $marker . 'exchangeagain']), $admin)[1]['code']);
            $cancelledExchange = $this->call('POST', '/api/dealer/orders/cancel', [
                'id' => $exchangeOrder['id'], 'reason' => '取消后重新登记换出单',
            ], $mainToken);
            self::assertSame('DEALER_CANCELLED', $cancelledExchange['status']);
            $newDraft = array_replace($exchangeDraft, ['request_id' => $marker . 'exchangeagain']);
            $newPreview = $this->call('POST', $assistedRoute, $newDraft, $admin);
            $newOrder = $this->call('POST', $assistedRoute, array_replace($newDraft, [
                'submit' => true, 'preview_key' => $newPreview['preview_key'],
            ]), $admin);
            self::assertNotSame($exchangeOrder['id'], $newOrder['id']);
            self::assertEquals($newOrder['id'], $exchangeQuery->value('exchange_order_id'));
            $exchangeOrder = $newOrder;
            $this->call('POST', '/api/dealer-orders/confirm', ['id' => $exchangeOrder['id']], $storeToken);
            $exchangeShipment = $this->call('POST', '/api/dealer-orders/ship', [
                'id' => $exchangeOrder['id'], 'request_id' => $marker . 'exchangeship', 'items' => $exchangeDraft['items'],
            ], $admin)['id'];
            $this->call('POST', '/api/dealer/orders/receive', ['id' => $exchangeOrder['id'], 'shipment_id' => $exchangeShipment], $mainToken);
            $record = $this->call('GET', $returnPath . '?kind=EXCHANGE&keyword=' . urlencode('#' . $exchangeId), null, $mainToken)['records'][0];
            self::assertSame(['COMPLETED', $exchangeOrder['sales_no'], $exchangePreview['exchange_difference']],
                [$record['status'], $record['exchange_order_no'], $record['exchange_difference']]);
            self::assertEquals(-1, Db::table('dealer_store_stock_ledgers')->where([
                'tenant_id' => $tenantId, 'store_id' => $storeId, 'source_type' => 'DEALER_SHIPMENT', 'source_id' => $exchangeShipment,
            ])->value('change_qty'));
            self::assertSame($exchangePreview['total'], (clone $bill)->where('source_id', $exchangeShipment)->value('total_amount'));
            self::assertSame('0.0000', (clone $bill)->where('source_id', $paidBatch)->value('total_amount'));
            self::assertSame('-12.0000', (clone $reversedEvent)->sum('amount'));
            self::assertSame('4.0000', Db::table('dealer_commission_events')->where([
                'tenant_id' => $tenantId, 'order_id' => $exchangeOrder['id'], 'shipment_id' => $exchangeShipment, 'recipient_id' => $ownerId,
            ])->value('amount'));

            $basePurchase = $this->call('GET', $purchasePath . $storeId . $purchaseDay, null, $mainToken);
            $partialOrder = array_replace($storeOrder, ['request_id' => $marker . 'statspartial']);
            $partialPreview = $this->call('POST', $preview, $partialOrder, $mainToken);
            $partialOrder['preview_key'] = $partialPreview['preview_key'];
            $partialId = $this->call('POST', '/api/dealer/orders/submit', $partialOrder, $mainToken)['id'];
            Db::table('dealer_store_stock_ledgers')->insert(array_replace($stock, [
                'source_type' => 'TEST_PURCHASE_STATS', 'source_id' => $partialId, 'change_qty' => 3,
            ]));
            $this->call('POST', '/api/dealer-orders/confirm', ['id' => $partialId], $admin);
            $partialBatch = $this->call('POST', '/api/dealer-orders/ship', [
                'id' => $partialId, 'request_id' => $marker . 'statspartialship',
                'items' => [['product_id' => $productId, 'quantity' => 1]],
            ], $admin)['id'];
            self::assertSame('DEALER_PARTIAL_CANCELLED', $this->call('POST', '/api/dealer-orders/cancel', [
                'id' => $partialId, 'reason' => '验收取消未发部分',
            ], $admin)['status']);
            $partialPurchase = $this->call('GET', $purchasePath . $storeId . $purchaseDay, null, $mainToken);
            self::assertSame($basePurchase['order_count'] + 1, $partialPurchase['order_count']);
            self::assertSame(1.0, (float)$partialPurchase['records'][0]['quantity'] - (float)$basePurchase['records'][0]['quantity']);
            $partialPrice = Db::table('sales_order_items')->where(['tenant_id' => $tenantId, 'sales_order_id' => $partialId])->value('unit_price');
            self::assertSame($partialPrice, bcsub($partialPurchase['order_amount'], $basePurchase['order_amount'], 4));
            self::assertSame('DEALER_COMPLETED', $this->call('POST', '/api/dealer/orders/receive', [
                'id' => $partialId, 'shipment_id' => $partialBatch,
            ], $mainToken)['status']);
            self::assertSame($partialPurchase, $this->call('GET', $purchasePath . $storeId . $purchaseDay, null, $mainToken));

            $storePromotion = array_replace($promotion, [
                'name' => $marker . '门店满减', 'store_id' => $storeId, 'level_id' => $storeLevelId,
                'minimum_amount' => '250', 'discount_amount' => '30',
            ]);
            $storePromotionId = $this->call('POST', $promotionUrl . '/save', $storePromotion, $admin)['id'];
            Db::table('dealer_commission_rules')->where(['tenant_id' => $tenantId, 'id' => $specificRuleId])
                ->update(['calculation' => 'RATE', 'value' => '10']);
            $assistedOrder = array_replace($assigned, ['request_id' => $marker . 'store-promotion', 'submit' => false]);
            $storePreview = $this->call('POST', '/api/sales-orders/assisted', $assistedOrder, $storeToken);
            self::assertSame($storePromotionId, $storePreview['promotion']['id']);
            self::assertNull($storePreview['commission_estimate']);
            self::assertSame('30.0000', $storePreview['discount']);
            $promoOrderId = $this->call('POST', '/api/sales-orders/assisted', array_replace($assistedOrder, [
                'preview_key' => $storePreview['preview_key'], 'submit' => true, 'sales_shares' => [$ownerId => '100'],
            ]), $storeToken)['id'];
            Db::table('dealer_store_stock_ledgers')->insert(array_replace($stock, [
                'source_type' => 'TEST_PROMOTION', 'source_id' => $promoOrderId, 'change_qty' => 3,
            ]));
            $this->call('POST', '/api/dealer-orders/confirm', ['id' => $promoOrderId], $admin);
            $promoBatches = [];
            foreach ([1, 2] as $quantity) {
                $promoBatches[] = $this->call('POST', '/api/dealer-orders/ship', [
                    'id' => $promoOrderId, 'request_id' => $marker . 'promoship' . $quantity,
                    'items' => [['product_id' => $productId, 'quantity' => $quantity]],
                ], $admin)['id'];
            }
            self::assertSame($storePreview['total'], Db::table('receivables')
                ->where(['tenant_id' => $tenantId, 'source_type' => 'DEALER_SHIPMENT'])
                ->whereIn('source_id', $promoBatches)->sum('total_amount'));
            $commission = Db::table('dealer_commission_events')->where([
                'tenant_id' => $tenantId, 'order_id' => $promoOrderId, 'recipient_id' => $ownerId,
                'calculation' => 'RATE',
            ]);
            self::assertSame(2, (clone $commission)->count());
            self::assertSame(bcsub($storePreview['subtotal'], '30', 4), (clone $commission)->sum('calculation_base'));
            self::assertSame(bcdiv(bcsub($storePreview['subtotal'], '30', 4), '10', 4), $commission->sum('amount'));

            $giftPromotion = array_replace($storePromotion, [
                'id' => $storePromotionId, 'name' => $marker . '门店满赠', 'gift_product_id' => $productId, 'gift_quantity' => 2,
            ]);
            $this->call('POST', $promotionUrl . '/save', $giftPromotion, $admin);
            $giftOptions = $this->call('GET', $promotionUrl . '?gift_keyword=' . $marker, null, $admin)['products'];
            self::assertContains($productId, array_column($giftOptions, 'id'));
            $giftDraft = array_replace($storeOrder, ['request_id' => $marker . 'gift']);
            $stockEntry = Db::table('dealer_store_stock_ledgers')->insertGetId(array_replace($stock, [
                'source_type' => 'TEST_GIFT', 'source_id' => $promoOrderId, 'change_qty' => 5,
            ]));
            $giftPreview = $this->call('POST', $preview, $giftDraft, $mainToken);
            self::assertSame([$storePromotionId, 2], [$giftPreview['promotion']['id'], $giftPreview['promotion']['gift']['quantity']]);
            self::assertSame([5, 2], [$giftPreview['items'][0]['quantity'], $giftPreview['items'][0]['gift_quantity']]);
            self::assertSame('0.0000', $giftPreview['discount']);
            Db::table('dealer_store_stock_ledgers')->where('id', $stockEntry)->update(['change_qty' => -100]);
            $withoutGift = $this->call('POST', $preview, $giftDraft, $mainToken);
            self::assertArrayNotHasKey('promotion', $withoutGift);
            self::assertSame(3, $withoutGift['items'][0]['quantity']);
            self::assertSame(409, $this->json('POST', '/api/dealer/orders/submit',
                array_replace($giftDraft, ['preview_key' => $giftPreview['preview_key']]), $mainToken)[1]['code']);
            Db::table('dealer_store_stock_ledgers')->where('id', $stockEntry)->update(['change_qty' => 5]);
            Db::table('dealer_commission_rules')->where('id', $specificRuleId)->update(['calculation' => 'FIXED_PER_UNIT', 'value' => '4']);
            $giftAssisted = $this->call('POST', '/api/sales-orders/assisted', $assistedOrder, $storeToken);
            self::assertSame($giftPreview['promotion'], $giftAssisted['promotion']);
            $giftOrderId = $this->call('POST', '/api/sales-orders/assisted', array_replace($assistedOrder, [
                'request_id' => $marker . 'staffgift', 'preview_key' => $giftAssisted['preview_key'], 'submit' => true,
                'sales_shares' => [$ownerId => '100'],
            ]), $storeToken)['id'];
            $this->call('POST', '/api/dealer-orders/confirm', ['id' => $giftOrderId], $admin);
            self::assertSame('5.0000', Db::table('dealer_stock_reservations')->where(['tenant_id' => $tenantId, 'order_id' => $giftOrderId])->value('quantity'));
            $giftBatchIds = [];
            foreach ([2, 2, 1] as $index => $quantity) {
                $giftBatchIds[] = $this->call('POST', '/api/dealer-orders/ship', [
                    'id' => $giftOrderId, 'request_id' => $marker . 'giftship' . $index,
                    'items' => [['product_id' => $productId, 'quantity' => $quantity]],
                ], $admin)['id'];
            }
            $giftBatches = Db::table('dealer_shipments')->where(['tenant_id' => $tenantId, 'order_id' => $giftOrderId])->orderBy('id')->get();
            self::assertSame([0, 1, 1], $giftBatches->map(static fn ($batch) => json_decode($batch->items, true)[0]['gift_quantity'])->all());
            self::assertSame($giftPreview['subtotal'], Db::table('dealer_shipments')
                ->where(['tenant_id' => $tenantId, 'order_id' => $giftOrderId])->sum('amount'));
            $giftBills = Db::table('receivables')->where(['tenant_id' => $tenantId, 'source_type' => 'DEALER_SHIPMENT'])->whereIn('source_id', $giftBatchIds);
            self::assertSame(2, (clone $giftBills)->count());
            self::assertSame($giftAssisted['total'], $giftBills->sum('total_amount'));
            $giftEvents = Db::table('dealer_commission_events')->where(['tenant_id' => $tenantId, 'order_id' => $giftOrderId, 'recipient_id' => $ownerId]);
            self::assertSame(2, (clone $giftEvents)->count());
            self::assertSame('12.0000', (clone $giftEvents)->sum('amount'));
            foreach ($giftBatchIds as $batchId) {
                $this->call('POST', '/api/dealer/orders/receive', ['id' => $giftOrderId, 'shipment_id' => $batchId], $mainToken);
            }
            $giftReturn = array_replace($case, [
                'order_id' => $giftOrderId, 'shipment_id' => $giftBatchIds[1],
                'kind' => 'REFUND_ONLY', 'request_id' => $marker . 'gift-return',
                'items' => [['product_id' => $productId, 'quantity' => 2]],
            ]);
            self::assertSame(409, $this->json('POST', $returnPath, $giftReturn, $mainToken)[1]['code']);
            $giftReturn['items'][0]['quantity'] = 1;
            $giftReturnId = $this->call('POST', $returnPath, $giftReturn, $mainToken)['id'];
            $this->call('POST', $changePath, ['id' => $giftReturnId, 'action' => 'approve', 'reason' => '核对赠品批次付费件退款'], $admin);
            self::assertSame('-4.0000', (clone $giftEvents)->whereNotNull('reverses_id')->value('amount'));
            $giftInvoice = $this->call('POST', $documents . '/issue', array_replace($documentForm, [
                'order_id' => $giftOrderId, 'type' => 'INV', 'shipment_id' => $giftBatchIds[2], 'currency' => 'CNY', 'exchange_rate' => '1',
            ]), $admin)['id'];
            $giftDocument = json_decode(Db::table('dealer_trade_documents')->where(['tenant_id' => $tenantId, 'id' => $giftInvoice])
                ->value('snapshot'), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame([1, '0.0000', '0.00'], [
                $giftDocument['items'][0]['gift_quantity'], $giftDocument['items'][0]['unit_price'], $giftDocument['items'][0]['amount'],
            ]);

            $otherGift = $splitProductIds[1];
            $otherPromotion = array_replace($giftPromotion, ['gift_product_id' => $otherGift, 'gift_quantity' => 1]);
            $this->call('POST', $promotionUrl . '/save', $otherPromotion, $admin);
            self::assertArrayNotHasKey('promotion', $this->call('POST', $preview, $giftDraft, $mainToken));
            Db::table('sales_store_products')->insert(['tenant_id' => $tenantId, 'store_id' => $storeId, 'product_id' => $otherGift]);
            Db::table('dealer_store_stock_ledgers')->insert(array_replace($stock, [
                'product_id' => $otherGift, 'source_type' => 'TEST_GIFT', 'source_id' => $giftOrderId, 'change_qty' => 1,
            ]));
            $withOtherGift = $this->call('POST', $preview, $giftDraft, $mainToken);
            $giftEstimate = $this->call('POST', '/api/sales-orders/assisted', $assistedOrder, $admin);
            self::assertSame('促销赠品', $giftEstimate['price_reasons'][$otherGift]);
            self::assertNotNull($giftEstimate['commission_estimate']);
            $giftLine = array_column($withOtherGift['items'], null, 'id')[$otherGift];
            self::assertNotContains($giftLine['name_zh'] . '未开启销售提成', $giftEstimate['commission_estimate']['notes']);
            self::assertNotContains($giftLine['name_zh'] . '有参与方未匹配到有效规则', $giftEstimate['commission_estimate']['notes']);
            self::assertSame([1, 1, '0.0000', '0.0000'], [$giftLine['quantity'], $giftLine['gift_quantity'], $giftLine['price'], $giftLine['amount']]);

            $quotedProduct = Db::table('products')->where(['tenant_id' => $tenantId, 'id' => $productId]);
            $box = ['unit_code' => 'QA_BOX', 'factor' => 3, 'price' => '10.0000', 'suggested_retail_price' => null];
            $quotedProduct->update(['dealer_order_units' => json_encode([$box], JSON_THROW_ON_ERROR),
                'dealer_min_quantity' => 1, 'dealer_order_multiple' => 1, 'dealer_max_quantity' => null]);
            $mixedQuote = array_replace($quoteDraft, ['items' => [
                ['product_id' => $productId, 'quantity' => 3],
                ['product_id' => $productId, 'quantity' => 1, 'unit_code' => 'QA_BOX'],
            ]]);
            $liveQuote = $this->call('POST', '/api/dealer-quotes/save', $mixedQuote, $admin)['id'];
            $staleBoxQuote = $this->call('POST', '/api/dealer-quotes/save', $mixedQuote, $admin)['id'];
            $view = $this->call('GET', '/api/dealer-quotes?id=' . $liveQuote, null, $admin)['quote'];
            $line = Db::table('quotation_items')->where(['tenant_id' => $tenantId, 'quotation_id' => $liveQuote, 'unit_code' => 'QA_BOX'])->first();
            self::assertSame(['1.0000', $view['items'][1]['amount']], [$line->quantity, $line->amount]);
            $this->call('POST', '/api/dealer-quotes/change', ['id' => $liveQuote, 'action' => 'publish'], $admin);
            $this->call('POST', '/api/dealer/quotes/change', ['id' => $liveQuote, 'action' => 'accept'], $mainToken);
            $xlsxPath = '/api/dealer/quotes?id=' . $liveQuote . '&format=xlsx';
            [$xlsxStatus, $quoteXlsx] = $this->request('GET', $xlsxPath, ['Authorization' => 'Bearer ' . $mainToken]);
            self::assertSame(200, $xlsxStatus);
            self::assertStringStartsWith("PK\x03\x04", $quoteXlsx);
            self::assertSame(404, $this->json('GET', '/api/dealer/quotes?id=' . $staleBoxQuote . '&format=xlsx', null, $mainToken)[1]['code']);
            $quotedProduct->update(['dealer_order_units' => null]);
            self::assertSame(409, $this->json('POST', '/api/dealer-quotes/change', ['id' => $staleBoxQuote, 'action' => 'publish'], $admin)[1]['code']);
            $conversion = array_replace($order, ['store_id' => 0, 'items' => [], 'quote_id' => $liveQuote,
                'request_id' => $marker . '-mixed-quote']);
            $quotedPreview = $this->call('POST', $preview, $conversion, $mainToken);
            self::assertSame([$view['final_amount'], 6, ['QA_BOX']], [$quotedPreview['total'], $quotedPreview['items'][0]['quantity'],
                array_values(array_intersect(['QA_BOX'], array_column($quotedPreview['items'][0]['order_lines'], 'unit_code')))]);
            $conversion['preview_key'] = $quotedPreview['preview_key'];
            $converted = $this->call('POST', '/api/dealer/orders/submit', $conversion, $mainToken);
            self::assertSame($converted['id'], $this->call('POST', '/api/dealer/orders/submit', $conversion, $mainToken)['id']);
            self::assertSame(409, $this->json('POST', $preview, $conversion, $mainToken)[1]['code']);
            self::assertSame(409, $this->json('POST', '/api/dealer/orders/submit', array_replace($conversion, [
                'request_id' => $marker . '-mixed-quote-duplicate',
            ]), $mainToken)[1]['code']);

            // 跨门店临时调货：未关联该门店的经销商可由该门店代客下单，保留归属业务员并在经销商订单列表合并可见。
            $transferStoreId = $this->call('POST', '/api/stores/save', [
                'name' => $marker . '调货店', 'mode' => 'SHARED', 'enabled' => 1, 'manager_id' => 1,
                'product_ids' => [$productId], 'customer_pricing_enabled' => 0,
            ], $admin)['id'];
            $transferCustomers = $this->call('GET', '/api/dealer-orders/options?store_id=' . $transferStoreId . '&keyword=' . $customerNo, null, $admin)['customers'];
            self::assertSame([$customerId], array_column($transferCustomers, 'id'));
            self::assertTrue($transferCustomers[0]['is_temporary_transfer']);
            $transferItems = [['product_id' => $productId, 'quantity' => 3]];
            $transferPreview = $this->call('POST', '/api/sales-orders/assisted', [
                'store_id' => $transferStoreId, 'customer_id' => $customerId, 'items' => $transferItems,
            ], $admin);
            self::assertTrue($transferPreview['is_temporary_transfer']);
            $transferOrder = $this->call('POST', '/api/sales-orders/assisted', [
                'submit' => true, 'store_id' => $transferStoreId, 'customer_id' => $customerId, 'items' => $transferItems,
                'preview_key' => $transferPreview['preview_key'], 'request_id' => $marker . '-temp-transfer',
                'delivery' => 'PICKUP', 'recipient' => '调货收货人', 'phone' => '13800001234',
            ], $admin);
            $transferRow = Db::table('sales_orders')->where('id', $transferOrder['id'])->first(['dealer_store_id', 'owner_user_id']);
            self::assertSame($transferStoreId, (int)$transferRow->dealer_store_id);
            self::assertSame((int)Db::table('customers')->where('id', $customerId)->value('owner_user_id'), (int)$transferRow->owner_user_id);
            $filteredTransfers = $this->call('GET', '/api/dealer-orders?temporary_transfer=1&id=' . $transferOrder['id'], null, $admin)['records'];
            self::assertCount(1, $filteredTransfers);
            self::assertTrue($filteredTransfers[0]['is_temporary_transfer']);
            self::assertSame([], $this->call('GET', '/api/dealer-orders?temporary_transfer=0&id=' . $transferOrder['id'], null, $admin)['records']);
            $dealerMergedOrders = $this->call('GET', '/api/dealer/orders?id=' . $transferOrder['id'], null, $mainToken)['records'];
            self::assertCount(1, $dealerMergedOrders);
            self::assertTrue($dealerMergedOrders[0]['is_temporary_transfer']);
            $dealerDirectScoped = $this->call('GET', '/api/dealer/orders?store_id=0&id=' . $transferOrder['id'], null, $mainToken)['records'];
            self::assertCount(1, $dealerDirectScoped);
            self::assertTrue($dealerDirectScoped[0]['is_temporary_transfer']);
        } finally {
            $audit->delete();
            $standardFormat = Db::table('system_settings')->where($standardFormatKey);
            if ($originalStandardFormat === null) {
                $standardFormat->delete();
            } else {
                $standardFormat->update([
                    'setting_value' => $originalStandardFormat->setting_value, 'updated_at' => $originalStandardFormat->updated_at,
                ]);
            }
            Db::table('doc_templates')->where(['tenant_id' => $tenantId, 'template_type' => 'DEALER_QUOTE'])
                ->where('template_name', 'like', $marker . '%')->delete();
            if ($originalAfterSales === null) {
                Db::table('system_settings')->where($afterSalesSetting)->delete();
            } else {
                Db::table('system_settings')->where($afterSalesSetting)->update([
                    'setting_value' => $originalAfterSales->setting_value, 'updated_at' => $originalAfterSales->updated_at,
                ]);
            }
            if ($originalTax === null) {
                Db::table('system_settings')->where($taxSetting)->delete();
            } else {
                Db::table('system_settings')->where($taxSetting)->update(['setting_value' => $originalTax->setting_value]);
            }
            if (!$transferAlreadyAllowed) {
                $transferPermission->delete();
            }
            foreach ($temporaryPackageGrants as $grant) {
                Db::table('waimao_package_permissions')->where($grant)->delete();
            }
            if ($ownerId > 0) {
                Db::table('dealer_commission_rules')->where(['tenant_id' => $tenantId, 'recipient_type' => 'EMPLOYEE', 'recipient_id' => $ownerId])->delete();
                foreach (['dealer_performance_targets', 'payroll_slips', 'employee_salary_profiles', 'waimao_user_tokens', 'user_roles'] as $table) {
                    Db::table($table)->where(['tenant_id' => $tenantId, 'user_id' => $ownerId])->delete();
                }
                Db::table('users')->where(['tenant_id' => $tenantId, 'id' => $ownerId])->delete();
            }
            if ($rfqEmployeeId > 0) {
                Db::table('user_roles')->where(['tenant_id' => $tenantId, 'user_id' => $rfqEmployeeId])->delete();
                Db::table('waimao_user_tokens')->where(['tenant_id' => $tenantId, 'user_id' => $rfqEmployeeId])->delete();
                Db::table('users')->where(['tenant_id' => $tenantId, 'id' => $rfqEmployeeId])->delete();
            }
            if ($rfqEmployeeRole > 0) {
                Db::table('role_permissions')->where(['tenant_id' => $tenantId, 'role_id' => $rfqEmployeeRole])->delete();
                Db::table('roles')->where(['tenant_id' => $tenantId, 'id' => $rfqEmployeeRole])->delete();
            }
            if ($ownerRole > 0) {
                Db::table('role_permissions')->where(['tenant_id' => $tenantId, 'role_id' => $ownerRole])->delete();
                Db::table('roles')->where(['tenant_id' => $tenantId, 'id' => $ownerRole])->delete();
            }
            Db::table('dealer_rebate_policies')->where(['tenant_id' => $tenantId, 'name' => $marker . '返利'])->delete();
            Db::table('dealer_promotions')->where('tenant_id', $tenantId)->where('name', 'like', $marker . '%')->delete();
            if ($customerId > 0) {
                $scope = ['tenant_id' => $tenantId, 'customer_id' => $customerId];
                Db::table('dealer_credit_policies')->where($scope)->delete();
                $rfqs = Db::table('dealer_rfqs')->where($scope);
                $rfqIds = (clone $rfqs)->select('id');
                Db::table('dealer_rfq_items')->where('tenant_id', $tenantId)->whereIn('rfq_id', $rfqIds)->delete();
                Db::table('dealer_rfq_messages')->where('tenant_id', $tenantId)->whereIn('rfq_id', $rfqIds)->delete();
                $rfqs->delete();
                $users = Db::table('dealer_users')->where($scope);
                Db::table('dealer_carts')->where('tenant_id', $tenantId)->whereIn('dealer_user_id', (clone $users)->select('id'))->delete();
                Db::table('dealer_sessions')->where('tenant_id', $tenantId)->whereIn('dealer_user_id', (clone $users)->select('id'))->delete();
                $users->delete();
                $orders = Db::table('sales_orders')->where($scope);
                $orderIds = (clone $orders)->pluck('id');
                $batches = Db::table('dealer_shipments')->where('tenant_id', $tenantId)->whereIn('order_id', $orderIds);
                $vouchers = Db::table('dealer_payment_vouchers')->where($scope);
                Db::table('dealer_payment_allocations')->where('tenant_id', $tenantId)
                    ->whereIn('voucher_id', $vouchers->select('id'))->delete();
                Db::table('receivables')->where(['tenant_id' => $tenantId, 'source_type' => 'DEALER_SHIPMENT'])
                    ->whereIn('source_id', (clone $batches)->select('id'))->delete();
                $batches->delete();
                foreach (['dealer_stock_reservations', 'dealer_commission_events', 'dealer_returns', 'dealer_trade_documents'] as $table) {
                    Db::table($table)->where('tenant_id', $tenantId)->whereIn('order_id', $orderIds)->delete();
                }
                Db::table('sales_order_items')->where('tenant_id', $tenantId)
                    ->whereIn('sales_order_id', (clone $orders)->select('id'))->delete();
                $orders->delete();
                $quotes = Db::table('quotations')->where($scope);
                Db::table('quotation_items')->where('tenant_id', $tenantId)->whereIn('quotation_id', (clone $quotes)->select('id'))->delete();
                Db::table('dealer_quote_mail_drafts')->where('tenant_id', $tenantId)
                    ->whereIn('quotation_id', (clone $quotes)->select('id'))->delete();
                $quotes->delete();
                foreach (['dealer_account_changes', 'dealer_applications', 'dealer_addresses', 'dealer_customer_prices', 'dealer_payment_vouchers', 'sales_store_customer_changes', 'sales_store_customers', 'customer_owner_transfers', 'customer_follow_logs', 'customer_reminders'] as $table) {
                    Db::table($table)->where($scope)->delete();
                }
                Db::table('customers')->where(['tenant_id' => $tenantId, 'id' => $customerId])->delete();
            }
            if ($transferStoreId > 0) {
                foreach (['sales_store_users', 'sales_store_products', 'dealer_store_stock_ledgers'] as $table) {
                    Db::table($table)->where(['tenant_id' => $tenantId, 'store_id' => $transferStoreId])->delete();
                }
                Db::table('sales_stores')->where(['tenant_id' => $tenantId, 'id' => $transferStoreId])->delete();
            }
            if ($storeId > 0) {
                foreach (['sales_store_users', 'sales_store_products', 'dealer_store_stock_ledgers'] as $table) {
                    Db::table($table)->where(['tenant_id' => $tenantId, 'store_id' => $storeId])->delete();
                }
                if ($directLevelId > 0 || $storeLevelId > 0) {
                    Db::table('dealer_price_levels')->where('tenant_id', $tenantId)
                        ->whereIn('id', array_filter([$directLevelId, $storeLevelId]))->delete();
                }
                Db::table('sales_stores')->where(['tenant_id' => $tenantId, 'id' => $storeId])->delete();
            }
            $createdCatalogIds = array_filter([$catalogId, $selectionCatalogId]);
            Db::table('product_catalog_items')->where('tenant_id', $tenantId)->whereIn('catalog_id', $createdCatalogIds)->delete();
            Db::table('product_catalogs')->where('tenant_id', $tenantId)->whereIn('id', $createdCatalogIds)->delete();
            Db::table('product_catalog_templates')->where(['tenant_id' => $tenantId, 'name' => $marker . '目录模板'])->delete();
            if ($originalCatalogDefault === null) {
                Db::table('system_settings')->where($catalogDefaultKey)->delete();
            } else {
                Db::table('system_settings')->where($catalogDefaultKey)->update((array)$originalCatalogDefault);
            }
            if ($productId > 0) {
                Db::table('dealer_price_schemes')->where(['tenant_id' => $tenantId, 'product_id' => $productId])->delete();
                $productIds = [$productId, ...$splitProductIds];
                foreach (['stock_ledgers', 'warehouse_stock_locks'] as $table) {
                    Db::table($table)->where('tenant_id', $tenantId)->whereIn('product_id', $productIds)->delete();
                }
                Db::table('products')->where('tenant_id', $tenantId)->whereIn('id', $productIds)->delete();
            }
            Db::table('product_brands')->whereIn('id', $brands)->delete();
            Db::table('product_spec_templates')->whereIn('id', $specTemplateIds)->delete();
            Db::table('product_attributes')->where('id', $internalAttribute)->delete();
            Db::table('product_categories')->where('tenant_id', $tenantId)->whereIn('id', $categoryIds)->delete();
        }
    }

    public function call(string $method, string $path, ?array $body = null, string $token = ''): array
    {
        [$status, $result] = $this->json($method, $path, $body, $token);
        self::assertSame(200, $status, $path . ' ' . ($result['msg'] ?? ''));
        self::assertSame(0, $result['code'], $path . ' ' . $result['msg']);
        return $result['data'];
    }
}
