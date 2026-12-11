# V3.0 逐页检查与回归记录

基于 V2.9 ZIP 实际源码增量调整。环境阻止 file:// 页面导航，实际 Chromium 通过载入每页 HTML、共享 CSS 和 JS 源码，以及模拟 localStorage 进行测试。不是实际 HTTP/iframe 联动验证。

## 全量页面入口检查

|终端|页面|文件|实际页面|首次渲染|横向溢出 px|
|---|---|---|---|---|---:|
|pc|经营工作台|`pages/pc/home.html`|dashboard|通过|0|
|pc|经销商管理|`pages/pc/customers.html`|customers|通过|0|
|pc|门店 / 渠道|`pages/pc/stores.html`|stores|通过|0|
|pc|客户跟进|`pages/pc/follow.html`|follow|通过|0|
|pc|商品中心|`pages/pc/products.html`|products|通过|0|
|pc|商品分类|`pages/pc/categories.html`|categories17|通过|0|
|pc|商品品牌|`pages/pc/brands.html`|brands17|通过|0|
|pc|规格模板|`pages/pc/spec-templates.html`|templates18|通过|0|
|pc|经销商价格|`pages/pc/dealer-prices.html`|prices|通过|0|
|pc|报价管理|`pages/pc/quotes.html`|quotes|通过|0|
|pc|报价单模板|`pages/pc/quote-templates.html`|quoteTemplates30|通过|0|
|pc|销售订单|`pages/pc/orders.html`|orders|通过|0|
|pc|售后管理|`pages/pc/after-sales.html`|afters|通过|0|
|pc|门店补货|`pages/pc/replenishment.html`|replenishments|通过|0|
|pc|库存管理|`pages/pc/inventory.html`|inventory|通过|0|
|pc|发货工作台|`pages/pc/fulfillment.html`|shipments|通过|0|
|pc|仓库管理|`pages/pc/warehouses.html`|warehouses|通过|0|
|pc|应收与账款|`pages/pc/receivables.html`|receivables|通过|0|
|pc|收款登记|`pages/pc/payments.html`|payments|通过|0|
|pc|门店应付|`pages/pc/payables.html`|payables|通过|0|
|pc|经营分析|`pages/pc/reports.html`|reports|通过|0|
|pc|员工管理|`pages/pc/employees.html`|employees|通过|0|
|pc|提成明细|`pages/pc/commissions.html`|commissions|通过|0|
|pc|月度薪酬统计|`pages/pc/salary.html`|salarySummary|通过|0|
|pc|员工账号|`pages/pc/accounts.html`|accounts|通过|0|
|pc|部门管理|`pages/pc/departments.html`|departments|通过|0|
|pc|角色权限|`pages/pc/roles.html`|permissions|通过|0|
|pc|数据权限|`pages/pc/data-permissions.html`|dataPermissions|通过|0|
|pc|客户来源|`pages/pc/customer-sources.html`|customerSources19|通过|0|
|pc|客户类型|`pages/pc/customer-types.html`|customerTypes19|通过|0|
|pc|客户等级|`pages/pc/customer-levels.html`|levels|通过|0|
|pc|结算方式|`pages/pc/settlement.html`|settlements19|通过|0|
|pc|业务配置|`pages/pc/settings.html`|settings|通过|0|
|pc|操作记录|`pages/pc/audit.html`|audit16|通过|0|
|pc|工作任务|`pages/pc/tasks.html`|tasks|通过|0|
|pc|订货优惠|`pages/pc/promotions.html`|promo18|通过|0|
|pc|经销商返利|`pages/pc/rebates.html`|rebate18|通过|0|
|pc|辅助录单|`pages/pc/assistant-order.html`|ai18|通过|0|
|pc|新增经销商|`pages/pc/customer-create.html`|customers|通过|0|
|pc|客户经营中心|`pages/pc/customer-detail.html`|customers|通过|0|
|pc|新增商品|`pages/pc/product-create.html`|products|通过|0|
|pc|编辑商品|`pages/pc/product-edit.html`|products|通过|0|
|pc|专属价格设置|`pages/pc/price-edit.html`|prices|通过|0|
|pc|新建报价|`pages/pc/quote-create.html`|quotes|通过|0|
|pc|新建订单|`pages/pc/order-create.html`|orders|通过|0|
|pc|订单详情|`pages/pc/order-detail.html`|orders|通过|0|
|pc|新增售后|`pages/pc/after-create.html`|afters|通过|0|
|platform|平台工作台|`pages/platform/home.html`|platformDashboard|通过|0|
|platform|商户 / 租户管理|`pages/platform/tenants.html`|platformTenants|通过|0|
|platform|套餐管理|`pages/platform/plans.html`|platformPlans|通过|0|
|platform|平台审计|`pages/platform/audit.html`|platformAudit|通过|0|
|dealer|采购首页|`pages/dealer/home.html`|dhome|通过|0|
|dealer|商品订货|`pages/dealer/catalog.html`|dgoods|通过|0|
|dealer|订货车|`pages/dealer/cart.html`|dcart|通过|0|
|dealer|我的订单|`pages/dealer/orders.html`|dorders|通过|0|
|dealer|我的|`pages/dealer/profile.html`|dme|通过|0|
|dealer|我的报价|`pages/dealer/quotes.html`|dquotes|通过|0|
|dealer|账款中心|`pages/dealer/bills.html`|dbills|通过|0|
|dealer|售后记录|`pages/dealer/after-sales.html`|dafter|通过|0|
|dealer|员工账号|`pages/dealer/members.html`|dmembers|通过|0|
|dealer|收货地址|`pages/dealer/addresses.html`|daddress|通过|0|
|dealer|采购统计|`pages/dealer/statistics.html`|dstat|通过|0|
|dealer|消息公告|`pages/dealer/notices.html`|dnotice|通过|0|
|dealer|业务账户|`pages/dealer/business-accounts.html`|dchannels20|通过|0|
|dealer|个人资料|`pages/dealer/personal-info.html`|dprofile20|通过|0|
|dealer|设置|`pages/dealer/settings.html`|dsettings20|通过|0|
|dealer|联系业务员|`pages/dealer/contact.html`|dhelp20|通过|0|
|dealer|订单详情|`pages/dealer/order-detail.html`|dorders|通过|0|
|dealer|新增收货地址|`pages/dealer/address-create.html`|daddress|通过|0|
|dealer|新增子账号|`pages/dealer/member-create.html`|dmembers|通过|0|
|staff|销售工作台|`pages/staff/home.html`|shome|通过|0|
|staff|管理员工作台|`pages/staff/admin-home.html`|shome|通过|0|
|staff|仓库工作台|`pages/staff/warehouse-home.html`|shome|通过|0|
|staff|财务工作台|`pages/staff/finance-home.html`|shome|通过|0|
|staff|我的经销商|`pages/staff/customers.html`|scustomers|通过|0|
|staff|销售订单|`pages/staff/orders.html`|sorders|通过|0|
|staff|我的|`pages/staff/profile.html`|sme|通过|0|
|staff|我的业绩|`pages/staff/performance.html`|sperformance|通过|0|
|staff|我的提成|`pages/staff/commissions.html`|scommissions|通过|0|
|staff|我的收入|`pages/staff/income.html`|ssalary|通过|0|
|staff|报价记录|`pages/staff/quotes.html`|squotes|通过|0|
|staff|客户跟进|`pages/staff/follow.html`|sfollow|通过|0|
|staff|工作任务|`pages/staff/tasks.html`|stasks|通过|0|
|staff|发货工作台|`pages/staff/fulfillment.html`|sship17|通过|0|
|staff|收款登记|`pages/staff/payments.html`|spayments17|通过|0|
|staff|应收账款|`pages/staff/receivables.html`|sbills17|通过|0|
|staff|售后管理|`pages/staff/after-sales.html`|safter17|通过|0|
|staff|门店补货|`pages/staff/replenishment.html`|sreplen|通过|0|
|staff|个人资料|`pages/staff/personal-info.html`|sprofile20|通过|0|
|staff|我的权限|`pages/staff/access.html`|saccess20|通过|0|
|staff|设置|`pages/staff/settings.html`|ssettings20|通过|0|
|staff|移动代客下单|`pages/staff/order-create.html`|screate18|通过|0|
|staff|新增经销商|`pages/staff/customer-create.html`|scustomers|通过|0|
|staff|移动新建报价|`pages/staff/quote-create.html`|squotes|通过|0|
|staff|客户经营中心|`pages/staff/customer-detail.html`|scustomers|通过|0|
|staff|订单详情|`pages/staff/order-detail.html`|sorders|通过|0|
|dealer|经销商我的 · 经营摘要型|`.superdesign/design_iterations/dealer_profile_1.html`|dme|通过|0|
|dealer|经销商我的 · 身份优先型|`.superdesign/design_iterations/dealer_profile_2.html`|dme|通过|0|
|dealer|经销商我的 · 紧凑服务型|`.superdesign/design_iterations/dealer_profile_3.html`|dme|通过|0|
|staff|员工我的 · 经营摘要型|`.superdesign/design_iterations/staff_profile_1.html`|sme|通过|0|
|staff|员工我的 · 身份优先型|`.superdesign/design_iterations/staff_profile_2.html`|sme|通过|0|
|staff|员工我的 · 紧凑服务型|`.superdesign/design_iterations/staff_profile_3.html`|sme|通过|0|
|dealer|商品详情|`pages/dealer/product-detail.html`|dgoods|通过|0|
|dealer|报价详情|`pages/dealer/quote-detail.html`|dquotes|通过|0|
|staff|报价详情|`pages/staff/quote-detail.html`|squotes|通过|0|
|staff|售后详情|`pages/staff/after-detail.html`|safter17|通过|0|
|dealer|售后详情|`pages/dealer/after-detail.html`|dafter|通过|0|
|dealer-pc|PC 采购首页|`pages/dealer-pc/home.html`|dhome|通过|0|
|dealer-pc|PC 商品订货|`pages/dealer-pc/catalog.html`|dgoods|通过|0|
|dealer-pc|PC 订货车|`pages/dealer-pc/cart.html`|dcart|通过|0|
|dealer-pc|PC 我的订单|`pages/dealer-pc/orders.html`|dorders|通过|0|
|dealer-pc|PC 我的|`pages/dealer-pc/profile.html`|dme|通过|0|
|dealer-pc|PC 我的报价|`pages/dealer-pc/quotes.html`|dquotes|通过|0|
|dealer-pc|PC 账款中心|`pages/dealer-pc/bills.html`|dbills|通过|0|
|dealer-pc|PC 售后记录|`pages/dealer-pc/after-sales.html`|dafter|通过|0|
|dealer-pc|PC 员工账号|`pages/dealer-pc/members.html`|dmembers|通过|0|
|dealer-pc|PC 收货地址|`pages/dealer-pc/addresses.html`|daddress|通过|0|
|dealer-pc|PC 采购统计|`pages/dealer-pc/statistics.html`|dstat|通过|0|
|dealer-pc|PC 消息公告|`pages/dealer-pc/notices.html`|dnotice|通过|0|
|dealer-pc|PC 个人资料|`pages/dealer-pc/personal-info.html`|dprofile20|通过|0|
|dealer-pc|PC 设置|`pages/dealer-pc/settings.html`|dsettings20|通过|0|
|dealer-pc|PC 联系业务员|`pages/dealer-pc/contact.html`|dhelp20|通过|0|
|dealer-pc|PC 订单详情|`pages/dealer-pc/order-detail.html`|dorders|通过|0|
|dealer-pc|PC 新增收货地址|`pages/dealer-pc/address-create.html`|daddress|通过|0|
|dealer-pc|PC 新增子账号|`pages/dealer-pc/member-create.html`|dmembers|通过|0|
|dealer-pc|PC 经销商我的 · 经营摘要型|`pages/dealer-pc/dealer_profile_1.html`|dme|通过|0|
|dealer-pc|PC 经销商我的 · 身份优先型|`pages/dealer-pc/dealer_profile_2.html`|dme|通过|0|
|dealer-pc|PC 经销商我的 · 紧凑服务型|`pages/dealer-pc/dealer_profile_3.html`|dme|通过|0|
|dealer-pc|PC 商品详情|`pages/dealer-pc/product-detail.html`|dgoods|通过|0|
|dealer-pc|PC 报价详情|`pages/dealer-pc/quote-detail.html`|dquotes|通过|0|
|dealer-pc|PC 售后详情|`pages/dealer-pc/after-detail.html`|dafter|通过|0|

## 实际交互回归（模拟本地存储）

- 新建报价模板、保存、设为默认、自定义企业抬头与邮件主题自动替换。
- 邮件预览、返回编辑保留邮箱，生成含 PDF 与 XLSX 的 EML；用 Python email 解析主题和附件，使用 openpyxl 读取 Excel 抬头及内嵌图片（1 张）。PDF 文件头为 %PDF-1.4；未对 PDF 逐页内容做视觉核对。
- 业务配置关闭售后后，九个相关入口页面检查无新增售后按钮；售后申请函数被禁用。开启恢复入口的逻辑已实现；尚未覆盖所有历史售后处理状态。
- 经销商 PC 商品卡片按箱、托分别加购、进入订货车；注入同一模拟存储后 H5 订货车显示两条明细。
- 个人中心低对比文字及旧橙绿图标修正后截图检查。
- 全量 131 个入口无脚本异常、393px 移动主内容区与 1440px 桌面 body 未发现横向溢出；员工开单入口自动切换到 screate18 为预期。最后调整业务配置静态文案后进行了 JS 语法检查。

## 审查发现及后续边界

|发现|本轮处理|未完成|
|---|---|---|
|PC 经销商侧栏与表格目录不适合采购|顶部导航、账户下拉、商品卡片、订单卡片、常购入口|低频账户及服务页仍复用旧业务布局|
|报价缺少邮件与模板|模板管理、收件邮箱、预览、PDF/XLSX 草稿与记录|真实 SMTP/邮件 API、日志分页、完整可视化版式编辑|
|售后为强制业务|租户开关、UI 与提交拦截|服务端事务、所有历史处理状态回归、配置审计|
|图标旧色与浅卡文字冲突|统一普通图标色与描边、修正收入文字|所有主题/状态及无障碍仍需逐项检查|
|业务配置说明落后|更新仓库确认、收款、提成、币种描述|生产级库存和财务边界仍需验收|
|大数据及旧业务流程|保留现有分页、共享业务引擎|真实服务端分页、跨端同步、全量业务回归、权限攻防与实机测试|

本次审查不等于每个页面的所有按钮均已手动验证。无真实邮件发送，未接 Webman。测试数据不写入初始项目。
