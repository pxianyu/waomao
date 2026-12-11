<?php

declare(strict_types=1);

namespace app\merchant\service\menu;

/** 归集商户角色和 SaaS 套餐共用的页面与动作授权目录。 */
final class VueMenuService
{
    /** 商户权限配置中的模块键与路由分组。 */
    private const array GROUP_SLUGS = [
        'waimao.workbench' => 'workbench',
        'waimao.crm' => 'customer',
        'waimao.dealer' => 'dealer',
        'waimao.product' => 'product',
        'waimao.quote' => 'quotation',
        'waimao.order' => 'order',
        'waimao.procurement' => 'procurement',
        'waimao.shipping' => 'shipping',
        'waimao.inventory' => 'inventory',
        'waimao.finance' => 'finance',
        'waimao.report' => 'report',
        'waimao.recycle' => 'recycle',
        'waimao.masterdata' => 'masterdata',
        'waimao.system' => 'system',
    ];

    /** 权限卡片和分组展示使用的图标键。 */
    private const array GROUP_ICONS = [
        'waimao.workbench' => 'ri:dashboard-line',
        'waimao.crm' => 'ri:contacts-book-2-line',
        'waimao.dealer' => 'ri:shopping-cart-2-line',
        'waimao.product' => 'ri:archive-2-line',
        'waimao.quote' => 'ri:file-list-3-line',
        'waimao.order' => 'ri:shopping-bag-3-line',
        'waimao.procurement' => 'ri:truck-line',
        'waimao.shipping' => 'ri:ship-line',
        'waimao.inventory' => 'ri:store-2-line',
        'waimao.finance' => 'ri:money-cny-circle-line',
        'waimao.report' => 'ri:bar-chart-box-line',
        'waimao.recycle' => 'ri:delete-bin-6-line',
        'waimao.masterdata' => 'ri:database-2-line',
        'waimao.system' => 'ri:settings-3-line',
    ];

    /** 现有商户页面权限对应的 Vue 组件。 */
    private const array PAGE_COMPONENTS = [
        'waimao.page.Index_panle' => '/waimao/workbench/dashboard',
        'waimao.page.gongzuorenwu_list' => '/waimao/workbench/tasks',
        'waimao.page.biji_list' => '/waimao/workbench/notes',
        'waimao.page.custom_list' => '/waimao/customer/list',
        'waimao.page.dealer_price_list' => '/waimao/dealer/prices',
        'waimao.page.dealer_accounts' => '/waimao/dealer/accounts',
        'waimao.page.dealer_quotes' => '/waimao/dealer/quotes',
        'waimao.page.dealer_quote_templates' => '/waimao/dealer/quote-templates',
        'waimao.page.dealer_rfqs' => '/waimao/dealer/rfqs',
        'waimao.page.dealer_trade_documents' => '/waimao/dealer/trade-documents',
        'waimao.page.dealer_orders' => '/waimao/dealer/orders',
        'waimao.page.dealer_compensation' => '/waimao/dealer/compensation',
        'waimao.page.dealer_credit' => '/waimao/dealer/credit',
        'waimao.page.dealer_rebates' => '/waimao/dealer/rebates',
        'waimao.page.dealer_promotions' => '/waimao/dealer/promotions',
        'waimao.page.sales_stores' => '/waimao/dealer/stores',
        'waimao.page.custom_gonghai_list' => '/waimao/customer/list',
        'waimao.page.custom_chachong_list' => '/waimao/customer/list',
        'waimao.page.product_list' => '/waimao/product/list',
        'waimao.page.product_attributes' => '/waimao/product/attributes',
        'waimao.page.product_brands' => '/waimao/product/brands',
        'waimao.page.product_spec_templates' => '/waimao/product/spec-templates',
        'waimao.page.gongyingshang_list' => '/waimao/product/supplier',
        'waimao.page.tonghang_list' => '/waimao/product/competitor',
        'waimao.page.product_catalog_list' => '/waimao/product/catalog',
        'waimao.page.product_catalog_templates' => '/waimao/product/catalog-templates',
        'waimao.page.danwei_list' => '/waimao/product/unit',
        'waimao.page.custom_laiyuan_list' => '/waimao/customer/dict',
        'waimao.page.custom_jindu_list' => '/waimao/customer/dict',
        'waimao.page.custom_genzongfangshi_list' => '/waimao/customer/dict',
        'waimao.page.country_list' => '/waimao/customer/dict',
        'waimao.page.yw_zbase_zhuangyungangkou_list' => '/waimao/masterdata/dict',
        'waimao.page.yw_zbase_mudigangkou_list' => '/waimao/masterdata/dict',
        'waimao.page.yw_zbase_shouhuifangshi_list' => '/waimao/masterdata/dict',
        'waimao.page.yw_zbase_jiagetiaokuan_list' => '/waimao/masterdata/dict',
        'waimao.page.yw_zbase_bizhong_list' => '/waimao/masterdata/dict',
        'waimao.page.yw_xiaoshoudingdan_flg_list' => '/waimao/masterdata/dict',
        'waimao.page.yw_caigoudingdan_flg_list' => '/waimao/masterdata/dict',
        'waimao.page.yw_zbase_fukuan_type_list' => '/waimao/masterdata/dict',
        'waimao.page.yw_zbase_shoukuan_type_list' => '/waimao/masterdata/dict',
        'waimao.page.yw_zbase_yunshufangshi_list' => '/waimao/masterdata/dict',
        'waimao.page.kc_kucun_list' => '/waimao/inventory/stocks',
        'waimao.page.kc_pandian_list' => '/waimao/inventory/audits',
        'waimao.page.cangku_list' => '/waimao/inventory/warehouse',
        'waimao.page.bank_list' => '/waimao/masterdata/settlement-account',
        'waimao.page.fuwushang_list' => '/waimao/masterdata/service-provider',
        'waimao.page.fuwushang_type_list' => '/waimao/masterdata/service-provider-type',
        'waimao.page.moban_list' => '/waimao/masterdata/template',
        'waimao.page.yw_baojiadan_list' => '/waimao/quotation/orders',
        'waimao.page.yw_yangpindan_list' => '/waimao/order/samples',
        'waimao.page.yw_xiaoshoudingdan_list' => '/waimao/order/sales',
        'waimao.page.yw_daicaigou_list' => '/waimao/procurement/pending',
        'waimao.page.yw_caigoudingdan_list' => '/waimao/procurement/orders',
        'waimao.page.yw_daichuyun_list' => '/waimao/shipping/pending',
        'waimao.page.yw_chuyun_list' => '/waimao/shipping/orders',
        'waimao.page.cw_yingfukuan_list' => '/waimao/finance/purchase-payables',
        'waimao.page.cw_caigou_yifukuan_list' => '/waimao/finance/purchase-paid',
        'waimao.page.cw_yingshoukuan_list' => '/waimao/finance/sales-receivables',
        'waimao.page.cw_xiaoshou_yishoukuan_list' => '/waimao/finance/sales-receipts',
        'waimao.page.cw_xiaoshou_yingfukuan_list' => '/waimao/finance/sales-payables',
        'waimao.page.cw_xiaoshou_yifukuan_list' => '/waimao/finance/sales-payments',
        'waimao.page.cw_lirun_list' => '/waimao/finance/order-profits',
        'waimao.page.tongji_yw_caigoudingdan_list' => '/waimao/report/procurement-details',
        'waimao.page.tongji_yw_baojiadan_list' => '/waimao/report/quotation-details',
        'waimao.page.tongji_yw_xiaoshoudingdan_list' => '/waimao/report/sales-details',
        'waimao.page.tongji_yw_xiaoshouchuyun_list' => '/waimao/report/shipping-details',
        'waimao.page.tongji_yuangong_yeji_list' => '/waimao/report/employee-performance',
        'waimao.page.kc_dairuku_list' => '/waimao/inventory/pending-inbound',
        'waimao.page.kc_ruku_list' => '/waimao/inventory/in-orders',
        'waimao.page.kc_daichuku_list' => '/waimao/inventory/pending-outbound',
        'waimao.page.kc_chuku_list' => '/waimao/inventory/out-orders',
        'waimao.page.re_custom_back_list' => '/waimao/recycle/customers',
        'waimao.page.re_product_back_list' => '/waimao/recycle/products',
        'waimao.page.re_yw_caigoudingdan_back_list' => '/waimao/recycle/procurement-orders',
        'waimao.page.re_yw_xiaoshoudingdan_back_list' => '/waimao/recycle/sales-orders',
        'waimao.page.system_set' => '/system/settings',
        'waimao.page.materials' => '/waimao/system/materials',
        'waimao.page.operation_logs' => '/waimao/system/operation-logs',
        'waimao.page.bumen_list' => '/system/department',
        'waimao.page.user_list' => '/system/user',
        'waimao.page.juese_list' => '/system/role',
        'waimao.page.export_task_center' => '/waimao/system/export-tasks',
    ];

    /** 历史业务权限页面对应的现有 Vue 组件。 */
    private const array SOURCE_PAGE_COMPONENTS = [
        'custom_genzongjilu' => '/waimao/customer/follow-records',
        'custom_type' => '/waimao/customer/list',
        'product_type' => '/waimao/product/list',
        'gongyingshang_type' => '/waimao/masterdata/service-provider-type',
        'product_gongyingshang' => '/waimao/product/supplier',
        'yw_xiaoshoudingdan_genzongjilu' => '/waimao/order/follow-records',
        'yw_xiaoshoudingdan_fukuan_detail' => '/waimao/finance/sales-payments',
        'yw_xiaoshoudingdan_caigou_amount' => '/waimao/procurement/orders',
        'yw_xiaoshoudingdan_tuishui_amount' => '/waimao/finance/order-profits',
        'yw_xiaoshoudingdan_shoukuan_detail' => '/waimao/finance/sales-receipts',
        'yw_xiaoshoudingdan_caigou' => '/waimao/procurement/orders',
        'yw_xiaoshoudingdan_chuyun' => '/waimao/shipping/orders',
        'yw_xiaoshoudingdan_chuku' => '/waimao/inventory/out-orders',
        'yw_xiaoshoudingdan_lirun' => '/waimao/finance/order-profits',
        'yw_caigoudingdan_genzongjilu' => '/waimao/procurement/follow-records',
        'yw_caigoudingdan_fukuan_detail' => '/waimao/finance/purchase-paid',
        'yw_caigoudingdan_ruku' => '/waimao/inventory/in-orders',
        'kc_chuku_flg' => '/waimao/masterdata/dict',
        'kc_pandian_flg' => '/waimao/masterdata/dict',
    ];

    /** 指定业务关联页对外保留的访问路径。 */
    private const array SOURCE_PAGE_ROUTES = [
        'a1' => '/waimao/workbench/dashboard',
        'gongzuorenwu' => '/waimao/workbench/tasks',
        'biji' => '/waimao/workbench/notes',
        'custom' => '/waimao/customer/list',
        'custom_gonghai' => '/waimao/customer/public-pool',
        'custom_chachong' => '/waimao/customer/duplicate-check',
        'custom_laiyuan' => '/waimao/customer/custom-laiyuan-list',
        'custom_jindu' => '/waimao/customer/custom-jindu-list',
        'custom_genzongfangshi' => '/waimao/customer/custom-genzongfangshi-list',
        'country' => '/waimao/customer/country-list',
        'product' => '/waimao/product/list',
        'gongyingshang' => '/waimao/product/supplier',
        'tonghang' => '/waimao/product/competitor',
        'product_catalog' => '/waimao/product/catalog',
        'danwei' => '/waimao/product/unit',
        'yw_zbase_zhuangyungangkou' => '/waimao/masterdata/yw-zbase-zhuangyungangkou-list',
        'yw_zbase_mudigangkou' => '/waimao/masterdata/yw-zbase-mudigangkou-list',
        'yw_zbase_shouhuifangshi' => '/waimao/masterdata/yw-zbase-shouhuifangshi-list',
        'yw_zbase_jiagetiaokuan' => '/waimao/masterdata/yw-zbase-jiagetiaokuan-list',
        'yw_zbase_bizhong' => '/waimao/masterdata/yw-zbase-bizhong-list',
        'yw_xiaoshoudingdan_flg' => '/waimao/masterdata/yw-xiaoshoudingdan-flg-list',
        'yw_caigoudingdan_flg' => '/waimao/masterdata/yw-caigoudingdan-flg-list',
        'kc_chuku_flg' => '/waimao/masterdata/kc-chuku-flg-list',
        'kc_pandian_flg' => '/waimao/masterdata/kc-pandian-flg-list',
        'bank' => '/waimao/masterdata/settlement-account',
        'yw_zbase_fukuan_type' => '/waimao/masterdata/yw-zbase-fukuan-type-list',
        'yw_zbase_shoukuan_type' => '/waimao/masterdata/yw-zbase-shoukuan-type-list',
        'yw_zbase_yunshufangshi' => '/waimao/masterdata/yw-zbase-yunshufangshi-list',
        'custom_genzongjilu' => '/waimao/source-permissions/custom-genzongjilu',
        'custom_type' => '/waimao/source-permissions/custom-type',
        'product_type' => '/waimao/source-permissions/product-type',
        'gongyingshang_type' => '/waimao/source-permissions/gongyingshang-type',
        'product_gongyingshang' => '/waimao/source-permissions/product-gongyingshang',
        'yw_xiaoshoudingdan_genzongjilu' => '/waimao/source-permissions/yw-xiaoshoudingdan-genzongjilu',
        'yw_xiaoshoudingdan_fukuan_detail' => '/waimao/source-permissions/yw-xiaoshoudingdan-fukuan-detail',
        'yw_xiaoshoudingdan_caigou_amount' => '/waimao/source-permissions/yw-xiaoshoudingdan-caigou-amount',
        'yw_xiaoshoudingdan_tuishui_amount' => '/waimao/source-permissions/yw-xiaoshoudingdan-tuishui-amount',
        'yw_xiaoshoudingdan_shoukuan_detail' => '/waimao/source-permissions/yw-xiaoshoudingdan-shoukuan-detail',
        'yw_xiaoshoudingdan_caigou' => '/waimao/source-permissions/yw-xiaoshoudingdan-caigou',
        'yw_xiaoshoudingdan_chuyun' => '/waimao/source-permissions/yw-xiaoshoudingdan-chuyun',
        'yw_xiaoshoudingdan_chuku' => '/waimao/source-permissions/yw-xiaoshoudingdan-chuku',
        'yw_xiaoshoudingdan_lirun' => '/waimao/source-permissions/yw-xiaoshoudingdan-lirun',
        'yw_caigoudingdan_genzongjilu' => '/waimao/source-permissions/yw-caigoudingdan-genzongjilu',
        'yw_caigoudingdan_fukuan_detail' => '/waimao/source-permissions/yw-caigoudingdan-fukuan-detail',
        'yw_caigoudingdan_ruku' => '/waimao/source-permissions/yw-caigoudingdan-ruku',
    ];

    /** 权限页显式指定的路由子路径。 */
    private const array PAGE_SLUGS = [
        'waimao.page.Index_panle' => 'dashboard',
        'waimao.page.system_set' => 'settings',
        'waimao.page.materials' => 'materials',
        'waimao.page.operation_logs' => 'operation-logs',
        'waimao.page.bumen_list' => 'department',
        'waimao.page.user_list' => 'user',
        'waimao.page.juese_list' => 'role',
        'waimao.page.export_task_center' => 'export-tasks',
        'waimao.page.custom_gonghai_list' => 'public-pool',
        'waimao.page.dealer_price_list' => 'dealer-prices',
        'waimao.page.dealer_accounts' => 'dealer-accounts',
        'waimao.page.dealer_quotes' => 'dealer-quotes',
        'waimao.page.dealer_quote_templates' => 'quote-templates',
        'waimao.page.dealer_rfqs' => 'dealer-rfqs',
        'waimao.page.dealer_trade_documents' => 'dealer-trade-documents',
        'waimao.page.dealer_orders' => 'dealer-orders',
        'waimao.page.dealer_compensation' => 'dealer-compensation',
        'waimao.page.dealer_credit' => 'credit',
        'waimao.page.dealer_rebates' => 'rebates',
        'waimao.page.dealer_promotions' => 'promotions',
        'waimao.page.custom_chachong_list' => 'duplicate-check',
        'waimao.page.yw_baojiadan_list' => 'orders',
        'waimao.page.yw_yangpindan_list' => 'samples',
        'waimao.page.yw_xiaoshoudingdan_list' => 'sales',
        'waimao.page.yw_daicaigou_list' => 'pending',
        'waimao.page.yw_caigoudingdan_list' => 'orders',
        'waimao.page.yw_daichuyun_list' => 'pending',
        'waimao.page.yw_chuyun_list' => 'orders',
        'waimao.page.cw_yingfukuan_list' => 'purchase-payables',
        'waimao.page.cw_caigou_yifukuan_list' => 'purchase-paid',
        'waimao.page.cw_yingshoukuan_list' => 'sales-receivables',
        'waimao.page.cw_xiaoshou_yishoukuan_list' => 'sales-receipts',
        'waimao.page.cw_xiaoshou_yingfukuan_list' => 'sales-payables',
        'waimao.page.cw_xiaoshou_yifukuan_list' => 'sales-payments',
        'waimao.page.cw_lirun_list' => 'order-profits',
        'waimao.page.tongji_yw_caigoudingdan_list' => 'procurement-details',
        'waimao.page.tongji_yw_baojiadan_list' => 'quotation-details',
        'waimao.page.tongji_yw_xiaoshoudingdan_list' => 'sales-details',
        'waimao.page.tongji_yw_xiaoshouchuyun_list' => 'shipping-details',
        'waimao.page.tongji_yuangong_yeji_list' => 'employee-performance',
        'waimao.page.kc_kucun_list' => 'stocks',
        'waimao.page.kc_pandian_list' => 'audits',
        'waimao.page.kc_dairuku_list' => 'pending-inbound',
        'waimao.page.kc_ruku_list' => 'in-orders',
        'waimao.page.kc_daichuku_list' => 'pending-outbound',
        'waimao.page.kc_chuku_list' => 'out-orders',
        'waimao.page.re_custom_back_list' => 'customers',
        'waimao.page.re_product_back_list' => 'products',
        'waimao.page.re_yw_caigoudingdan_back_list' => 'procurement-orders',
        'waimao.page.re_yw_xiaoshoudingdan_back_list' => 'sales-orders',
    ];

    /** 权限页显示的操作名称。 */
    private const array ACTION_TITLES = [
        'view' => '查看',
        'detail' => '详情',
        'create' => '新增',
        'update' => '编辑',
        'delete' => '删除',
        'hard_delete' => '彻底删除',
        'import' => '导入',
        'export' => '导出',
        'export_commissions' => '导出提成',
        'create_return' => '新增售后',
        'upload' => '上传',
        'download' => '下载',
        'preview' => '预览',
        'log' => '登录日志',
        'restore' => '恢复',
        'main_column_config' => '主列配置',
        'sub_column_config' => '子列配置',
        'data_scope_child' => '下级数据',
        'data_scope_self' => '本人数据',
        'assign' => '分配',
        'direct_price' => '管理厂家直营价盘',
        'manage_all' => '管理厂家全部门店',
        'replenish' => '查看和处理门店补货',
        'replenish_settle' => '核销门店补货应付',
        'direct' => '经营厂家直营渠道',
        'publish' => '发布',
        'approve' => '审核',
        'ship' => '发货',
        'report' => '经营统计与应收',
        'settle' => '核实付款及核销',
        'manage' => '配置薪资、提成与工资结算',
        'store_view' => '查看授权门店佣金',
    ];

    /** 按商户页面配置可授权的动作键。 */
    private const array PAGE_ACTIONS = [
        'waimao.page.Index_panle' => ['view'],
        'waimao.page.gongzuorenwu_list' => ['view', 'create', 'update', 'delete'],
        'waimao.page.biji_list' => ['view', 'create', 'update', 'delete'],
        'waimao.page.custom_list' => ['view', 'create', 'update', 'delete', 'import', 'export', 'assign'],
        'waimao.page.dealer_price_list' => ['view', 'create', 'update', 'delete', 'direct_price'],
        'waimao.page.dealer_accounts' => ['view', 'update'],
        'waimao.page.dealer_quotes' => ['view', 'create', 'update', 'publish', 'approve', 'export', 'direct'],
        'waimao.page.dealer_quote_templates' => ['view', 'update'],
        'waimao.page.dealer_rfqs' => ['view', 'create', 'update', 'direct'],
        'waimao.page.dealer_trade_documents' => ['view', 'create'],
        'waimao.page.dealer_orders' => ['view', 'create', 'create_return', 'approve', 'ship', 'report', 'settle', 'direct', 'export'],
        'waimao.page.dealer_compensation' => ['view', 'manage', 'store_view', 'export', 'export_commissions'],
        'waimao.page.dealer_credit' => ['view', 'update'],
        'waimao.page.dealer_rebates' => ['view', 'create', 'update', 'export'],
        'waimao.page.dealer_promotions' => ['view', 'create', 'update'],
        'waimao.page.sales_stores' => ['view', 'create', 'update', 'assign', 'manage_all', 'replenish', 'replenish_settle'],
        'waimao.page.custom_gonghai_list' => ['view', 'update'],
        'waimao.page.custom_chachong_list' => ['view'],
        'waimao.page.product_list' => ['view', 'create', 'update', 'delete', 'import', 'export'],
        'waimao.page.product_attributes' => ['view', 'update'],
        'waimao.page.product_brands' => ['view', 'create', 'update', 'delete'],
        'waimao.page.product_spec_templates' => ['view', 'create', 'update'],
        'waimao.page.gongyingshang_list' => ['view', 'detail', 'create', 'update', 'delete', 'import', 'export'],
        'waimao.page.tonghang_list' => ['view', 'detail', 'create', 'update', 'delete', 'import', 'export'],
        'waimao.page.product_catalog_list' => ['view', 'detail', 'create', 'update', 'delete', 'export'],
        'waimao.page.product_catalog_templates' => ['view', 'create', 'update', 'delete'],
        'waimao.page.danwei_list' => ['view', 'detail', 'create', 'update', 'delete'],
        'waimao.page.custom_laiyuan_list' => ['view', 'create', 'update', 'delete'],
        'waimao.page.custom_jindu_list' => ['view', 'create', 'update', 'delete'],
        'waimao.page.custom_genzongfangshi_list' => ['view', 'create', 'update', 'delete'],
        'waimao.page.country_list' => ['view', 'create', 'update', 'delete'],
        'waimao.page.yw_zbase_zhuangyungangkou_list' => ['view', 'create', 'update', 'delete'],
        'waimao.page.yw_zbase_mudigangkou_list' => ['view', 'create', 'update', 'delete'],
        'waimao.page.yw_zbase_shouhuifangshi_list' => ['view', 'create', 'update', 'delete'],
        'waimao.page.yw_zbase_jiagetiaokuan_list' => ['view', 'create', 'update', 'delete'],
        'waimao.page.yw_zbase_bizhong_list' => ['view', 'create', 'update', 'delete'],
        'waimao.page.yw_xiaoshoudingdan_flg_list' => ['view', 'create', 'update', 'delete'],
        'waimao.page.yw_caigoudingdan_flg_list' => ['view', 'create', 'update', 'delete'],
        'waimao.page.yw_zbase_fukuan_type_list' => ['view', 'create', 'update', 'delete'],
        'waimao.page.yw_zbase_shoukuan_type_list' => ['view', 'create', 'update', 'delete'],
        'waimao.page.yw_zbase_yunshufangshi_list' => ['view', 'create', 'update', 'delete'],
        'waimao.page.cangku_list' => ['view', 'create', 'update', 'delete'],
        'waimao.page.bank_list' => ['view', 'create', 'update', 'delete'],
        'waimao.page.fuwushang_list' => ['view', 'create', 'update', 'delete', 'main_column_config'],
        'waimao.page.fuwushang_type_list' => ['view', 'create', 'update', 'delete'],
        'waimao.page.moban_list' => ['view', 'create', 'update', 'delete'],
        'waimao.page.yw_baojiadan_list' => ['view', 'create', 'update', 'delete', 'import', 'export'],
        'waimao.page.yw_yangpindan_list' => ['view', 'detail', 'create', 'update', 'delete', 'export'],
        'waimao.page.yw_xiaoshoudingdan_list' => ['view', 'create', 'update', 'delete', 'export'],
        'waimao.page.yw_daicaigou_list' => ['view', 'create'],
        'waimao.page.yw_caigoudingdan_list' => ['view', 'create', 'update', 'delete', 'export'],
        'waimao.page.yw_daichuyun_list' => ['view', 'create', 'update'],
        'waimao.page.yw_chuyun_list' => ['view', 'detail', 'create', 'update', 'delete', 'export'],
        'waimao.page.cw_yingfukuan_list' => ['view', 'create', 'export'],
        'waimao.page.cw_caigou_yifukuan_list' => ['view', 'delete', 'export'],
        'waimao.page.cw_yingshoukuan_list' => ['view', 'create', 'export'],
        'waimao.page.cw_xiaoshou_yishoukuan_list' => ['view', 'delete', 'export'],
        'waimao.page.cw_xiaoshou_yingfukuan_list' => ['view', 'create', 'export'],
        'waimao.page.cw_xiaoshou_yifukuan_list' => ['view', 'delete', 'export'],
        'waimao.page.cw_lirun_list' => ['view', 'detail', 'create', 'update', 'delete', 'export'],
        'waimao.page.tongji_yw_caigoudingdan_list' => ['view', 'export'],
        'waimao.page.tongji_yw_baojiadan_list' => ['view', 'export'],
        'waimao.page.tongji_yw_xiaoshoudingdan_list' => ['view', 'export'],
        'waimao.page.tongji_yw_xiaoshouchuyun_list' => ['view', 'export'],
        'waimao.page.tongji_yuangong_yeji_list' => ['view', 'export'],
        'waimao.page.kc_kucun_list' => ['view', 'detail', 'export'],
        'waimao.page.kc_pandian_list' => ['view', 'detail', 'create', 'delete'],
        'waimao.page.kc_dairuku_list' => ['view', 'create'],
        'waimao.page.kc_ruku_list' => ['view', 'detail', 'create', 'delete'],
        'waimao.page.kc_daichuku_list' => ['view', 'create'],
        'waimao.page.kc_chuku_list' => ['view', 'detail', 'create', 'delete'],
        'waimao.page.re_custom_back_list' => ['view', 'restore', 'hard_delete'],
        'waimao.page.re_product_back_list' => ['view', 'restore', 'hard_delete'],
        'waimao.page.re_yw_caigoudingdan_back_list' => ['view', 'restore', 'hard_delete'],
        'waimao.page.re_yw_xiaoshoudingdan_back_list' => ['view', 'restore', 'hard_delete'],
        'waimao.page.system_set' => ['view', 'update'],
        'waimao.page.materials' => ['view', 'update', 'delete'],
        'waimao.page.operation_logs' => ['view'],
        'waimao.page.bumen_list' => ['view', 'create', 'update', 'delete'],
        'waimao.page.user_list' => ['view', 'create', 'update', 'delete', 'log'],
        'waimao.page.juese_list' => ['view', 'create', 'update', 'delete'],
        'waimao.page.export_task_center' => ['view', 'export', 'download'],
    ];

    /** 旧权限目录的页面标识与现有商户权限键映射。 */
    private const array SOURCE_PAGE_MARKS = [
        'a1' => 'waimao.page.Index_panle',
        'yw_xiaoshoudingdan_lirun' => 'waimao.page.cw_lirun_list',
        'gongzuorenwu' => 'waimao.page.gongzuorenwu_list',
        'biji' => 'waimao.page.biji_list',
        'custom' => 'waimao.page.custom_list',
        'custom_gonghai' => 'waimao.page.custom_gonghai_list',
        'custom_chachong' => 'waimao.page.custom_chachong_list',
        'custom_laiyuan' => 'waimao.page.custom_laiyuan_list',
        'custom_jindu' => 'waimao.page.custom_jindu_list',
        'custom_genzongfangshi' => 'waimao.page.custom_genzongfangshi_list',
        'country' => 'waimao.page.country_list',
        'product' => 'waimao.page.product_list',
        'gongyingshang' => 'waimao.page.gongyingshang_list',
        'tonghang' => 'waimao.page.tonghang_list',
        'product_catalog' => 'waimao.page.product_catalog_list',
        'danwei' => 'waimao.page.danwei_list',
        'yw_baojiadan' => 'waimao.page.yw_baojiadan_list',
        'yw_yangpindan' => 'waimao.page.yw_yangpindan_list',
        'yw_xiaoshoudingdan' => 'waimao.page.yw_xiaoshoudingdan_list',
        'yw_daicaigou' => 'waimao.page.yw_daicaigou_list',
        'yw_caigoudingdan' => 'waimao.page.yw_caigoudingdan_list',
        'yw_daichuyun' => 'waimao.page.yw_daichuyun_list',
        'yw_chuyun' => 'waimao.page.yw_chuyun_list',
        'kc_kucun' => 'waimao.page.kc_kucun_list',
        'kc_pandian' => 'waimao.page.kc_pandian_list',
        'kc_dairuku' => 'waimao.page.kc_dairuku_list',
        'kc_ruku' => 'waimao.page.kc_ruku_list',
        'kc_daichuku' => 'waimao.page.kc_daichuku_list',
        'kc_chuku' => 'waimao.page.kc_chuku_list',
        'cangku' => 'waimao.page.cangku_list',
        'cw_yingfukuan' => 'waimao.page.cw_yingfukuan_list',
        'cw_caigou_yifukuan' => 'waimao.page.cw_caigou_yifukuan_list',
        'cw_yingshoukuan' => 'waimao.page.cw_yingshoukuan_list',
        'cw_xiaoshou_yishoukuan' => 'waimao.page.cw_xiaoshou_yishoukuan_list',
        'cw_xiaoshou_yingfukuan' => 'waimao.page.cw_xiaoshou_yingfukuan_list',
        'cw_xiaoshou_yifukuan' => 'waimao.page.cw_xiaoshou_yifukuan_list',
        'cw_lirun' => 'waimao.page.cw_lirun_list',
        'tongji_yw_caigoudingdan' => 'waimao.page.tongji_yw_caigoudingdan_list',
        'tongji_yw_baojiadan' => 'waimao.page.tongji_yw_baojiadan_list',
        'tongji_yw_xiaoshoudingdan' => 'waimao.page.tongji_yw_xiaoshoudingdan_list',
        'tongji_yw_xiaoshouchuyun' => 'waimao.page.tongji_yw_xiaoshouchuyun_list',
        'tongji_yuangong_yeji' => 'waimao.page.tongji_yuangong_yeji_list',
        're_custom_back' => 'waimao.page.re_custom_back_list',
        're_product_back' => 'waimao.page.re_product_back_list',
        're_yw_caigoudingdan_back' => 'waimao.page.re_yw_caigoudingdan_back_list',
        're_yw_xiaoshoudingdan_back' => 'waimao.page.re_yw_xiaoshoudingdan_back_list',
        'moban' => 'waimao.page.moban_list',
        'fuwushang' => 'waimao.page.fuwushang_list',
        'fuwushang_type' => 'waimao.page.fuwushang_type_list',
        'yw_zbase_zhuangyungangkou' => 'waimao.page.yw_zbase_zhuangyungangkou_list',
        'yw_zbase_mudigangkou' => 'waimao.page.yw_zbase_mudigangkou_list',
        'yw_zbase_shouhuifangshi' => 'waimao.page.yw_zbase_shouhuifangshi_list',
        'yw_zbase_jiagetiaokuan' => 'waimao.page.yw_zbase_jiagetiaokuan_list',
        'yw_zbase_bizhong' => 'waimao.page.yw_zbase_bizhong_list',
        'yw_xiaoshoudingdan_flg' => 'waimao.page.yw_xiaoshoudingdan_flg_list',
        'yw_caigoudingdan_flg' => 'waimao.page.yw_caigoudingdan_flg_list',
        'bank' => 'waimao.page.bank_list',
        'yw_zbase_fukuan_type' => 'waimao.page.yw_zbase_fukuan_type_list',
        'yw_zbase_shoukuan_type' => 'waimao.page.yw_zbase_shoukuan_type_list',
        'yw_zbase_yunshufangshi' => 'waimao.page.yw_zbase_yunshufangshi_list',
        'system_set' => 'waimao.page.system_set',
        'bumen' => 'waimao.page.bumen_list',
        'juese' => 'waimao.page.juese_list',
        'user' => 'waimao.page.user_list',
    ];

    /** 工作台源权限代码对应的统计动作键。 */
    private const array SOURCE_DASHBOARD_ACTIONS = [
        '新增客户数' => 'new_customer_count',
        '新增报价数' => 'new_quotation_count',
        '新增订单数' => 'new_order_count',
        '新增出运单数' => 'new_shipping_count',
        '订单金额' => 'order_amount',
        '收款金额(兑RMB)' => 'receipt_amount_rmb',
    ];

    /** 从显式商户页面配置生成可分配权限的树。 */
    private function makeMenuList(?array $permissions): array
    {
        $groups = include base_path('app/merchant/service/menu/catalog.php');
        if (!is_array($groups)) {
            return [];
        }

        $menus = [];
        foreach ($groups as $index => $group) {
            if (!is_array($group)) {
                continue;
            }

            $groupKey = trim((string)($group['key'] ?? ''));
            $groupTitle = trim((string)($group['title'] ?? ''));
            if ($groupKey === '' || $groupTitle === '') {
                continue;
            }

            $slug = self::GROUP_SLUGS[$groupKey] ?? $this->slugFromKey($groupKey);
            $children = $this->children((array)($group['children'] ?? []), $slug, $permissions);
            if ($children === []) {
                continue;
            }

            $menus[] = [
                'id' => $index + 1,
                'path' => 'waimao/' . $slug,
                'name' => $this->routeName('waimao-' . $slug),
                'component' => '/index/index',
                'redirect' => '/waimao/' . $slug . '/' . (string)($children[0]['path'] ?? ''),
                'meta' => [
                    'title' => $groupTitle,
                    'icon' => self::GROUP_ICONS[$groupKey] ?? 'ri:folder-3-line',
                ],
                'children' => $children,
            ];
        }

        return $menus;
    }

    /** 供角色及套餐读取已归并的页面、动作和权限键。 */
    public function permissionPayload(?array $permissions = null): array
    {
        $menus = $this->deduplicatePermissionPages(
            $this->sourcePermissionMenus($permissions)
        );
        return $this->payloadFromMenus($menus);
    }

    /** 把重复页面的动作合入首个页面以保持授权键唯一。 */
    private function deduplicatePermissionPages(array $menus): array
    {
        $locations = [];
        foreach ($menus as $menuIndex => &$menu) {
            foreach ((array)($menu['children'] ?? []) as $pageIndex => $page) {
                $authMark = trim((string)($page['meta']['authMark'] ?? ''));
                if ($authMark === '') {
                    continue;
                }

                if (!isset($locations[$authMark])) {
                    $locations[$authMark] = [$menuIndex, $pageIndex];
                    continue;
                }

                [$firstMenuIndex, $firstPageIndex] = $locations[$authMark];
                $firstPage = &$menus[$firstMenuIndex]['children'][$firstPageIndex];
                $actions = array_merge(
                    (array)($firstPage['meta']['authList'] ?? []),
                    (array)($page['meta']['authList'] ?? [])
                );
                $uniqueActions = [];
                foreach ($actions as $action) {
                    $actionMark = trim((string)($action['authMark'] ?? ''));
                    if ($actionMark !== '') {
                        $uniqueActions[$actionMark] = $action;
                    }
                }
                $firstPage['meta']['authList'] = array_values($uniqueActions);
                unset($firstPage);
                unset($menu['children'][$pageIndex]);
            }
            $menu['children'] = array_values((array)($menu['children'] ?? []));
        }
        unset($menu);

        return array_values(array_filter(
            $menus,
            static fn (array $menu): bool => !empty($menu['children'])
        ));
    }

    /** 遍历目录树，将页面授权和按钮授权展开成独立列表。 */
    public function payloadFromMenus(array $menus): array
    {
        $pages = [];
        $actions = [];
        $permissionMarks = [];

        $collect = function (array $items) use (&$collect, &$pages, &$actions, &$permissionMarks): void {
            foreach ($items as $item) {
                if (!is_array($item)) {
                    continue;
                }

                $meta = (array)($item['meta'] ?? []);
                $title = (string)($meta['title'] ?? '');
                $pageAuthMark = (string)($meta['authMark'] ?? '');
                if ($pageAuthMark !== '') {
                    $pages[] = [
                        'title' => $title,
                        'authMark' => $pageAuthMark,
                        'routeName' => (string)($item['name'] ?? ''),
                        'path' => (string)($item['path'] ?? ''),
                    ];
                    $permissionMarks[] = $pageAuthMark;

                    foreach ((array)($meta['authList'] ?? []) as $auth) {
                        if (!is_array($auth)) {
                            continue;
                        }

                        $actionAuthMark = (string)($auth['authMark'] ?? '');
                        if ($actionAuthMark === '') {
                            continue;
                        }

                        $fullAuthMark = $pageAuthMark . '.' . $actionAuthMark;
                        $actions[] = [
                            'title' => trim($title . ' / ' . (string)($auth['title'] ?? '')),
                            'authMark' => $fullAuthMark,
                            'pageAuthMark' => $pageAuthMark,
                            'actionAuthMark' => $actionAuthMark,
                        ];
                        $permissionMarks[] = $fullAuthMark;
                    }
                }

                if (!empty($item['children']) && is_array($item['children'])) {
                    $collect($item['children']);
                }
            }
        };

        $collect($menus);

        return [
            'menus' => $menus,
            'pages' => $pages,
            'actions' => $actions,
            'permissions' => array_values(array_unique($permissionMarks)),
        ];
    }

    /** 将既有外贸业务权限目录与商户新增授权合并。 */
    private function sourcePermissionMenus(?array $permissions): array
    {
        $groups = [];
        $currentGroupKey = '';
        $groupIndex = 0;
        $pageIndex = 0;

        foreach ($this->sourcePermissionRows() as $row) {
            if ($row['type'] === 'section') {
                $groupIndex++;
                $currentGroupKey = 'source-group-' . $groupIndex;
                $groups[$currentGroupKey] = $this->sourceGroup($row['label'], $groupIndex);
                continue;
            }

            if ($row['type'] !== 'item') {
                continue;
            }

            if ($currentGroupKey === '') {
                $groupIndex++;
                $currentGroupKey = 'source-group-' . $groupIndex;
                $groups[$currentGroupKey] = $this->sourceGroup($row['module'], $groupIndex);
            }

            $page = $this->sourcePage($row, ++$pageIndex, $permissions);
            if ($page === null) {
                continue;
            }

            $groups[$currentGroupKey]['children'][] = $page;
        }

        $menus = array_values(array_filter($groups, static fn (array $group): bool => !empty($group['children'])));
        return $this->mergeConfiguredSaasPages($menus, $permissions);
    }

    /** 把配置中已有页面的动作合并到对应权限，补入新页面。 */
    private function mergeConfiguredSaasPages(array $sourceMenus, ?array $permissions): array
    {
        $existingPages = [];
        foreach ($sourceMenus as $groupIndex => $group) {
            foreach ((array)($group['children'] ?? []) as $pageIndex => $page) {
                $authMark = trim((string)($page['meta']['authMark'] ?? ''));
                if ($authMark !== '' && empty($page['meta']['isHide'])) {
                    $existingPages[$authMark] = [$groupIndex, $pageIndex];
                }
            }
        }

        foreach ($this->makeMenuList($permissions) as $configuredGroup) {
            $newPages = [];
            foreach ((array)($configuredGroup['children'] ?? []) as $page) {
                $authMark = trim((string)($page['meta']['authMark'] ?? ''));
                if ($authMark === '') {
                    continue;
                }
                if (isset($existingPages[$authMark])) {
                    [$groupIndex, $pageIndex] = $existingPages[$authMark];
                    $actions = array_merge(
                        (array)($sourceMenus[$groupIndex]['children'][$pageIndex]['meta']['authList'] ?? []),
                        (array)($page['meta']['authList'] ?? [])
                    );
                    $uniqueActions = [];
                    foreach ($actions as $action) {
                        $actionMark = trim((string)($action['authMark'] ?? ''));
                        if ($actionMark !== '' && !isset($uniqueActions[$actionMark])) {
                            $uniqueActions[$actionMark] = $action;
                        }
                    }
                    $sourceMenus[$groupIndex]['children'][$pageIndex]['meta']['authList'] = array_values($uniqueActions);
                    continue;
                }
                $existingPages[$authMark] = true;
                $newPages[] = $page;
            }
            if ($newPages === []) {
                continue;
            }

            $groupTitle = trim((string)($configuredGroup['meta']['title'] ?? ''));
            $groupIndex = null;
            foreach ($sourceMenus as $index => $sourceGroup) {
                if (trim((string)($sourceGroup['meta']['title'] ?? '')) === $groupTitle) {
                    $groupIndex = $index;
                    break;
                }
            }

            if ($groupIndex === null) {
                $configuredGroup['children'] = $newPages;
                $sourceMenus[] = $configuredGroup;
                continue;
            }

            $sourceMenus[$groupIndex]['children'] = array_merge(
                (array)($sourceMenus[$groupIndex]['children'] ?? []),
                $newPages
            );
        }

        return $sourceMenus;
    }

    /** 将业务模块名称转换成权限树分组节点。 */
    private function sourceGroup(string $title, int $index): array
    {
        $slug = $this->slugFromKey('source.group.' . $index);

        return [
            'id' => $index,
            'path' => 'waimao/permission-source/' . $slug,
            'name' => $this->routeName('waimao-permission-source-' . $slug),
            'component' => '/index/index',
            'meta' => [
                'title' => $title,
                'icon' => 'ri:folder-shield-2-line',
            ],
            'children' => [],
        ];
    }

    /** 构建源权限目录页面并标记可访问组件和动作。 */
    private function sourcePage(
        array $row,
        int $index,
        ?array $permissions
    ): ?array
    {
        $options = (array)($row['options'] ?? []);
        $pageCode = (string)($options[0]['code'] ?? '');
        if ($pageCode === '') {
            return null;
        }

        $pageAuthMark = $this->sourcePageAuthMark($pageCode);
        $authList = $this->sourceAuthList($pageAuthMark, $pageCode, $options, $permissions);
        if (!$this->sourcePageAllowed($pageAuthMark, $authList, $permissions)) {
            return null;
        }

        $path = $this->sourcePagePath($pageAuthMark, $pageCode);

        $meta = [
            'title' => (string)$row['label'],
            'authMark' => $pageAuthMark,
            'authList' => $authList,
            'sourcePermission' => true,
        ];
        return [
            'id' => $index,
            'path' => $path,
            'name' => $this->routeName('waimao-permission-' . str_replace('_', '-', $pageCode)),
            'component' => $this->sourcePageComponent($pageAuthMark, $pageCode),
            'meta' => $meta,
        ];
    }

    /** 按当前授权范围转换页面动作，保留目录定义的顺序。 */
    private function sourceAuthList(string $pageAuthMark, string $pageCode, array $options, ?array $permissions): array
    {
        $actions = [];
        $seen = [];
        foreach ($options as $option) {
            $code = (string)($option['code'] ?? '');
            if ($code === '' || $code === $pageCode) {
                continue;
            }

            $actionAuthMark = $this->sourceActionAuthMark($pageCode, $code);
            if ($actionAuthMark === '' || isset($seen[$actionAuthMark])) {
                continue;
            }
            $seen[$actionAuthMark] = true;

            $fullAuthMark = $pageAuthMark . '.' . $actionAuthMark;
            if (
                $permissions !== null
                && !in_array('*', $permissions, true)
                && !in_array($fullAuthMark, $permissions, true)
            ) {
                continue;
            }

            $actions[] = [
                'title' => (string)($option['label'] ?? $actionAuthMark),
                'authMark' => $actionAuthMark,
            ];
        }

        if (in_array($pageCode, ['yw_daicaigou', 'kc_dairuku'], true) && !isset($seen['create'])) {
            $fullAuthMark = $pageAuthMark . '.create';
            if (
                $permissions === null
                || in_array('*', $permissions, true)
                || in_array($fullAuthMark, $permissions, true)
            ) {
                $actions[] = [
                    'title' => '新增',
                    'authMark' => 'create',
                ];
            }
        }

        return $actions;
    }

    /** 判断页面本身或其动作是否在可见授权范围中。 */
    private function sourcePageAllowed(string $pageAuthMark, array $authList, ?array $permissions): bool
    {
        if ($permissions === null || in_array('*', $permissions, true)) {
            return true;
        }

        if (in_array($pageAuthMark, $permissions, true) || in_array($pageAuthMark . '.view', $permissions, true)) {
            return true;
        }

        foreach ($authList as $auth) {
            $actionAuthMark = (string)($auth['authMark'] ?? '');
            if ($actionAuthMark !== '' && in_array($pageAuthMark . '.' . $actionAuthMark, $permissions, true)) {
                return true;
            }
        }

        return false;
    }

    /** 把原始页面代码映射成现用的权限键。 */
    private function sourcePageAuthMark(string $pageCode): string
    {
        return self::SOURCE_PAGE_MARKS[$pageCode] ?? 'waimao.source.' . preg_replace('/[^a-zA-Z0-9_]+/', '_', $pageCode);
    }

    /** 从原业务动作标识推导当前权限动作键。 */
    private function sourceActionAuthMark(string $pageCode, string $actionCode): string
    {
        if (isset(self::SOURCE_DASHBOARD_ACTIONS[$actionCode])) {
            return self::SOURCE_DASHBOARD_ACTIONS[$actionCode];
        }

        $suffixMap = [
            '_list' => 'view',
            '_add' => 'create',
            '_edit' => 'update',
            '_del' => 'delete',
            '_daoru' => 'import',
            '_daochu' => 'export',
            '_detail' => 'detail',
            '_zhupeizhi' => 'main_column_config',
            '_congpeizhi' => 'sub_column_config',
            '_child' => 'data_scope_child',
            '_onlyme' => 'data_scope_self',
            '_fenpei_custom' => 'assign',
        ];

        foreach ($suffixMap as $suffix => $action) {
            if (str_ends_with($actionCode, $suffix)) {
                return $action;
            }
        }

        $action = preg_replace('/^' . preg_quote($pageCode, '/') . '_?/', '', $actionCode);
        $action = preg_replace('/[^a-zA-Z0-9_]+/', '_', (string)$action);
        return trim((string)$action, '_');
    }

    /** 为关联页解析已定义的访问路径。 */
    private function sourcePagePath(string $pageAuthMark, string $pageCode): string
    {
        if (isset(self::SOURCE_PAGE_ROUTES[$pageCode])) {
            return self::SOURCE_PAGE_ROUTES[$pageCode];
        }

        if (isset(self::PAGE_COMPONENTS[$pageAuthMark])) {
            return self::PAGE_COMPONENTS[$pageAuthMark];
        }

        return '/waimao/source-permissions/' . str_replace('_', '-', $pageCode);
    }

    /** 解析业务权限页关联的 Vue 组件。 */
    private function sourcePageComponent(string $pageAuthMark, string $pageCode): string
    {
        if (isset(self::PAGE_COMPONENTS[$pageAuthMark])) {
            return self::PAGE_COMPONENTS[$pageAuthMark];
        }

        return self::SOURCE_PAGE_COMPONENTS[$pageCode] ?? '/index/index';
    }

    /** 读取角色源码目录中的模块、页面及可勾选动作。 */
    private function sourcePermissionRows(): array
    {
        $raw = require base_path('app/merchant/service/system/legacy_role_permission_catalog.php');
        $rows = [];
        $currentModule = '控制台';
        foreach (preg_split('/\r?\n/', (string)($raw['rows'] ?? '')) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }

            [$type, $label, $pairs] = array_pad(explode('|', $line, 3), 3, '');
            $type = trim($type);
            $label = trim($label);
            if ($type === '' || $label === '') {
                continue;
            }

            if ($type === 'section') {
                $currentModule = $label;
            }

            $rows[] = [
                'type' => $type,
                'label' => $label,
                'module' => $type === 'section' ? $label : $currentModule,
                'options' => $this->parseSourceOptions($pairs),
            ];
        }

        return $rows;
    }

    /** 从目录行分离动作代码和显示名称。 */
    private function parseSourceOptions(string $pairs): array
    {
        $options = [];
        foreach (explode(';', $pairs) as $pair) {
            $pair = trim($pair);
            if ($pair === '' || !str_contains($pair, '=')) {
                continue;
            }

            [$code, $label] = array_pad(explode('=', $pair, 2), 2, '');
            $code = trim($code);
            $label = ltrim(trim($label), '|');
            if ($code === '' || $label === '') {
                continue;
            }

            $options[] = [
                'code' => $code,
                'label' => $label,
            ];
        }

        return $options;
    }

    /** 为显式配置的商户分组组装获授权页面。 */
    private function children(array $items, string $groupSlug, ?array $permissions): array
    {
        $children = [];
        foreach ($items as $index => $item) {
            if (!is_array($item)) {
                continue;
            }

            $title = trim((string)($item['title'] ?? ''));
            $key = trim((string)($item['key'] ?? ''));
            if ($title === '' || $key === '') {
                continue;
            }

            if (!$this->canViewPage($key, $permissions)) {
                continue;
            }

            $component = self::PAGE_COMPONENTS[$key] ?? null;
            if ($component === null) {
                throw new \RuntimeException('缺少菜单页面 Vue component 映射：' . $key);
            }

            $pageSlug = $this->pageSlug((string)($item['href'] ?? ''), $key);
            $authList = $this->authList($key, $permissions);
            $children[] = [
                'id' => ($index + 1) * 100,
                'path' => $pageSlug,
                'name' => $this->routeName('waimao-' . $groupSlug . '-' . $pageSlug),
                'component' => $component,
                'meta' => [
                    'title' => $title,
                    'icon' => 'ri:file-list-line',
                    'authMark' => $key,
                    'authList' => $authList,
                ],
            ];
        }

        return $children;
    }

    /** 判断页面授权或其下动作是否满足目录显示条件。 */
    private function canViewPage(string $pageAuthMark, ?array $permissions): bool
    {
        if ($permissions === null || in_array('*', $permissions, true)) {
            return true;
        }

        return in_array($pageAuthMark, $permissions, true)
            || in_array($pageAuthMark . '.view', $permissions, true);
    }

    /** 按当前权限集筛选页面可分配的动作。 */
    private function authList(string $pageAuthMark, ?array $permissions): array
    {
        $actions = array_map(static fn (string $action): array => [
            'title' => self::ACTION_TITLES[$action] ?? $action,
            'authMark' => $action,
        ], self::PAGE_ACTIONS[$pageAuthMark] ?? ['view']);

        if ($permissions === null || in_array('*', $permissions, true)) {
            return $actions;
        }

        return array_values(array_filter($actions, static function (array $action) use ($pageAuthMark, $permissions): bool {
            $mark = $pageAuthMark . '.' . (string)$action['authMark'];
            return in_array($mark, $permissions, true);
        }));
    }

    /** 取得目录项的后台访问子路径。 */
    private function pageSlug(string $href, string $key): string
    {
        if (isset(self::PAGE_SLUGS[$key])) {
            return self::PAGE_SLUGS[$key];
        }

        $path = trim($href);
        if ($path !== '') {
            $path = parse_url($path, PHP_URL_PATH) ?: $path;
            if (str_starts_with($path, '/waimao/')) {
                $segments = explode('/', trim($path, '/'));
                return (string)end($segments);
            }

            $path = trim($path, '/');
            if ($path !== '') {
                return str_replace(['_', '/'], '-', $path);
            }
        }

        return str_replace('.', '-', preg_replace('#^waimao\.page\.#', '', $key) ?: $key);
    }

    /** 将权限键中的分隔符转换为可用的路由子路径。 */
    private function slugFromKey(string $key): string
    {
        $segments = explode('.', $key);
        return (string)end($segments);
    }

    /** 把目录路径转换成 Vue 路由名称。 */
    private function routeName(string $value): string
    {
        $value = preg_replace('/[^a-zA-Z0-9]+/', ' ', $value) ?: $value;
        return str_replace(' ', '', ucwords(trim($value)));
    }
}
