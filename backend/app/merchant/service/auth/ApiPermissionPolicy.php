<?php

declare(strict_types=1);

namespace app\merchant\service\auth;

use Webman\Http\Request;
use app\merchant\service\menu\MerchantMenuService;

final class ApiPermissionPolicy
{
    /** 登录后可调用且无需单独分配业务权限的接口。 */
    private const array OPEN_API = [
        'POST auth/logout' => true,
        'GET user/info' => true,
        'GET user/access' => true,
        'GET system/menus' => true,
        'GET v3/system/menus' => true,
        'GET materials' => true,
        'GET materials/download' => true,
        'POST materials/upload' => true,
    ];

    /** 按请求方法与精确路径匹配的权限规则。 */
    private const array EXACT_RULES = [
        'POST materials/delete' => ['page' => 'waimao.page.materials', 'actions' => ['delete']],
        'POST materials/groups/save' => ['page' => 'waimao.page.materials', 'actions' => ['update']],
        'POST materials/update' => ['page' => 'waimao.page.materials', 'actions' => ['update']],
        'GET system/permissions' => ['page' => 'waimao.page.juese_list', 'actions' => ['update']],
        'GET export-tasks/notifications' => ['page' => 'waimao.page.export_task_center', 'actions' => ['view']],
        'GET export-tasks' => ['page' => 'waimao.page.export_task_center', 'actions' => ['view']],
        'POST export-tasks/retry' => ['page' => 'waimao.page.export_task_center', 'actions' => ['export']],
        'GET export-tasks/download' => ['page' => 'waimao.page.export_task_center', 'actions' => ['download']],
        'GET system/settings' => ['page' => 'waimao.page.system_set', 'actions' => ['view']],
        'GET system/operation-logs' => ['page' => 'waimao.page.operation_logs', 'actions' => ['view']],
        'POST system/settings/save' => ['page' => 'waimao.page.system_set', 'actions' => ['update']],
        'POST system/settings/after-sales' => ['page' => 'waimao.page.system_set', 'actions' => ['update']],
        'GET system/departments' => ['page' => 'waimao.page.bumen_list', 'actions' => ['view']],
        'GET system/departments/detail' => ['page' => 'waimao.page.bumen_list', 'actions' => ['view']],
        'GET system/departments/options' => ['page' => 'waimao.page.bumen_list', 'actions' => ['view', 'create', 'update']],
        'POST system/departments/save' => ['page' => 'waimao.page.bumen_list', 'write_id' => 'id'],
        'POST system/departments/delete' => ['page' => 'waimao.page.bumen_list', 'actions' => ['delete']],
        'GET system/users' => ['page' => 'waimao.page.user_list', 'actions' => ['view']],
        'GET system/users/detail' => ['page' => 'waimao.page.user_list', 'actions' => ['view']],
        'GET system/users/options' => ['page' => 'waimao.page.user_list', 'actions' => ['view', 'create', 'update']],
        'GET system/users/logs' => ['page' => 'waimao.page.user_list', 'actions' => ['log']],
        'POST system/users/save' => ['page' => 'waimao.page.user_list', 'write_id' => 'id'],
        'POST system/users/delete' => ['page' => 'waimao.page.user_list', 'actions' => ['delete']],
        'GET system/roles' => ['page' => 'waimao.page.juese_list', 'actions' => ['view']],
        'POST system/roles/save' => ['page' => 'waimao.page.juese_list', 'write_id' => 'roleId'],
        'POST system/roles/data-scope' => ['page' => 'waimao.page.juese_list', 'actions' => ['update']],
        'POST system/roles/delete' => ['page' => 'waimao.page.juese_list', 'actions' => ['delete']],
        'GET system/roles/permissions' => ['page' => 'waimao.page.juese_list', 'actions' => ['update']],
        'POST system/roles/permissions/save' => ['page' => 'waimao.page.juese_list', 'actions' => ['update']],

        'GET workbench/dashboard' => ['page' => 'waimao.page.Index_panle', 'actions' => ['view']],
        'GET workbench/schedules' => ['page' => 'waimao.page.Index_panle', 'actions' => ['view']],
        'POST workbench/schedules/save' => ['page' => 'waimao.page.Index_panle', 'actions' => ['view']],
        'POST workbench/schedules/delete' => ['page' => 'waimao.page.Index_panle', 'actions' => ['view']],
        'GET workbench/tasks' => ['page' => 'waimao.page.gongzuorenwu_list', 'actions' => ['view']],
        'GET workbench/tasks/meta' => ['page' => 'waimao.page.gongzuorenwu_list', 'actions' => ['view']],
        'POST workbench/tasks/save' => ['page' => 'waimao.page.gongzuorenwu_list', 'write_id' => 'id'],
        'POST workbench/tasks/delete' => ['page' => 'waimao.page.gongzuorenwu_list', 'actions' => ['delete']],
        'POST workbench/tasks/assign' => ['page' => 'waimao.page.gongzuorenwu_list', 'actions' => ['update']],
        'GET workbench/notes' => ['page' => 'waimao.page.biji_list', 'actions' => ['view']],
        'POST workbench/notes/save' => ['page' => 'waimao.page.biji_list', 'write_id' => ['id', 'note_id']],
        'POST workbench/notes/delete' => ['page' => 'waimao.page.biji_list', 'actions' => ['delete']],

        'GET inventory/warehouses' => ['page' => 'waimao.page.cangku_list', 'actions' => ['view']],
        'POST inventory/warehouses/save' => ['page' => 'waimao.page.cangku_list', 'write_id' => 'id'],
        'POST inventory/warehouses/delete' => ['page' => 'waimao.page.cangku_list', 'actions' => ['delete']],
        'GET inventory/stocks/meta' => ['page' => 'waimao.page.kc_kucun_list', 'actions' => ['view']],
        'GET inventory/stocks' => ['page' => 'waimao.page.kc_kucun_list', 'actions' => ['view']],
        'GET inventory/stocks/detail' => ['page' => 'waimao.page.kc_kucun_list', 'actions' => ['view', 'detail']],
        'GET inventory/stocks/inbound-details' => ['page' => 'waimao.page.kc_kucun_list', 'actions' => ['view', 'detail']],
        'GET inventory/stocks/outbound-details' => ['page' => 'waimao.page.kc_kucun_list', 'actions' => ['view', 'detail']],
        'GET inventory/stocks/export' => ['page' => 'waimao.page.kc_kucun_list', 'actions' => ['export']],
        'GET inventory/stocks/audit-template' => ['page' => 'waimao.page.kc_kucun_list', 'actions' => ['export']],
        'GET inventory/audits/meta' => ['page' => 'waimao.page.kc_pandian_list', 'actions' => ['view']],
        'GET inventory/audits' => ['page' => 'waimao.page.kc_pandian_list', 'actions' => ['view']],
        'GET inventory/audits/detail' => ['page' => 'waimao.page.kc_pandian_list', 'actions' => ['view', 'detail']],
        'GET inventory/audits/products' => ['page' => 'waimao.page.kc_pandian_list', 'actions' => ['view', 'create']],
        'POST inventory/audits/save' => ['page' => 'waimao.page.kc_pandian_list', 'actions' => ['create']],
        'POST inventory/audits/delete' => ['page' => 'waimao.page.kc_pandian_list', 'actions' => ['delete']],
        'POST inventory/audits/import' => ['page' => 'waimao.page.kc_pandian_list', 'actions' => ['create']],
        'GET inventory/pending-inbound/meta' => ['page' => 'waimao.page.kc_dairuku_list', 'actions' => ['view']],
        'GET inventory/pending-inbound' => ['page' => 'waimao.page.kc_dairuku_list', 'actions' => ['view']],
        'GET inventory/pending-inbound/form' => ['page' => 'waimao.page.kc_dairuku_list', 'actions' => ['view', 'create']],
        'GET inventory/pending-inbound/warehouses' => ['page' => 'waimao.page.kc_dairuku_list', 'actions' => ['view', 'create']],
        'POST inventory/pending-inbound/create-order' => ['page' => 'waimao.page.kc_dairuku_list', 'actions' => ['create']],
        'GET inventory/in-orders/meta' => ['page' => 'waimao.page.kc_ruku_list', 'actions' => ['view']],
        'GET inventory/in-orders' => ['page' => 'waimao.page.kc_ruku_list', 'actions' => ['view']],
        'GET inventory/in-orders/detail' => ['page' => 'waimao.page.kc_ruku_list', 'actions' => ['view', 'detail']],
        'GET inventory/in-orders/products' => ['page' => 'waimao.page.kc_ruku_list', 'actions' => ['view', 'create']],
        'POST inventory/in-orders/save' => ['page' => 'waimao.page.kc_ruku_list', 'actions' => ['create']],
        'POST inventory/in-orders/delete' => ['page' => 'waimao.page.kc_ruku_list', 'actions' => ['delete']],
        'GET inventory/pending-outbound/meta' => ['page' => 'waimao.page.kc_daichuku_list', 'actions' => ['view']],
        'GET inventory/pending-outbound' => ['page' => 'waimao.page.kc_daichuku_list', 'actions' => ['view']],
        'GET inventory/pending-outbound/warehouses' => ['page' => 'waimao.page.kc_daichuku_list', 'actions' => ['view', 'create']],
        'GET inventory/pending-outbound/form' => ['page' => 'waimao.page.kc_chuku_list', 'actions' => ['create']],
        'POST inventory/pending-outbound/create-order' => ['page' => 'waimao.page.kc_chuku_list', 'actions' => ['create']],
        'GET inventory/out-orders/meta' => ['page' => 'waimao.page.kc_chuku_list', 'actions' => ['view']],
        'GET inventory/out-orders' => ['page' => 'waimao.page.kc_chuku_list', 'actions' => ['view']],
        'GET inventory/out-orders/detail' => ['page' => 'waimao.page.kc_chuku_list', 'actions' => ['view', 'detail']],
        'GET inventory/out-orders/products' => ['page' => 'waimao.page.kc_chuku_list', 'actions' => ['view', 'create']],
        'POST inventory/out-orders/save' => ['page' => 'waimao.page.kc_chuku_list', 'actions' => ['create']],
        'POST inventory/out-orders/delete' => ['page' => 'waimao.page.kc_chuku_list', 'actions' => ['delete']],

        'GET masterdata/settlement-accounts/meta' => ['page' => 'waimao.page.bank_list', 'actions' => ['view']],
        'GET masterdata/settlement-accounts' => ['page' => 'waimao.page.bank_list', 'actions' => ['view']],
        'POST masterdata/settlement-accounts/save' => ['page' => 'waimao.page.bank_list', 'write_id' => 'id'],
        'POST masterdata/settlement-accounts/delete' => ['page' => 'waimao.page.bank_list', 'actions' => ['delete']],
        'GET masterdata/service-providers/meta' => ['page' => 'waimao.page.fuwushang_list', 'actions' => ['view']],
        'GET masterdata/service-providers' => ['page' => 'waimao.page.fuwushang_list', 'actions' => ['view']],
        'GET masterdata/service-providers/field-configs' => ['page' => 'waimao.page.fuwushang_list', 'actions' => ['view', 'main_column_config']],
        'POST masterdata/service-providers/field-configs/save' => ['page' => 'waimao.page.fuwushang_list', 'actions' => ['update', 'main_column_config']],
        'POST masterdata/service-providers/field-configs/move' => ['page' => 'waimao.page.fuwushang_list', 'actions' => ['update', 'main_column_config']],
        'POST masterdata/service-providers/save' => ['page' => 'waimao.page.fuwushang_list', 'write_id' => 'id'],
        'POST masterdata/service-providers/delete' => ['page' => 'waimao.page.fuwushang_list', 'actions' => ['delete']],
        'GET masterdata/service-provider-types/meta' => ['page' => 'waimao.page.fuwushang_type_list', 'actions' => ['view']],
        'GET masterdata/service-provider-types' => ['page' => 'waimao.page.fuwushang_type_list', 'actions' => ['view']],
        'POST masterdata/service-provider-types/save' => ['page' => 'waimao.page.fuwushang_type_list', 'write_id' => 'id'],
        'POST masterdata/service-provider-types/delete' => ['page' => 'waimao.page.fuwushang_type_list', 'actions' => ['delete']],
        'GET masterdata/templates/meta' => ['page' => 'waimao.page.moban_list', 'actions' => ['view']],
        'GET masterdata/templates' => ['page' => 'waimao.page.moban_list', 'actions' => ['view']],
        'POST masterdata/templates/save' => ['page' => 'waimao.page.moban_list', 'write_id' => 'id'],
        'POST masterdata/templates/upload' => ['page' => 'waimao.page.moban_list', 'actions' => ['create', 'update']],
        'POST masterdata/templates/delete' => ['page' => 'waimao.page.moban_list', 'actions' => ['delete']],
        'GET masterdata/templates/preview' => ['page' => 'waimao.page.moban_list', 'actions' => ['view']],
        'GET masterdata/templates/dictionary' => ['page' => 'waimao.page.moban_list', 'actions' => ['view']],
        'GET masterdata/templates/guide' => ['page' => 'waimao.page.moban_list', 'actions' => ['view']],
        'GET masterdata/templates/download' => ['page' => 'waimao.page.moban_list', 'actions' => ['view']],

        'GET customers/meta' => ['pages' => ['waimao.page.custom_list', 'waimao.page.custom_gonghai_list', 'waimao.page.custom_chachong_list'], 'actions' => ['view']],
        'GET customers' => ['pages' => ['waimao.page.custom_list', 'waimao.page.custom_gonghai_list'], 'actions' => ['view']],
        'GET customers/duplicate-check' => ['page' => 'waimao.page.custom_chachong_list', 'actions' => ['view']],
        'GET customers/detail' => ['page' => 'waimao.page.custom_list', 'actions' => ['view', 'detail']],
        'GET customers/care' => ['page' => 'waimao.page.custom_list', 'actions' => ['view']],
        'POST customers/care' => ['page' => 'waimao.page.custom_list', 'actions' => ['update']],
        'GET customers/overview' => ['page' => 'waimao.page.custom_list', 'actions' => ['view', 'detail']],
        'GET customers/follow-logs' => ['page' => 'waimao.page.custom_list', 'actions' => ['view']],
        'GET customers/follow-records/meta' => ['page' => 'waimao.source.custom_genzongjilu', 'actions' => ['view']],
        'GET customers/follow-records' => ['page' => 'waimao.source.custom_genzongjilu', 'actions' => ['view']],
        'GET customers/follow-records/detail' => ['page' => 'waimao.source.custom_genzongjilu', 'actions' => ['view']],
        'POST customers/follow-records/save' => ['page' => 'waimao.source.custom_genzongjilu', 'actions' => ['update']],
        'POST customers/follow-records/delete' => ['page' => 'waimao.source.custom_genzongjilu', 'actions' => ['delete']],
        'GET customers/follow-records/export-all' => ['page' => 'waimao.source.custom_genzongjilu', 'actions' => ['view']],
        'POST customers/follow-records/export-selected' => ['page' => 'waimao.source.custom_genzongjilu', 'actions' => ['view']],
        'GET customers/contacts' => ['page' => 'waimao.page.custom_list', 'actions' => ['view']],
        'GET customers/contacts/detail' => ['page' => 'waimao.page.custom_list', 'actions' => ['view']],
        'GET customers/types/meta' => ['page' => 'waimao.source.custom_type', 'actions' => ['view']],
        'GET customers/types' => ['page' => 'waimao.source.custom_type', 'actions' => ['view']],
        'GET customers/field-configs' => ['page' => 'waimao.page.custom_list', 'actions' => ['view', 'main_column_config']],
        'POST customers/save' => ['page' => 'waimao.page.custom_list', 'write_id' => 'id'],
        'POST customers/delete' => ['page' => 'waimao.page.custom_list', 'actions' => ['delete']],
        'POST customers/contacts/save' => ['page' => 'waimao.page.custom_list', 'write_id' => 'id'],
        'POST customers/contacts/delete' => ['page' => 'waimao.page.custom_list', 'actions' => ['delete']],
        'POST customers/types/save' => ['page' => 'waimao.source.custom_type', 'write_id' => 'id'],
        'POST customers/types/delete' => ['page' => 'waimao.source.custom_type', 'actions' => ['delete']],
        'POST customers/field-configs/save' => ['page' => 'waimao.page.custom_list', 'actions' => ['update', 'main_column_config']],
        'POST customers/field-configs/move' => ['page' => 'waimao.page.custom_list', 'actions' => ['update', 'main_column_config']],
        'GET customers/import-template' => ['page' => 'waimao.page.custom_list', 'actions' => ['import']],
        'POST customers/import' => ['page' => 'waimao.page.custom_list', 'actions' => ['import']],
        'POST customers/export-current' => ['page' => 'waimao.page.custom_list', 'actions' => ['export']],
        'POST customers/export-selected' => ['page' => 'waimao.page.custom_list', 'actions' => ['export']],
        'POST customers/export-all' => ['page' => 'waimao.page.custom_list', 'actions' => ['export']],
        'POST customers/claim' => ['page' => 'waimao.page.custom_gonghai_list', 'actions' => ['update']],
        'POST customers/follow/save' => ['page' => 'waimao.page.custom_list', 'actions' => ['update']],
        'POST customers/reminder/save' => ['page' => 'waimao.page.custom_list', 'actions' => ['update']],
        'POST customers/batch/follow' => ['page' => 'waimao.page.custom_list', 'actions' => ['update']],
        'POST customers/batch/progress' => ['page' => 'waimao.page.custom_list', 'actions' => ['update']],
        'POST customers/batch/type' => ['page' => 'waimao.page.custom_list', 'actions' => ['update']],
        'POST customers/batch/source' => ['page' => 'waimao.page.custom_list', 'actions' => ['update']],
        'POST customers/batch/owner' => ['page' => 'waimao.page.custom_list', 'actions' => ['assign']],
        'POST customers/batch/content' => ['page' => 'waimao.page.custom_list', 'actions' => ['update']],
        'POST customers/batch/public-pool' => ['page' => 'waimao.page.custom_list', 'actions' => ['update']],

        'GET products/meta' => ['page' => 'waimao.page.product_list', 'actions' => ['view']],
        'GET products/pricing-customers' => ['page' => 'waimao.page.product_list', 'actions' => ['view']],
        'GET dealer-pricing/levels' => ['page' => 'waimao.page.dealer_price_list', 'actions' => ['view']],
        'GET dealer-pricing/channels' => ['page' => 'waimao.page.dealer_price_list', 'actions' => ['view']],
        'GET dealer-credit/channels' => ['page' => 'waimao.page.dealer_credit', 'actions' => ['view']],
        'GET dealer-credit' => ['page' => 'waimao.page.dealer_credit', 'actions' => ['view']],
        'POST dealer-credit/save' => ['page' => 'waimao.page.dealer_credit', 'actions' => ['update']],
        'GET dealer-rebates' => ['page' => 'waimao.page.dealer_rebates', 'actions' => ['view']],
        'GET dealer-promotions' => ['page' => 'waimao.page.dealer_promotions', 'actions' => ['view']],
        'POST dealer-promotions/save' => ['page' => 'waimao.page.dealer_promotions', 'write_id' => 'id'],
        'POST dealer-rebates/save' => ['page' => 'waimao.page.dealer_rebates', 'write_id' => 'id'],
        'GET dealer-rebates/calculate' => ['page' => 'waimao.page.dealer_rebates', 'actions' => ['view']],
        'GET dealer-rebates/export' => ['page' => 'waimao.page.dealer_rebates', 'actions' => ['export']],
        'POST dealer-rebates/settle' => ['page' => 'waimao.page.dealer_rebates', 'actions' => ['update']],
        'GET dealer-rebates/settlements' => ['page' => 'waimao.page.dealer_rebates', 'actions' => ['view']],
        'GET dealer-accounts' => ['page' => 'waimao.page.dealer_accounts', 'actions' => ['view']],
        'POST dealer-accounts/save' => ['page' => 'waimao.page.dealer_accounts', 'actions' => ['update']],
        'GET dealer-accounts/application' => ['page' => 'waimao.page.dealer_accounts', 'actions' => ['view']],
        'POST dealer-accounts/application' => ['page' => 'waimao.page.dealer_accounts', 'actions' => ['update']],
        'GET dealer-quotes' => ['page' => 'waimao.page.dealer_quotes', 'actions' => ['view']],
        'GET dealer-quotes/export' => ['page' => 'waimao.page.dealer_quotes', 'actions' => ['export']],
        'GET dealer-quotes/meta' => ['page' => 'waimao.page.dealer_quotes', 'actions' => ['create', 'update']],
        'POST dealer-quotes/save' => ['page' => 'waimao.page.dealer_quotes', 'write_id' => 'id'],
        'POST dealer-quotes/change' => ['page' => 'waimao.page.dealer_quotes', 'actions' => ['publish', 'approve']],
        'GET dealer-quotes/document' => ['page' => 'waimao.page.dealer_quotes', 'actions' => ['export']],
        'POST dealer-quotes/document' => ['page' => 'waimao.page.dealer_quotes', 'actions' => ['export']],
        'GET dealer-quote-templates' => ['page' => 'waimao.page.dealer_quote_templates', 'actions' => ['view']],
        'POST dealer-quote-templates/save' => ['page' => 'waimao.page.dealer_quote_templates', 'actions' => ['update']],
        'POST dealer-quote-templates/change' => ['page' => 'waimao.page.dealer_quote_templates', 'actions' => ['update']],
        'GET dealer-rfqs' => ['page' => 'waimao.page.dealer_rfqs', 'actions' => ['view']],
        'GET dealer-trade-documents' => ['page' => 'waimao.page.dealer_trade_documents', 'actions' => ['view']],
        'GET dealer-trade-documents/detail' => ['page' => 'waimao.page.dealer_trade_documents', 'actions' => ['view']],
        'GET dealer-trade-documents/sources' => ['page' => 'waimao.page.dealer_trade_documents', 'actions' => ['create']],
        'POST dealer-trade-documents/issue' => ['page' => 'waimao.page.dealer_trade_documents', 'actions' => ['create']],
        'GET dealer-rfqs/meta' => ['page' => 'waimao.page.dealer_rfqs', 'actions' => ['view', 'create']],
        'POST dealer-rfqs/message' => ['page' => 'waimao.page.dealer_rfqs', 'actions' => ['update']],
        'POST dealer-rfqs/quote' => ['page' => 'waimao.page.dealer_rfqs', 'actions' => ['create']],
        'POST dealer-rfqs/close' => ['page' => 'waimao.page.dealer_rfqs', 'actions' => ['update']],
        'GET dealer-orders' => ['page' => 'waimao.page.dealer_orders', 'actions' => ['view']],
        'GET dealer-orders/export' => ['page' => 'waimao.page.dealer_orders', 'actions' => ['export']],
        'GET dealer-orders/options' => ['page' => 'waimao.page.dealer_orders', 'actions' => ['create']],
        'POST dealer-orders/reject' => ['page' => 'waimao.page.dealer_orders', 'actions' => ['approve']],
        'GET dealer-orders/warehouses' => ['page' => 'waimao.page.dealer_orders', 'actions' => ['approve']],
        'POST dealer-orders/confirm' => ['page' => 'waimao.page.dealer_orders', 'actions' => ['approve']],
        'GET dealer-orders/shipments' => ['page' => 'waimao.page.dealer_orders', 'actions' => ['view']],
        'POST dealer-orders/ship' => ['page' => 'waimao.page.dealer_orders', 'actions' => ['ship']],
        'POST dealer-orders/cancel' => ['page' => 'waimao.page.dealer_orders', 'actions' => ['approve']],
        'POST dealer-orders/revise' => ['page' => 'waimao.page.dealer_orders', 'actions' => ['approve']],
        'GET dealer-orders/returns' => ['page' => 'waimao.page.dealer_orders', 'actions' => ['view']],
        'POST dealer-orders/returns' => ['page' => 'waimao.page.dealer_orders', 'actions' => ['create_return']],
        'GET dealer-orders/returns/export' => ['page' => 'waimao.page.dealer_orders', 'actions' => ['export']],
        'POST dealer-orders/returns/change' => ['page' => 'waimao.page.dealer_orders', 'actions' => ['approve', 'settle', 'ship']],
        'GET dealer-orders/report' => ['page' => 'waimao.page.dealer_orders', 'actions' => ['report']],
        'GET dealer-finance/vouchers' => ['page' => 'waimao.page.dealer_orders', 'actions' => ['settle']],
        'GET dealer-finance/receivables' => ['page' => 'waimao.page.dealer_orders', 'actions' => ['settle']],
        'POST dealer-finance/vouchers/review' => ['page' => 'waimao.page.dealer_orders', 'actions' => ['settle']],
        'POST dealer-finance/vouchers/allocate' => ['page' => 'waimao.page.dealer_orders', 'actions' => ['settle']],
        'GET dealer-compensation' => ['page' => 'waimao.page.dealer_compensation', 'actions' => ['view']],
        'GET dealer-compensation/performance' => ['page' => 'waimao.page.dealer_compensation', 'actions' => ['view']],
        'POST dealer-compensation/performance' => ['page' => 'waimao.page.dealer_compensation', 'actions' => ['manage']],
        'GET dealer-compensation/options' => ['page' => 'waimao.page.dealer_compensation', 'actions' => ['manage']],
        'POST dealer-compensation/salary' => ['page' => 'waimao.page.dealer_compensation', 'actions' => ['manage']],
        'POST dealer-compensation/rule' => ['page' => 'waimao.page.dealer_compensation', 'actions' => ['manage']],
        'POST dealer-compensation/payroll' => ['page' => 'waimao.page.dealer_compensation', 'actions' => ['manage']],
        'POST sales-orders/assisted' => ['page' => 'waimao.page.dealer_orders', 'actions' => ['create']],
        'POST sales-orders/assisted/import' => ['page' => 'waimao.page.dealer_orders', 'actions' => ['create']],
        'GET stores' => ['page' => 'waimao.page.sales_stores', 'actions' => ['view']],
        'GET stores/detail' => ['page' => 'waimao.page.sales_stores', 'actions' => ['view']],
        'GET stores/replenishments' => ['page' => 'waimao.page.sales_stores', 'actions' => ['replenish']],
        'POST stores/replenishments' => ['page' => 'waimao.page.sales_stores', 'actions' => ['replenish']],
        'GET stores/options' => ['page' => 'waimao.page.sales_stores', 'actions' => ['create', 'update', 'assign']],
        'POST stores/save' => ['page' => 'waimao.page.sales_stores', 'write_id' => 'id'],
        'GET channel-customers' => ['page' => 'waimao.page.sales_stores', 'actions' => ['view']],
        'GET channel-customers/levels' => ['page' => 'waimao.page.sales_stores', 'actions' => ['update', 'assign']],
        'POST channel-customers/save' => ['page' => 'waimao.page.sales_stores', 'actions' => ['update', 'assign']],
        'GET dealer-pricing/customers' => ['page' => 'waimao.page.dealer_price_list', 'actions' => ['view']],
        'GET dealer-pricing/prices' => ['page' => 'waimao.page.dealer_price_list', 'actions' => ['view']],
        'POST dealer-pricing/levels/save' => ['page' => 'waimao.page.dealer_price_list', 'write_id' => 'id'],
        'POST dealer-pricing/levels/delete' => ['page' => 'waimao.page.dealer_price_list', 'actions' => ['delete']],
        'POST dealer-pricing/prices/save' => ['page' => 'waimao.page.dealer_price_list', 'actions' => ['update']],
        'GET dealer-pricing/approvals' => ['page' => 'waimao.page.dealer_price_list', 'actions' => ['view']],
        'POST dealer-pricing/approvals/review' => ['page' => 'waimao.page.dealer_price_list', 'actions' => ['update']],
        'GET products' => ['page' => 'waimao.page.product_list', 'actions' => ['view']],
        'GET products/detail' => ['page' => 'waimao.page.product_list', 'actions' => ['view', 'detail']],
        'GET products/types/meta' => ['page' => 'waimao.source.product_type', 'actions' => ['view']],
        'GET products/types' => ['page' => 'waimao.source.product_type', 'actions' => ['view']],
        'GET products/export' => ['page' => 'waimao.page.product_list', 'actions' => ['export']],
        'GET products/export-current' => ['page' => 'waimao.page.product_list', 'actions' => ['export']],
        'GET products/attributes' => ['page' => 'waimao.page.product_attributes', 'actions' => ['view']],
        'POST products/attributes/save' => ['page' => 'waimao.page.product_attributes', 'actions' => ['update']],
        'GET products/brands' => ['page' => 'waimao.page.product_brands', 'actions' => ['view']],
        'POST products/brands/save' => ['page' => 'waimao.page.product_brands', 'write_id' => 'id'],
        'POST products/brands/delete' => ['page' => 'waimao.page.product_brands', 'actions' => ['delete']],
        'GET products/spec-templates' => ['page' => 'waimao.page.product_spec_templates', 'actions' => ['view']],
        'POST products/spec-templates/save' => ['page' => 'waimao.page.product_spec_templates', 'write_id' => 'id'],
        'GET products/import-template' => ['page' => 'waimao.page.product_list', 'actions' => ['import']],
        'GET products/quick-quote/templates' => ['page' => 'waimao.page.product_list', 'actions' => ['export']],
        'POST products/export-selected' => ['page' => 'waimao.page.product_list', 'actions' => ['export']],
        'POST products/import-preview' => ['page' => 'waimao.page.product_list', 'actions' => ['import']],
        'POST products/import' => ['page' => 'waimao.page.product_list', 'actions' => ['import']],
        'POST products/quick-quote/download' => ['page' => 'waimao.page.product_list', 'actions' => ['export']],
        'POST products/upload-image' => ['page' => 'waimao.page.product_list', 'actions' => ['create', 'update']],
        'POST products/copy' => ['page' => 'waimao.page.product_list', 'actions' => ['create']],
        'POST products/save' => ['page' => 'waimao.page.product_list', 'write_id' => 'id'],
        'POST products/delete' => ['page' => 'waimao.page.product_list', 'actions' => ['delete']],
        'POST products/types/save' => ['page' => 'waimao.source.product_type', 'write_id' => 'id'],
        'POST products/types/delete' => ['page' => 'waimao.source.product_type', 'actions' => ['delete']],
        'POST products/bulk-category' => ['page' => 'waimao.page.product_list', 'actions' => ['update']],
        'POST products/bulk-status' => ['page' => 'waimao.page.product_list', 'actions' => ['update']],
        'POST products/bulk-content' => ['page' => 'waimao.page.product_list', 'actions' => ['update']],

        'GET product/units/meta' => ['page' => 'waimao.page.danwei_list', 'actions' => ['view']],
        'GET product/units' => ['page' => 'waimao.page.danwei_list', 'actions' => ['view']],
        'GET product/units/detail' => ['page' => 'waimao.page.danwei_list', 'actions' => ['view', 'detail']],
        'POST product/units/save' => ['page' => 'waimao.page.danwei_list', 'write_id' => 'id'],
        'POST product/units/delete' => ['page' => 'waimao.page.danwei_list', 'actions' => ['delete']],
        'GET product/competitors/meta' => ['page' => 'waimao.page.tonghang_list', 'actions' => ['view']],
        'GET product/competitors' => ['page' => 'waimao.page.tonghang_list', 'actions' => ['view']],
        'GET product/competitors/detail' => ['page' => 'waimao.page.tonghang_list', 'actions' => ['view', 'detail']],
        'GET product/competitors/field-configs' => ['page' => 'waimao.page.tonghang_list', 'actions' => ['view', 'main_column_config', 'update']],
        'GET product/competitors/summary/detail' => ['page' => 'waimao.page.tonghang_list', 'actions' => ['view', 'detail']],
        'GET product/competitors/export-current' => ['page' => 'waimao.page.tonghang_list', 'actions' => ['export']],
        'GET product/competitors/export-all' => ['page' => 'waimao.page.tonghang_list', 'actions' => ['export']],
        'POST product/competitors/export-selected' => ['page' => 'waimao.page.tonghang_list', 'actions' => ['export']],
        'POST product/competitors/import' => ['page' => 'waimao.page.tonghang_list', 'actions' => ['import', 'update', 'main_column_config']],
        'POST product/competitors/field-configs/save' => ['page' => 'waimao.page.tonghang_list', 'actions' => ['main_column_config', 'update']],
        'POST product/competitors/field-configs/move' => ['page' => 'waimao.page.tonghang_list', 'actions' => ['main_column_config', 'update']],
        'POST product/competitors/save' => ['page' => 'waimao.page.tonghang_list', 'write_id' => 'id'],
        'POST product/competitors/delete' => ['page' => 'waimao.page.tonghang_list', 'actions' => ['delete']],
        'GET product/suppliers/meta' => ['page' => 'waimao.page.gongyingshang_list', 'actions' => ['view']],
        'GET product/suppliers' => ['page' => 'waimao.page.gongyingshang_list', 'actions' => ['view']],
        'GET product/suppliers/detail' => ['page' => 'waimao.page.gongyingshang_list', 'actions' => ['view', 'detail']],
        'GET product/suppliers/field-configs' => ['page' => 'waimao.page.gongyingshang_list', 'actions' => ['view', 'main_column_config', 'update']],
        'GET product/suppliers/import-template' => ['page' => 'waimao.page.gongyingshang_list', 'actions' => ['import', 'update', 'main_column_config']],
        'GET product/suppliers/summary' => ['page' => 'waimao.page.gongyingshang_list', 'actions' => ['view']],
        'GET product/suppliers/summary/import-template' => ['pages' => ['waimao.page.gongyingshang_list', 'waimao.page.product_list'], 'actions' => ['import', 'update', 'main_column_config']],
        'GET product/suppliers/summary/export' => ['page' => 'waimao.page.gongyingshang_list', 'actions' => ['export']],
        'GET product/suppliers/export-current' => ['page' => 'waimao.page.gongyingshang_list', 'actions' => ['export']],
        'GET product/suppliers/export-all' => ['page' => 'waimao.page.gongyingshang_list', 'actions' => ['export']],
        'POST product/suppliers/summary/import-preview' => ['pages' => ['waimao.page.gongyingshang_list', 'waimao.page.product_list'], 'actions' => ['import', 'update', 'main_column_config']],
        'POST product/suppliers/summary/import' => ['pages' => ['waimao.page.gongyingshang_list', 'waimao.page.product_list'], 'actions' => ['import', 'update', 'main_column_config']],
        'POST product/suppliers/summary/relation/save' => ['page' => 'waimao.page.gongyingshang_list', 'actions' => ['update']],
        'POST product/suppliers/summary/relation/delete' => ['page' => 'waimao.page.gongyingshang_list', 'actions' => ['delete']],
        'POST product/suppliers/export-selected' => ['page' => 'waimao.page.gongyingshang_list', 'actions' => ['export']],
        'POST product/suppliers/import-preview' => ['page' => 'waimao.page.gongyingshang_list', 'actions' => ['import', 'update', 'main_column_config']],
        'POST product/suppliers/import' => ['page' => 'waimao.page.gongyingshang_list', 'actions' => ['import', 'update', 'main_column_config']],
        'POST product/suppliers/field-configs/save' => ['page' => 'waimao.page.gongyingshang_list', 'actions' => ['main_column_config', 'update']],
        'POST product/suppliers/field-configs/move' => ['page' => 'waimao.page.gongyingshang_list', 'actions' => ['main_column_config', 'update']],
        'POST product/suppliers/bulk-type' => ['page' => 'waimao.page.gongyingshang_list', 'actions' => ['update']],
        'POST product/suppliers/save' => ['page' => 'waimao.page.gongyingshang_list', 'write_id' => 'id'],
        'POST product/suppliers/delete' => ['page' => 'waimao.page.gongyingshang_list', 'actions' => ['delete']],
        'GET product/catalogs/meta' => ['page' => 'waimao.page.product_catalog_list', 'actions' => ['view']],
        'GET product/catalogs' => ['page' => 'waimao.page.product_catalog_list', 'actions' => ['view']],
        'GET product/catalogs/detail' => ['page' => 'waimao.page.product_catalog_list', 'actions' => ['view', 'detail']],
        'GET product/catalogs/products' => ['page' => 'waimao.page.product_catalog_list', 'actions' => ['view']],
        'GET product/catalogs/customers' => ['page' => 'waimao.page.product_catalog_list', 'actions' => ['view']],
        'GET product/catalogs/preview' => ['page' => 'waimao.page.product_catalog_list', 'actions' => ['view']],
        'POST product/catalogs/preview' => ['page' => 'waimao.page.product_catalog_list', 'write_id' => 'id'],
        'GET product/catalogs/download-pdf' => ['page' => 'waimao.page.product_catalog_list', 'actions' => ['export']],
        'GET product/catalogs/download-excel' => ['page' => 'waimao.page.product_catalog_list', 'actions' => ['export']],
        'POST product/catalogs/download-mail' => ['page' => 'waimao.page.product_catalog_list', 'actions' => ['export']],
        'POST product/catalogs/save-pdf' => ['page' => 'waimao.page.product_catalog_list', 'actions' => ['export']],
        'POST product/catalogs/save' => ['page' => 'waimao.page.product_catalog_list', 'write_id' => 'id'],
        'POST product/catalogs/revoke' => ['page' => 'waimao.page.product_catalog_list', 'actions' => ['update']],
        'POST product/catalogs/share' => ['page' => 'waimao.page.product_catalog_list', 'actions' => ['export']],
        'POST product/catalogs/delete' => ['page' => 'waimao.page.product_catalog_list', 'actions' => ['delete']],
        'GET product/catalog-templates' => ['page' => 'waimao.page.product_catalog_templates', 'actions' => ['view']],
        'POST product/catalog-templates/save' => ['page' => 'waimao.page.product_catalog_templates', 'write_id' => 'id'],
        'POST product/catalog-templates/default' => ['page' => 'waimao.page.product_catalog_templates', 'actions' => ['update']],
        'POST product/catalog-templates/delete' => ['page' => 'waimao.page.product_catalog_templates', 'actions' => ['delete']],

        'GET quotations/meta' => ['page' => 'waimao.page.yw_baojiadan_list', 'actions' => ['view']],
        'GET quotations' => ['page' => 'waimao.page.yw_baojiadan_list', 'actions' => ['view']],
        'GET quotations/detail' => ['page' => 'waimao.page.yw_baojiadan_list', 'actions' => ['view', 'detail']],
        'GET quotations/customers' => ['page' => 'waimao.page.yw_baojiadan_list', 'actions' => ['view', 'create', 'update']],
        'GET quotations/products' => ['page' => 'waimao.page.yw_baojiadan_list', 'actions' => ['view', 'create', 'update']],
        'POST quotations/save' => ['page' => 'waimao.page.yw_baojiadan_list', 'write_id' => 'id'],
        'POST quotations/delete' => ['page' => 'waimao.page.yw_baojiadan_list', 'actions' => ['delete']],
        'POST quotations/clone' => ['page' => 'waimao.page.yw_baojiadan_list', 'actions' => ['create']],
        'GET quotations/batch-print' => ['page' => 'waimao.page.yw_baojiadan_list', 'actions' => ['export']],
        'GET quotations/import-template' => ['page' => 'waimao.page.yw_baojiadan_list', 'actions' => ['import']],
        'POST quotations/import-images' => ['page' => 'waimao.page.yw_baojiadan_list', 'actions' => ['import']],
        'POST quotations/import-preview' => ['page' => 'waimao.page.yw_baojiadan_list', 'actions' => ['import']],
        'POST quotations/import' => ['page' => 'waimao.page.yw_baojiadan_list', 'actions' => ['import']],
        'POST quotations/export-range' => ['page' => 'waimao.page.yw_baojiadan_list', 'actions' => ['export']],
        'GET quotations/export-tasks' => ['page' => 'waimao.page.yw_baojiadan_list', 'actions' => ['export']],
        'POST quotations/export-tasks/retry' => ['page' => 'waimao.page.yw_baojiadan_list', 'actions' => ['export']],
        'GET quotations/export-tasks/download' => ['page' => 'waimao.page.yw_baojiadan_list', 'actions' => ['export']],
        'GET quotations/templates' => ['page' => 'waimao.page.yw_baojiadan_list', 'actions' => ['view']],
        'GET quotations/templates/download' => ['page' => 'waimao.page.yw_baojiadan_list', 'actions' => ['export']],
        'GET sample-orders/meta' => ['page' => 'waimao.page.yw_yangpindan_list', 'actions' => ['view']],
        'GET sample-orders' => ['page' => 'waimao.page.yw_yangpindan_list', 'actions' => ['view']],
        'GET sample-orders/detail' => ['page' => 'waimao.page.yw_yangpindan_list', 'actions' => ['view', 'detail']],
        'GET sample-orders/customers' => ['page' => 'waimao.page.yw_yangpindan_list', 'actions' => ['view', 'create', 'update']],
        'GET sample-orders/service-providers' => ['page' => 'waimao.page.yw_yangpindan_list', 'actions' => ['view', 'create', 'update']],
        'GET sample-orders/products' => ['page' => 'waimao.page.yw_yangpindan_list', 'actions' => ['view', 'create', 'update']],
        'POST sample-orders/save' => ['page' => 'waimao.page.yw_yangpindan_list', 'write_id' => 'id'],
        'POST sample-orders/delete' => ['page' => 'waimao.page.yw_yangpindan_list', 'actions' => ['delete']],
        'GET sample-orders/templates' => ['page' => 'waimao.page.yw_yangpindan_list', 'actions' => ['view']],
        'GET sample-orders/templates/download' => ['page' => 'waimao.page.yw_yangpindan_list', 'actions' => ['view']],
        'GET sales-orders/meta' => ['page' => 'waimao.page.yw_xiaoshoudingdan_list', 'actions' => ['view']],
        'GET sales-orders' => ['page' => 'waimao.page.yw_xiaoshoudingdan_list', 'actions' => ['view']],
        'GET sales-orders/detail' => ['page' => 'waimao.page.yw_xiaoshoudingdan_list', 'actions' => ['view', 'detail']],
        'GET sales-orders/from-quotation' => ['page' => 'waimao.page.yw_xiaoshoudingdan_list', 'actions' => ['create']],
        'GET sales-orders/from-sample' => ['page' => 'waimao.page.yw_xiaoshoudingdan_list', 'actions' => ['create']],
        'GET sales-orders/customers' => ['page' => 'waimao.page.yw_xiaoshoudingdan_list', 'actions' => ['view', 'create', 'update']],
        'GET sales-orders/products' => ['page' => 'waimao.page.yw_xiaoshoudingdan_list', 'actions' => ['view', 'create', 'update']],
        'POST sales-orders/save' => ['page' => 'waimao.page.yw_xiaoshoudingdan_list', 'write_id' => 'id'],
        'POST sales-orders/remark/save' => ['page' => 'waimao.page.yw_xiaoshoudingdan_list', 'actions' => ['update']],
        'POST sales-orders/delete' => ['page' => 'waimao.page.yw_xiaoshoudingdan_list', 'actions' => ['delete']],
        'POST sales-orders/clone' => ['page' => 'waimao.page.yw_xiaoshoudingdan_list', 'actions' => ['create']],
        'POST sales-orders/export-range' => ['page' => 'waimao.page.yw_xiaoshoudingdan_list', 'actions' => ['export']],
        'GET sales-orders/export-tasks' => ['page' => 'waimao.page.yw_xiaoshoudingdan_list', 'actions' => ['export']],
        'POST sales-orders/export-tasks/retry' => ['page' => 'waimao.page.yw_xiaoshoudingdan_list', 'actions' => ['export']],
        'GET sales-orders/export-tasks/download' => ['page' => 'waimao.page.yw_xiaoshoudingdan_list', 'actions' => ['export']],
        'GET sales-orders/purchase-info' => ['page' => 'waimao.page.yw_xiaoshoudingdan_list', 'actions' => ['view']],
        'GET sales-orders/purchase-suppliers' => ['page' => 'waimao.page.yw_xiaoshoudingdan_list', 'actions' => ['create']],
        'POST sales-orders/purchase/create' => ['page' => 'waimao.page.yw_xiaoshoudingdan_list', 'actions' => ['create']],
        'POST sales-orders/purchase/status' => ['page' => 'waimao.page.yw_xiaoshoudingdan_list', 'actions' => ['update']],
        'GET sales-orders/shipping-info' => ['page' => 'waimao.source.yw_xiaoshoudingdan_chuyun', 'actions' => ['view']],
        'POST sales-orders/shipping/status' => ['page' => 'waimao.source.yw_xiaoshoudingdan_chuyun', 'actions' => ['update']],
        'GET sales-orders/outbound-info' => ['page' => 'waimao.source.yw_xiaoshoudingdan_chuku', 'actions' => ['view']],
        'GET sales-orders/receipt-info' => ['page' => 'waimao.page.yw_xiaoshoudingdan_list', 'actions' => ['view']],
        'GET sales-orders/payment-info' => ['page' => 'waimao.page.yw_xiaoshoudingdan_list', 'actions' => ['view']],
        'POST sales-orders/payment/purchase-cost' => ['page' => 'waimao.page.yw_xiaoshoudingdan_list', 'actions' => ['update']],
        'GET sales-orders/receipt-form' => ['page' => 'waimao.page.yw_xiaoshoudingdan_list', 'write_id' => 'payment_id'],
        'POST sales-orders/receipt/save' => ['page' => 'waimao.page.yw_xiaoshoudingdan_list', 'write_id' => 'payment_id'],
        'POST sales-orders/receipt/delete' => ['page' => 'waimao.page.yw_xiaoshoudingdan_list', 'actions' => ['delete']],
        'POST sales-orders/receipt/status' => ['page' => 'waimao.page.yw_xiaoshoudingdan_list', 'actions' => ['update']],
        'POST sales-orders/receipt/tax-rebate' => ['page' => 'waimao.page.yw_xiaoshoudingdan_list', 'actions' => ['update']],
        'GET sales-orders/payment-form' => ['page' => 'waimao.page.yw_xiaoshoudingdan_list', 'write_id' => 'payment_id'],
        'POST sales-orders/payment/save' => ['page' => 'waimao.page.yw_xiaoshoudingdan_list', 'write_id' => 'payment_id'],
        'POST sales-orders/payment/delete' => ['page' => 'waimao.page.yw_xiaoshoudingdan_list', 'actions' => ['delete']],
        'GET sales-orders/follow-logs' => ['page' => 'waimao.page.yw_xiaoshoudingdan_list', 'actions' => ['view']],
        'POST sales-orders/follow/save' => ['page' => 'waimao.page.yw_xiaoshoudingdan_list', 'actions' => ['update']],
        'GET sales-orders/follow-records/meta' => ['page' => 'waimao.source.yw_xiaoshoudingdan_genzongjilu', 'actions' => ['view']],
        'GET sales-orders/follow-records' => ['page' => 'waimao.source.yw_xiaoshoudingdan_genzongjilu', 'actions' => ['view']],
        'GET sales-orders/follow-records/detail' => ['page' => 'waimao.source.yw_xiaoshoudingdan_genzongjilu', 'actions' => ['view']],
        'POST sales-orders/follow-records/save' => ['page' => 'waimao.source.yw_xiaoshoudingdan_genzongjilu', 'actions' => ['update']],
        'POST sales-orders/follow-records/delete' => ['page' => 'waimao.source.yw_xiaoshoudingdan_genzongjilu', 'actions' => ['delete']],
        'GET sales-orders/templates' => ['page' => 'waimao.page.yw_xiaoshoudingdan_list', 'actions' => ['view']],
        'GET sales-orders/templates/download' => ['page' => 'waimao.page.yw_xiaoshoudingdan_list', 'actions' => ['export']],
        'GET procurement/pending/meta' => ['page' => 'waimao.page.yw_daicaigou_list', 'actions' => ['view']],
        'GET procurement/pending' => ['page' => 'waimao.page.yw_daicaigou_list', 'actions' => ['view']],
        'GET procurement/pending/suppliers' => ['page' => 'waimao.page.yw_daicaigou_list', 'actions' => ['view', 'create']],
        'POST procurement/pending/batch-create' => ['page' => 'waimao.page.yw_daicaigou_list', 'actions' => ['create']],
        'GET procurement/orders/meta' => ['page' => 'waimao.page.yw_caigoudingdan_list', 'actions' => ['view']],
        'GET procurement/orders' => ['page' => 'waimao.page.yw_caigoudingdan_list', 'actions' => ['view']],
        'GET procurement/orders/board' => ['page' => 'waimao.page.yw_caigoudingdan_list', 'actions' => ['view']],
        'GET procurement/orders/detail' => ['page' => 'waimao.page.yw_caigoudingdan_list', 'actions' => ['view', 'detail']],
        'GET procurement/orders/suppliers' => ['page' => 'waimao.page.yw_caigoudingdan_list', 'actions' => ['view', 'create', 'update']],
        'GET procurement/orders/products' => ['page' => 'waimao.page.yw_caigoudingdan_list', 'actions' => ['view', 'create', 'update']],
        'GET procurement/orders/sales-items' => ['page' => 'waimao.page.yw_caigoudingdan_list', 'actions' => ['view', 'create', 'update']],
        'POST procurement/orders/save' => ['page' => 'waimao.page.yw_caigoudingdan_list', 'write_id' => 'id'],
        'POST procurement/orders/delete' => ['page' => 'waimao.page.yw_caigoudingdan_list', 'actions' => ['delete']],
        'POST procurement/orders/clone' => ['page' => 'waimao.page.yw_caigoudingdan_list', 'actions' => ['create']],
        'POST procurement/orders/export-merge' => ['page' => 'waimao.page.yw_caigoudingdan_list', 'actions' => ['export']],
        'GET procurement/orders/templates' => ['page' => 'waimao.page.yw_caigoudingdan_list', 'actions' => ['view']],
        'GET procurement/orders/templates/download' => ['page' => 'waimao.page.yw_caigoudingdan_list', 'actions' => ['export']],
        'GET procurement/orders/inbound-info' => ['page' => 'waimao.source.yw_caigoudingdan_ruku', 'actions' => ['view']],
        'GET procurement/orders/inbound/options' => ['page' => 'waimao.source.yw_caigoudingdan_ruku', 'actions' => ['create']],
        'POST procurement/orders/inbound/create' => ['page' => 'waimao.source.yw_caigoudingdan_ruku', 'actions' => ['create']],
        'GET procurement/orders/payment-info' => ['page' => 'waimao.source.yw_caigoudingdan_fukuan_detail', 'actions' => ['view']],
        'GET procurement/orders/payment-form' => ['page' => 'waimao.source.yw_caigoudingdan_fukuan_detail', 'write_id' => 'payment_id'],
        'POST procurement/orders/payment/save' => ['page' => 'waimao.source.yw_caigoudingdan_fukuan_detail', 'write_id' => 'payment_id'],
        'POST procurement/orders/payment/delete' => ['page' => 'waimao.source.yw_caigoudingdan_fukuan_detail', 'actions' => ['delete']],
        'POST procurement/orders/payment/status' => ['page' => 'waimao.source.yw_caigoudingdan_fukuan_detail', 'actions' => ['update']],
        'GET procurement/orders/follow-info' => ['page' => 'waimao.source.yw_caigoudingdan_genzongjilu', 'actions' => ['view']],
        'POST procurement/orders/follow/save' => ['page' => 'waimao.source.yw_caigoudingdan_genzongjilu', 'actions' => ['create']],
        'GET procurement/orders/follow-records/meta' => ['page' => 'waimao.source.yw_caigoudingdan_genzongjilu', 'actions' => ['view']],
        'GET procurement/orders/follow-records' => ['page' => 'waimao.source.yw_caigoudingdan_genzongjilu', 'actions' => ['view']],
        'GET procurement/orders/follow-records/detail' => ['page' => 'waimao.source.yw_caigoudingdan_genzongjilu', 'actions' => ['view']],
        'POST procurement/orders/follow-records/save' => ['page' => 'waimao.source.yw_caigoudingdan_genzongjilu', 'actions' => ['update']],
        'POST procurement/orders/follow-records/delete' => ['page' => 'waimao.source.yw_caigoudingdan_genzongjilu', 'actions' => ['delete']],
        'GET shipping/pending/meta' => ['page' => 'waimao.page.yw_daichuyun_list', 'actions' => ['view']],
        'GET shipping/pending' => ['page' => 'waimao.page.yw_daichuyun_list', 'actions' => ['view']],
        'POST shipping/pending/create-order' => ['page' => 'waimao.page.yw_daichuyun_list', 'actions' => ['create']],
        'GET shipping/orders/meta' => ['page' => 'waimao.page.yw_chuyun_list', 'actions' => ['view']],
        'GET shipping/orders' => ['page' => 'waimao.page.yw_chuyun_list', 'actions' => ['view']],
        'GET shipping/orders/detail' => ['page' => 'waimao.page.yw_chuyun_list', 'actions' => ['view', 'detail', 'create', 'update']],
        'GET shipping/orders/service-providers' => ['page' => 'waimao.page.yw_chuyun_list', 'actions' => ['view', 'create', 'update']],
        'GET shipping/orders/templates' => ['page' => 'waimao.page.yw_chuyun_list', 'actions' => ['view']],
        'GET shipping/orders/templates/download' => ['page' => 'waimao.page.yw_chuyun_list', 'actions' => ['export']],
        'GET shipping/orders/templates/merge/download' => ['page' => 'waimao.page.yw_chuyun_list', 'actions' => ['export']],
        'GET shipping/orders/board' => ['page' => 'waimao.page.yw_chuyun_list', 'actions' => ['view']],
        'POST shipping/orders/export-range' => ['page' => 'waimao.page.yw_chuyun_list', 'actions' => ['export']],
        'GET shipping/orders/export-tasks' => ['page' => 'waimao.page.yw_chuyun_list', 'actions' => ['export']],
        'POST shipping/orders/export-tasks/retry' => ['page' => 'waimao.page.yw_chuyun_list', 'actions' => ['export']],
        'GET shipping/orders/export-tasks/download' => ['page' => 'waimao.page.yw_chuyun_list', 'actions' => ['export']],
        'POST shipping/orders/save' => ['pages' => ['waimao.page.yw_chuyun_list', 'waimao.page.yw_daichuyun_list'], 'write_id' => 'id'],
        'POST shipping/orders/delete' => ['page' => 'waimao.page.yw_chuyun_list', 'actions' => ['delete']],
        'POST shipping/orders/status' => ['page' => 'waimao.page.yw_chuyun_list', 'actions' => ['update']],
        'GET finance/purchase-payables/meta' => ['page' => 'waimao.page.cw_yingfukuan_list', 'actions' => ['view']],
        'GET finance/purchase-payables' => ['page' => 'waimao.page.cw_yingfukuan_list', 'actions' => ['view']],
        'POST finance/purchase-payables/pay' => ['page' => 'waimao.page.cw_yingfukuan_list', 'actions' => ['create']],
        'GET finance/purchase-paid/meta' => ['page' => 'waimao.page.cw_caigou_yifukuan_list', 'actions' => ['view']],
        'GET finance/purchase-paid' => ['page' => 'waimao.page.cw_caigou_yifukuan_list', 'actions' => ['view']],
        'POST finance/purchase-paid/delete' => ['page' => 'waimao.page.cw_caigou_yifukuan_list', 'actions' => ['delete']],
        'GET finance/sales-receivables/meta' => ['page' => 'waimao.page.cw_yingshoukuan_list', 'actions' => ['view']],
        'GET finance/sales-receivables' => ['page' => 'waimao.page.cw_yingshoukuan_list', 'actions' => ['view']],
        'POST finance/sales-receivables/receive' => ['page' => 'waimao.page.cw_yingshoukuan_list', 'actions' => ['create']],
        'GET finance/sales-receipts/meta' => ['page' => 'waimao.page.cw_xiaoshou_yishoukuan_list', 'actions' => ['view']],
        'GET finance/sales-receipts' => ['page' => 'waimao.page.cw_xiaoshou_yishoukuan_list', 'actions' => ['view']],
        'POST finance/sales-receipts/delete' => ['page' => 'waimao.page.cw_xiaoshou_yishoukuan_list', 'actions' => ['delete']],
        'GET finance/sales-payables/meta' => ['page' => 'waimao.page.cw_xiaoshou_yingfukuan_list', 'actions' => ['view']],
        'GET finance/sales-payables' => ['page' => 'waimao.page.cw_xiaoshou_yingfukuan_list', 'actions' => ['view']],
        'POST finance/sales-payables/pay' => ['page' => 'waimao.page.cw_xiaoshou_yingfukuan_list', 'actions' => ['create']],
        'GET finance/sales-payments/meta' => ['page' => 'waimao.page.cw_xiaoshou_yifukuan_list', 'actions' => ['view']],
        'GET finance/sales-payments' => ['page' => 'waimao.page.cw_xiaoshou_yifukuan_list', 'actions' => ['view']],
        'POST finance/sales-payments/delete' => ['page' => 'waimao.page.cw_xiaoshou_yifukuan_list', 'actions' => ['delete']],
        'GET finance/order-profits/meta' => ['page' => 'waimao.page.cw_lirun_list', 'actions' => ['view']],
        'GET finance/order-profits' => ['page' => 'waimao.page.cw_lirun_list', 'actions' => ['view']],
        'GET finance/order-profits/users' => ['page' => 'waimao.page.cw_lirun_list', 'actions' => ['view', 'create']],
        'GET finance/order-profits/detail' => ['page' => 'waimao.page.cw_lirun_list', 'actions' => ['view', 'detail']],
        'GET finance/order-profits/commissions' => ['page' => 'waimao.page.cw_lirun_list', 'actions' => ['view']],
        'POST finance/order-profits/commissions/save' => ['page' => 'waimao.page.cw_lirun_list', 'write_id' => 'record_id'],
        'POST finance/order-profits/commissions/delete' => ['page' => 'waimao.page.cw_lirun_list', 'actions' => ['delete']],
        'GET finance/order-profits/commissions/export' => ['page' => 'waimao.page.cw_lirun_list', 'actions' => ['export']],
        'GET reports/procurement-details/meta' => ['page' => 'waimao.page.tongji_yw_caigoudingdan_list', 'actions' => ['view']],
        'GET reports/procurement-details' => ['page' => 'waimao.page.tongji_yw_caigoudingdan_list', 'actions' => ['view']],
        'GET reports/quotation-details/meta' => ['page' => 'waimao.page.tongji_yw_baojiadan_list', 'actions' => ['view']],
        'GET reports/quotation-details' => ['page' => 'waimao.page.tongji_yw_baojiadan_list', 'actions' => ['view']],
        'GET reports/sales-details/meta' => ['page' => 'waimao.page.tongji_yw_xiaoshoudingdan_list', 'actions' => ['view']],
        'GET reports/sales-details' => ['page' => 'waimao.page.tongji_yw_xiaoshoudingdan_list', 'actions' => ['view']],
        'GET reports/shipping-details/meta' => ['page' => 'waimao.page.tongji_yw_xiaoshouchuyun_list', 'actions' => ['view']],
        'GET reports/shipping-details' => ['page' => 'waimao.page.tongji_yw_xiaoshouchuyun_list', 'actions' => ['view']],
        'GET reports/employee-performance/meta' => ['page' => 'waimao.page.tongji_yuangong_yeji_list', 'actions' => ['view']],
        'GET reports/employee-performance' => ['page' => 'waimao.page.tongji_yuangong_yeji_list', 'actions' => ['view']],

        'GET recycle/customers' => ['page' => 'waimao.page.re_custom_back_list', 'actions' => ['view']],
        'GET recycle/products' => ['page' => 'waimao.page.re_product_back_list', 'actions' => ['view']],
        'GET recycle/procurement-orders' => ['page' => 'waimao.page.re_yw_caigoudingdan_back_list', 'actions' => ['view']],
        'GET recycle/sales-orders' => ['page' => 'waimao.page.re_yw_xiaoshoudingdan_back_list', 'actions' => ['view']],
    ];

    /** 客户字典查询与操作使用的商户权限。 */
    private const array CUSTOMER_DICT_PAGES = [
        'source' => 'waimao.page.custom_laiyuan_list',
        'progress' => 'waimao.page.custom_jindu_list',
        'follow-method' => 'waimao.page.custom_genzongfangshi_list',
        'country' => 'waimao.page.country_list',
    ];

    /** 基础资料字典查询与操作使用的商户权限。 */
    private const array MASTERDATA_DICT_PAGES = [
        'loading-port' => 'waimao.page.yw_zbase_zhuangyungangkou_list',
        'destination-port' => 'waimao.page.yw_zbase_mudigangkou_list',
        'receipt-method' => 'waimao.page.yw_zbase_shouhuifangshi_list',
        'trade-term' => 'waimao.page.yw_zbase_jiagetiaokuan_list',
        'currency' => 'waimao.page.yw_zbase_bizhong_list',
        'sales-status' => 'waimao.page.yw_xiaoshoudingdan_flg_list',
        'purchase-status' => 'waimao.page.yw_caigoudingdan_flg_list',
        'outbound-status' => 'waimao.source.kc_chuku_flg',
        'inventory-audit-status' => 'waimao.source.kc_pandian_flg',
        'payment-type' => 'waimao.page.yw_zbase_fukuan_type_list',
        'receipt-type' => 'waimao.page.yw_zbase_shoukuan_type_list',
        'transport-mode' => 'waimao.page.yw_zbase_yunshufangshi_list',
    ];

    /** 报表明细查询与操作使用的商户权限。 */
    private const array REPORT_DETAIL_PAGES = [
        'procurement-details' => 'waimao.page.tongji_yw_caigoudingdan_list',
        'quotation-details' => 'waimao.page.tongji_yw_baojiadan_list',
        'sales-details' => 'waimao.page.tongji_yw_xiaoshoudingdan_list',
        'shipping-details' => 'waimao.page.tongji_yw_xiaoshouchuyun_list',
        'employee-performance' => 'waimao.page.tongji_yuangong_yeji_list',
    ];

    /** 财务导出查询与操作使用的商户权限。 */
    private const array FINANCE_EXPORT_PAGES = [
        'purchase-payables' => 'waimao.page.cw_yingfukuan_list',
        'purchase-paid' => 'waimao.page.cw_caigou_yifukuan_list',
        'sales-receivables' => 'waimao.page.cw_yingshoukuan_list',
        'sales-receipts' => 'waimao.page.cw_xiaoshou_yishoukuan_list',
        'sales-payables' => 'waimao.page.cw_xiaoshou_yingfukuan_list',
        'sales-payments' => 'waimao.page.cw_xiaoshou_yifukuan_list',
        'order-profits' => 'waimao.page.cw_lirun_list',
    ];

    public function requiredPermissions(Request $request): array
    {
        $method = strtoupper($request->method());
        $path = $this->normalizePath($request->path());
        $key = $method . ' ' . $path;

        if (isset(self::OPEN_API[$key])) {
            return [];
        }

        if ($key === 'GET dealer-compensation' && $request->get('format') === 'xlsx') {
            return [$request->get('kind') === 'events' ? 'waimao.page.dealer_compensation.export_commissions'
                : 'waimao.page.dealer_compensation.export'];
        }

        if (in_array($key, ['POST recycle/restore', 'POST recycle/hard-delete'], true)) {
            $entityType = trim((string)$request->post('entityType', ''));
            $page = [
                'customer' => 'waimao.page.re_custom_back_list',
                'product' => 'waimao.page.re_product_back_list',
                'purchase' => 'waimao.page.re_yw_caigoudingdan_back_list',
                'sales' => 'waimao.page.re_yw_xiaoshoudingdan_back_list',
            ][$entityType] ?? '';
            if ($page === '') {
                return ['waimao.recycle.invalid'];
            }

            $action = $key === 'POST recycle/hard-delete' ? 'hard_delete' : 'restore';

            return $this->expandRule(['page' => $page, 'actions' => [$action]], $request);
        }

        if ($key === 'POST finance/export') {
            $scene = trim((string)$request->post('scene', ''));
            $page = self::FINANCE_EXPORT_PAGES[$scene] ?? '';
            if ($page === '') {
                return ['waimao.finance.export.invalid'];
            }

            return $this->expandRule(['page' => $page, 'actions' => ['export']], $request);
        }

        if (isset(self::EXACT_RULES[$key])) {
            return $this->expandRule(self::EXACT_RULES[$key], $request);
        }

        $customerDictPermissions = $this->scenePermissions(
            $method,
            $path,
            'customer/dicts/',
            self::CUSTOMER_DICT_PAGES,
            $request
        );
        if ($customerDictPermissions !== null) {
            return $customerDictPermissions;
        }

        $masterDataDictPermissions = $this->scenePermissions(
            $method,
            $path,
            'masterdata/dicts/',
            self::MASTERDATA_DICT_PAGES,
            $request
        );
        if ($masterDataDictPermissions !== null) {
            return $masterDataDictPermissions;
        }

        $reportPermissions = $this->reportPermissions($method, $path, $request);
        if ($reportPermissions !== null) {
            return $reportPermissions;
        }

        return ['waimao.api.unmapped'];
    }

    /** 共用权限键的专用操作仍须开通对应菜单。 */
    public function requiredPackageMenus(Request $request): array
    {
        $key = $request->method() . ' ' . $this->normalizePath($request->path());
        $menus = match ($key) {
            'POST dealer-orders/ship' => ['DmsShipments'],
            'POST dealer-orders/confirm', 'POST dealer-orders/reject', 'POST dealer-orders/cancel',
            'POST dealer-orders/revise' => ['DmsOrders'],
            'GET dealer-trade-documents', 'GET dealer-trade-documents/detail',
            'GET dealer-trade-documents/sources', 'POST dealer-trade-documents/issue' => ['DmsTradeDocuments'],
            'GET dealer-orders/returns' => $request->get('order_id') === null ? ['DmsAfterSales'] : [],
            'GET dealer-orders/returns/export' => ['DmsAfterSales'],
            'POST dealer-orders/returns', 'POST dealer-orders/returns/change' => ['DmsAfterSales'],
            'GET dealer-finance/vouchers', 'GET dealer-finance/receivables',
            'POST dealer-finance/vouchers/review', 'POST dealer-finance/vouchers/allocate' => ['DmsPayments'],
            'POST dealer-compensation/payroll' => [$request->post('action') === 'settle_store' ? 'DmsCommissions' : 'DmsPayroll'],
            'GET dealer-compensation' => $request->get('format') === 'xlsx'
                ? [$request->get('kind') === 'events' ? 'DmsCommissions' : 'DmsPayroll'] : [],
            'GET dealer-orders/export' => [$request->get('document') === 'shipments' ? 'DmsShipments' : 'DmsOrders'],
            default => [],
        };

        return array_map(static fn (string $menu): string => MerchantMenuService::MENU_PREFIX . $menu, $menus);
    }

    private function reportPermissions(string $method, string $path, Request $request): ?array
    {
        if (strpos($path, 'reports/') !== 0) {
            return null;
        }

        $segments = explode('/', substr($path, strlen('reports/')));
        $slug = (string)($segments[0] ?? '');
        if (!isset(self::REPORT_DETAIL_PAGES[$slug])) {
            return null;
        }

        $tail = implode('/', array_slice($segments, 1));
        if ($method === 'GET' && ($tail === '' || $tail === 'meta')) {
            return $this->expandRule(['page' => self::REPORT_DETAIL_PAGES[$slug], 'actions' => ['view']], $request);
        }

        if (
            ($method === 'POST' && in_array($tail, ['export-all', 'export-selected', 'export-tasks/retry'], true))
            || ($method === 'GET' && in_array($tail, ['export-tasks', 'export-tasks/download'], true))
        ) {
            return $this->expandRule(['page' => self::REPORT_DETAIL_PAGES[$slug], 'actions' => ['export']], $request);
        }

        return null;
    }

    private function scenePermissions(string $method, string $path, string $prefix, array $pages, Request $request): ?array
    {
        if (strpos($path, $prefix) !== 0) {
            return null;
        }

        $segments = explode('/', substr($path, strlen($prefix)));
        $scene = (string)($segments[0] ?? '');
        if (!isset($pages[$scene])) {
            return null;
        }

        $tail = implode('/', array_slice($segments, 1));
        if ($method === 'GET' && ($tail === '' || $tail === 'meta')) {
            return $this->expandRule(['page' => $pages[$scene], 'actions' => ['view']], $request);
        }

        if ($method === 'POST' && $tail === 'save') {
            return $this->expandRule(['page' => $pages[$scene], 'write_id' => 'id'], $request);
        }

        if ($method === 'POST' && $tail === 'delete') {
            return $this->expandRule(['page' => $pages[$scene], 'actions' => ['delete']], $request);
        }

        return null;
    }

    private function expandRule(array $rule, Request $request): array
    {
        $pages = (array)($rule['pages'] ?? []);
        if (isset($rule['page'])) {
            $pages[] = (string)$rule['page'];
        }
        $pages = array_values(array_filter(array_map('strval', $pages), static fn (string $page): bool => $page !== ''));
        if ($pages === []) {
            return [];
        }

        if (isset($rule['write_id'])) {
            $action = $this->hasWriteId($request, $rule['write_id']) ? 'update' : 'create';
            return array_map(static fn (string $page): string => $page . '.' . $action, $pages);
        }

        $permissions = [];
        foreach ($pages as $page) {
            foreach ((array)($rule['actions'] ?? []) as $action) {
                $action = (string)$action;
                if ($action === 'view') {
                    $permissions[] = $page;
                }
                $permissions[] = $page . '.' . $action;
            }
        }

        return array_values(array_unique($permissions));
    }

    private function hasWriteId(Request $request, string|array $keys): bool
    {
        foreach ((array)$keys as $key) {
            $value = strtoupper($request->method()) === 'GET'
                ? $request->input((string)$key, 0)
                : $request->post((string)$key, 0);
            if ((int)$value > 0) {
                return true;
            }
        }

        return false;
    }

    private function normalizePath(string $path): string
    {
        $path = trim(parse_url($path, PHP_URL_PATH) ?: $path, '/');
        if (strpos($path, 'api/') === 0) {
            return substr($path, 4);
        }

        return $path;
    }
}
