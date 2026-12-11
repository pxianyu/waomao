## 产品文档
`../PRD-waimao-erp.md` - 外贸 ERP 产品需求文档
`prd/260609-waimao-erp-source-parity-prd.md` - 外贸 ERP 源站功能对齐 PRD，当前 62 页功能、数据、状态与验收标准的主文档

## 后端文档
`../DEVDOC-webman-waimao-erp.md` - Webman 后端开发文档

## 已完成任务文档
`workflow/done/260409-admin-page-parity-r6.md` - round6 后台 63 页逐页逐按钮逐弹窗持续对齐任务
`workflow/done/260303-page-by-page-parity.md` - 全页面逐一对齐原版（表单/列表/操作）
`workflow/done/260304-round4-gap-closure.md` - round4 剩余差异收敛，后续已由总任务覆盖完成
`workflow/done/260308-sequential-parity-fix.md` - 顺序完成 9 个后台模块的真实点击对齐与提交归档
`workflow/done/260310-customer-plugin-migration.md` - 客户管理模块插件化迁移、点击回归与提交归档
`workflow/done/260310-product-plugin-migration.md` - 产品管理模块插件化迁移与逐页点击回归
`workflow/done/260310-workbench-plugin-migration.md` - 工作台模块插件化迁移与逐页点击回归
`workflow/done/260311-admin-click-parity-plugin-refactor.md` - 后台菜单点击审计与 CRM 插件化收敛
`workflow/done/260314-full-admin-plugin-refactor.md` - 全后台菜单插件化收口、逐页对比与验证总任务
`workflow/done/260316-procurement-order-plugin-migration.md` - 采购订单子页面逐项迁入 waimao_crm 插件，并按页面提交
`workflow/done/260316-system-management-plugin-migration.md` - 系统管理 4 页逐页迁入 waimao_crm 插件，并按页面提交
`workflow/done/260316-admin-reset-plugin-restructure.md` - 清空业务数据并恢复最小种子态，重整插件结构后重新从第一个菜单开始逐页回归与文档输出
`workflow/done/260318-legacy-compat-cleanup.md` - 清理 waimao_crm 插件内 legacy 兼容层，完成 hints / registry / action bridge 三刀收口

## 当前任务文档
workflow/261211-webman-harness.md - Webman Harness P0～P5 进度、验收证据和阶段阻塞。
workflow/261129-dealer-order-implementation.md - 按经销商订货 PRD 分阶段实施，记录调用链、阶段边界、代码变更和验证证据。
workflow/261205-v37-page-audit.md - V3.7 原型 152 个入口的逐页清单、当前落点和浏览器验收证据。
workflow/260831-comprehensive-automation-expansion.md - 2026-08-31 深化自动化：把 494 条运行时路由、权限策略、身份边界、租户/RBAC、核心业务状态与异常路径纳入可定位的 PHPUnit/HTTP/E2E 标准套件。
workflow/260823-webman-vue-automation-and-legacy-html-cleanup.md - 2026-08-23/24 Webman + Vue 唯一业务前端收口：旧 HTML/Admin、空迁移壳、死兼容代码和 5 个 Vue 透传页删除，90 路由、174/174 弹层声明及外贸业务联动闭环。
evidence/260823-webman-vue-automation-browser-regression.md - 2026-08-23/24 自动化与真实浏览器证据：49/910 后端全套、全仓 lint/build、6 个公开/异常状态、83 商户叶子页、8 个弹层分片、非零采购成本利润与清理结果。
reference/260718-wmerp-source-page-button-dialog-atlas.md - 2026-07-18 源站页面、按钮、弹窗与业务逻辑全量图谱：真实浏览器覆盖 14 分组、62 个菜单页和 1 个非菜单系统介绍页，逐页记录筛选、列、表单、关联页、当前 Vue 承接、已知差异、源站缺陷和后续对比顺序。
evidence/260718-a01-dashboard-source-parity-browser-regression.md - A-01 控制台源站逐项对齐证据：六项统计口径、卡片跳转、日期快捷范围、月历与日程增改删真实浏览器闭环，测试数据已清理。
evidence/260718-a02-work-task-source-parity-browser-regression.md - A-02 工作任务源站逐项对齐证据：三条件查询、完整列、添加/跟进分离、分配任务、批量删除、排序及真实浏览器写入清理闭环。
evidence/260718-a03-notes-source-parity-browser-regression.md - A-03 常用笔记源站逐项对齐证据：卡片、富文本新建、公开/私有、只读查看、归属删除和五条公开模板基线，临时数据已清理。
evidence/260718-a04-customer-list-source-contract.md - A-04 客户列表源站字段级合同：覆盖基础/高级搜索、列、快捷编辑、详情四页签、联系人、跟踪提醒、报价/订单预填、导入导出、批量动作和列配置；2026-07-19 已完成实施与浏览器回归。
evidence/260718-a04-customer-list-source-parity-browser-regression.md - A-04 客户列表完成证据：源站合同、当前调用链、差异修复、真实浏览器 CRUD/高级搜索/详情/跟踪提醒/报价订单预填/批量动作/导入导出/列配置/公海往返、编号保持缺陷修复及测试数据清理。
evidence/260719-a05-public-pool-source-contract.md - A-05 客户公海 fresh 源站合同与当前差异：筛选、列、排序、单条/批量领取、原负责人保留、租户边界、调用链和浏览器验收顺序。
evidence/260719-a05-public-pool-source-parity-browser-regression.md - A-05 客户公海完成证据：页面精简、原负责人保留、组合筛选、详情/备注、单条/批量领取、审计更新、网络/控制台和临时数据清理。
evidence/260719-a06-duplicate-check-source-contract.md - A-06 客户查重 fresh 源站合同：五字段、查询/重置、精确提示、空值、未命中和模糊开关实际行为。
evidence/260719-a06-duplicate-check-source-parity-browser-regression.md - A-06 客户查重完成证据：源站式提示与重置、严格/模糊查询、数据范围旁路修复、管理员/仅本人浏览器对照和临时用户角色清理。
evidence/260719-a07-customer-source-source-contract.md - A-07 客户来源 fresh 源站合同：7 条基线、10 条分页、查询/重置、六列排序、添加/编辑表单、选择式删除和引用规则。
evidence/260719-a07-customer-source-source-parity-browser-regression.md - A-07 客户来源完成证据：远程排序优先级修复、空值校验、增改、批量删除、客户引用保护、消费下拉回读和临时数据清理。
evidence/260719-a08-follow-progress-source-contract.md - A-08 跟进进度 fresh 源站合同：7 阶段、顺序/颜色、8 列排序、查询/重置、添加编辑表单、选择删除和客户消费关系。
evidence/260719-a08-follow-progress-source-parity-browser-regression.md - A-08 跟进进度完成证据：8 列远程排序、字段校验、颜色录入、增改回读、客户引用保护、批量清理和客户下拉回读。
evidence/260719-a09-follow-method-source-contract.md - A-09 跟踪方式 fresh 源站合同：6 条基线、结果计数、查询/重置、刷新、六列排序、添加编辑表单和跟进记录引用。
evidence/260719-a09-follow-method-source-parity-browser-regression.md - A-09 跟踪方式完成证据：刷新入口、六列远程排序、字段校验、增改、令牌刷新重放、引用保护、批量清理和消费下拉回读。
evidence/260719-a10-country-source-contract.md - A-10 国家设置 fresh 源站合同：异步加载后 232 项、查询/重置、六列排序、五字段表单、稳定国家编码、客户消费和引用保护。
evidence/260719-a10-country-source-parity-browser-regression.md - A-10 国家设置完成证据：字段与排序对齐、增改删、引用保护、迁移同名冲突修复、基线恢复及客户下拉 232 项回读。
evidence/260719-a11-product-list-source-contract.md - A-11 产品列表 fresh 源站完整契约、CodeGraph 调用链和最终差异矩阵。
evidence/260719-a11-product-list-source-parity-browser-regression.md - A-11 产品列表完成证据：表单、带图导入、批量内容、字段配置、全部导出、极速报价、产品供应商 CRUD/批量导入、平台数据库更新、临时数据清理和 fresh 控制台。
evidence/260719-a12-supplier-source-contract.md - A-12 供应商管理 fresh 源站完整契约：5 条主档、4 类类型、23 字段配置、导入与三类导出、11 条产品汇总以及单供应商产品关系的选择/创建/编辑/删除入口；首轮差异已修复并完成真实浏览器回归。
evidence/260719-a12-supplier-current-browser-regression.md - A-12 供应商管理当前系统真实浏览器回归：主档 CRUD、查询/导出、导入预览与导入、字段配置、供应商产品关系选择/编辑/删除、创建产品自动关联及清理结果。
evidence/260719-a13-competitor-source-contract.md - A-13 同行管理源站完整功能契约：按钮、筛选、列、字段配置、增改删、导入导出、单行/全局产品汇总和弹窗文案。
evidence/260719-a13-competitor-current-browser-regression.md - A-13 同行管理当前系统真实浏览器回归：页面字段、四条件筛选、字段配置、新增编辑删除、导入导出、单行/全局汇总、批量动作和临时数据清理。
evidence/260719-a14-product-catalog-source-contract.md - A-14 产品目录源站完整功能契约：筛选、列、帮助、新增/编辑、目录产品选择、预览、PDF 生成下载和删除规则。
evidence/260719-a14-product-catalog-current-browser-regression.md - A-14 产品目录真实浏览器回归：筛选、帮助、目录 CRUD、产品关系、预览、PDF 生成下载、删除确认和清理结果。
evidence/260719-a15-product-unit-source-contract.md - A-15 单位源站字段、按钮、表单、引用删除规则、调用链和已知软删除唯一键差异。
evidence/260719-a15-product-unit-current-browser-regression.md - A-15 单位真实浏览器回归：基线、筛选、表单校验、顶部/行 CRUD、删除确认、引用保护和基线恢复。
evidence/260719-a16-quotation-source-contract.md - A-16 报价单源站字段、按钮、表单、金额公式、返单/转销售关联和调用链契约。
evidence/260719-a16-quotation-current-browser-regression.md - A-16 报价单真实浏览器回归：新增产品明细、费用折扣计算、编辑、返单、转销售订单、删除清理及顶部入口补齐。
evidence/260719-a16-quotation-current-browser.png - A-16 当前报价单页面基线截图。
evidence/260719-a17-sample-source-contract.md - A-17 寄样管理源站完整功能契约：状态、筛选、列、主单/收件/费用/产品表单、模板导出和转销售订单规则。
evidence/260719-a17-sample-current-browser-regression.md - A-17 寄样管理真实浏览器回归：CRUD、状态联动、服务商回显修复、寄样转销售预填、8 模板及实际下载、顶部操作和基线清理。
evidence/260719-a17-sample-current-browser.png - A-17 当前寄样管理页面基线截图。
evidence/260719-source-a18-sales-list-fresh-snapshot.md - A-18 源站销售订单 fresh 契约：8 个状态页签、顶部/更多/采购菜单、高级搜索、完整列、表单和 XS202414 关联入口。
evidence/260719-a18-sales-current-browser-regression.md - A-18 销售订单真实浏览器回归：8 状态计数、历史产品回显修复、CRUD 确认层、采购/收付款/出运/出库/利润/跟踪/备注/导出及当前/选中/全部导出。
evidence/260719-a18-sales-current-browser.png - A-18 当前销售订单页面基线截图。
evidence/260719-a19-pending-source-contract.md - A-19 源站待采购订单列表、筛选、单一采购、批量采购、配置弹窗和数量业务规则契约。
evidence/260719-a19-pending-current-browser-regression.md - A-19 当前待采购真实浏览器回归：筛选计数、单一/批量采购明细、默认供应商和 SQL 优先级缺陷修复。
reference/260716-wmerp-source-functional-baseline.md - 2026-07-16 源站真实浏览器功能基线：14 个分组、61 个源站子页、62 个入口，逐页记录按钮、字段、状态、弹窗入口和当前 Vue 路由映射。
evidence/260716-source-vue-parity-matrix.md - 2026-07-16 源站 62 入口与当前 Vue SaaS 的逐页差异矩阵；记录静态 64 页、实时 82 个叶子菜单、共享承接页、新增功能、旧 href 漂移和后续回归顺序。
evidence/260716-sales-recycle-browser-regression.md - 2026-07-16 销售订单回收站专项真实浏览器回归：无下游依赖订单的保存、删除、恢复、列表回读、最小修复和依赖规则边界。
evidence/260716-package-limit-browser-regression.md - 2026-07-16 套餐权限收紧专项真实浏览器回归：tenant26 套餐切换、商户菜单收紧、直达路由拒绝、返回平台和套餐恢复。
evidence/260716-customer-crud-browser-regression.md - 2026-07-16 客户 CRUD 专项真实浏览器回归：新增、编辑、关键词查询、软删除、客户回收站回读和数据范围调用链。
evidence/260716-product-crud-browser-regression.md - 2026-07-16 产品主档 CRUD 专项真实浏览器回归：新增、编辑、关键词查询、软删除、产品回收站字段回读及分类/单位数据条件。
evidence/260716-product-unit-crud-browser-regression.md - 2026-07-16 产品单位 CRUD 专项真实浏览器回归：新增、编辑、精确查询、软删除、租户范围和产品引用删除边界。
evidence/260716-product-quotation-selector-browser-regression.md - 2026-07-16 产品单位与报价选择器专项真实浏览器回归：单位关联、客户选择、产品选择、报价明细回读和反向清理。
evidence/260716-product-category-browser-regression.md - 2026-07-16 产品分类专项真实浏览器回归：备注丢失根因、最小修复、分类列表/编辑回读、产品分类选择器引用和反向清理。
evidence/260717-supplier-product-relation-browser-regression.md - 2026-07-17 供应商主档与产品关系专项真实浏览器回归：供应商 CRUD、产品汇总、关系新增/编辑/删除、租户调用链和反向清理。
evidence/260717-quotation-crud-and-sales-prefill-browser-regression.md - 2026-07-17 报价单专项真实浏览器回归：报价新增/编辑、金额重算、销售订单预填、取消保存、报价与临时产品 UI 清理，以及数量控件 invalid 语义判定。
evidence/260717-sales-order-recycle-and-procurement-browser-regression.md - 2026-07-17 销售与采购阶段真实浏览器回归：报价转销售保存、销售列表/编辑、删除与回收站恢复、供应商创建、销售转采购及当前保留数据恢复点。
evidence/260717-procurement-inbound-stock-browser-regression.md - 2026-07-17 采购入库与库存阶段真实浏览器回归：仓库前置条件、采购入库、入库单/明细、库存聚合、库存流水、待入库清零及当前保留数据恢复点。
evidence/260717-shipping-outbound-stock-browser-regression.md - 2026-07-17 销售出运与出库阶段真实浏览器回归：待出运、出运单保存/状态、待出库、销售出库、库存扣减、库存双向流水和销售状态回读。
evidence/260717-inventory-pending-outbound-source-parity-browser-regression.md - 2026-07-17 待出库源站对照与真实浏览器回归：三项筛选、完整产品表单、仓库库存联动、部分出库、出库单详情/删除和待出库/库存恢复；日期单项保持 DATE-OPEN。
evidence/260717-inventory-out-orders-source-parity-browser-regression.md - 2026-07-17 出库单源站对照与真实浏览器回归：五项筛选、零库存产品选择、其他出库、负库存语义、详情/全局明细、认证刷新重试、删除和库存回滚。
evidence/260717-finance-payable-receivable-profit-browser-regression.md - 2026-07-17 财务阶段真实浏览器回归与最小修复：销售转采购缺失应付根因、统一采购应付同步、历史缺失补齐、采购付款/删除、销售收款/删除和利润回读。
evidence/260717-purchase-amount-consistency-and-inventory-rebuild-browser-regression.md - 2026-07-17 采购金额一致性缺陷与闭环修复：一键采购错误复制销售价的根因、共享采购价格规则、旧入出库 UI 回滚、新入出库重建、应付 72、预计利润 48 和当前恢复点。
evidence/260717-report-statistics-and-export-browser-regression.md - 2026-07-17 五类统计与导出真实浏览器回归：采购/报价/销售/出运/员工业绩筛选，任务 156-160，下载 CSV 回读，以及销售状态/收款字段合同最小修复。
evidence/260717-saas-menu-export-task-center-browser-regression.md - 2026-07-17 SaaS 新增菜单承接与任务中心回归：源站目录和 config 菜单按 authMark 合并、权限目录 431→435、正式版套餐 UI 授权、重新进入商户、全局任务中心与下载。
evidence/260717-source-association-menu-visibility-browser-regression.md - 2026-07-17 source 关联权限页菜单可见性回归：83 个动态路由叶子中 19 个关联页隐藏、64 个业务页可见，权限目录保留；管理员父页入口和低权限直达拒绝均通过真实浏览器验证。
evidence/260717-recycle-derived-data-and-final-cleanup-browser-regression.md - 2026-07-17 回收站派生数据和最终清理回归：正式版套餐 435→439、采购/销售删除恢复与应付应收重建、彻底删除、利润快照清理，以及报价/产品/客户剩余清理边界。
evidence/260717-finance-quotation-details-source-parity-browser-regression.md - S-38 报价明细源站/当前对照、11 个筛选项、41 个业务列、分页、选中/全部导出及真实下载回归证据。
evidence/260717-finance-sales-details-source-parity-browser-regression.md - S-39 销售明细源站/当前对照、订单状态下拉、11 个筛选项、43 个业务列、筛选和选中/全部导出真实下载回归证据。
evidence/260717-package-action-403-browser-regression.md - 2026-07-17 套餐动作权限真实浏览器回归：产品回收站 hard_delete 439→438、旧页面真实请求 403、重新进入商户后按钮隐藏，以及恢复 439 后按钮回归。
evidence/260717-tenant25-26-readonly-isolation-browser-regression.md - 2026-07-17 tenant 25/26 双租户只读隔离回归：客户列表与产品回收站双向自有标识可见、对方标识 0 条，最终返回 tenant 26。
evidence/260717-platform-merchant-identity-routing-browser-regression.md - 2026-07-17 平台/商户身份路由隔离回归：错误身份直达被守卫退回允许页，多标签平台与商户请求各用独立内存 session，无 token 串线；后端错误 token 403 为正常 UI 不可达防线。
evidence/260717-customer-data-scope-browser-regression.md - 2026-07-17 客户数据范围 fresh 回归：tenant 25 SELF、DEPT_AND_CHILD、ALL 列表与动作权限通过；一次性密码已轮换。
evidence/260717-customer-dept-data-scope-browser-regression.md - 2026-07-17 客户 DEPT 数据范围专项真实浏览器回归：父部门拒绝子部门客户、同部门允许，记录权限树真实请求体陷阱，并完成角色、权限、部门和密码恢复。
evidence/260717-customer-data-scope-export-fix-browser-regression.md - 2026-07-17 客户数据范围导出缺陷与修复：导出漏传客户列表页面标记导致空 CSV，最小修复后三种低范围导出仅含授权客户，管理员 ALL 控制组含两条客户。
evidence/260717-customer-associated-data-scope-idor-fix-browser-regression.md - 2026-07-17 客户关联数据范围 IDOR 收敛：联系人、跟进、提醒和批量动作统一复用客户可访问性断言，授权弹窗浏览器回归通过，隐藏客户 UI 不可达边界明确。
evidence/260717-customer-follow-record-source-parity-fix-browser-regression.md - 2026-07-17 客户跟踪记录源站对照修复：纠正 source 路由错误共享客户列表，新增独立列表/编辑/删除/全部与选中导出；管理员和 DEPT_AND_CHILD 真实浏览器回归通过并完成恢复。
evidence/260717-order-follow-record-source-parity-fix-browser-regression.md - 2026-07-17 销售/采购订单跟踪记录源站对照修复：纠正 source 路由错误共享订单列表，新增共享全局查询/编辑/删除/审计页和采购行级创建抽屉；两条真实浏览器写闭环通过并恢复原始数据。
evidence/260717-sales-order-payment-source-parity-fix-browser-regression.md - 2026-07-17 销售订单付款源站对照修复：采购成本项改为关联采购订单，采购成本总金额与一般付款同步解耦；`XS202414/CG20249` 浏览器回读及付款增改删、金额保存恢复闭环通过。
evidence/260722-section6-sales-payment-purchase-detail-browser-regression.md - 2026-07-22 第 6 节关联页续跑：销售付款 `CG20249`“查看”从误开的编辑表单修复为只读采购详情，摘要、5 行产品、采购价/数量/金额、包装物流字段经源站与当前可见浏览器逐项回归。
evidence/260722-section6-purchase-follow-records-browser-regression.md - 2026-07-22 第 6 节采购全局跟踪记录：补齐 `CG20214` 四条历史基线，逐行日期、内容、审计时间、同日顺序、筛选、编辑弹窗和播种幂等经双端可见浏览器与双跑回归。
evidence/260722-section6-procurement-payment-parent-browser-regression.md - 2026-07-22 第 6 节采购付款父页：`CG20212` 汇总、唯一付款、审计字段和新增/编辑默认值逐项可见浏览器对照。
evidence/260722-section6-procurement-inbound-parent-browser-regression.md - 2026-07-22 第 6 节采购入库父页：修复 `CG20214/RK20247` 错误产品明细、已收状态和多余生成入口，完成幂等及同页可见浏览器回归。
workflow/260722-section6-association-continuation.md - A01-A62 后的非菜单关联页续跑状态、调用链、决策、已修复项与下一步保存点。
evidence/260717-sales-order-receipt-source-parity-fix-browser-regression.md - 2026-07-17 销售订单收款/退税源站对照修复：客户收款、手工状态、独立退税金额与关联采购单拆分；`XS202412` 历史金额对照及 `XS202414` 增改删、状态、退税保存恢复均通过真实浏览器。
evidence/260717-sales-order-purchase-source-parity-fix-browser-regression.md - 2026-07-17 销售订单采购源站对照修复：记录父单关联、单一/按产品供应商批量采购合同，复用现有采购详细表单新增入口，并修复零数量、空供应商和 KeepAlive 重入；`XS202414/CG20249` 真实浏览器回归通过，流程与快照差异显式保留。
evidence/260717-sales-order-shipping-source-parity-fix-browser-regression.md - 2026-07-17 销售订单出运信息源站对照修复：补齐父单行入口/API/source 权限并复用既有出运读取链，修复状态乱码和图片对象渲染；源站空/正向样本与当前 `XS202414/XS20248` 真实浏览器回归通过，种子数据差异显式保留。
evidence/260717-sales-order-outbound-source-parity-fix-browser-regression.md - 2026-07-17 销售订单出库信息源站对照修复：源站三个样本确认出运/出库独立，补齐只读父单入口/API/source 权限并复用 tenant 出库查询；`XS202414` 空态真实浏览器通过，历史正向链已清理和 fresh 正向缺口显式保留。
evidence/260717-sales-order-profit-source-permission-and-browser-regression.md - 2026-07-17 销售订单利润入口回归：源站列表无利润入口且直接路由权限不足；当前销售行复用全局订单利润页并支持 `salesNo` 路由筛选，`XS202414/XS202412` 金额、详情和 KeepAlive 切单通过真实浏览器。
evidence/260717-procurement-payment-source-parity-fix-browser-regression.md - 2026-07-17 采购订单付款源站对照修复：确认父单关联语义，补齐 source 动作权限、账户/审计/凭证字段、剩余余额和 multipart 上传链；`CG20212/CG20249` 读取及表单真实浏览器通过，原实际上传缺口已由 260718 后续证据关闭。
evidence/260718-procurement-payment-voucher-browser-regression.md - 2026-07-18 采购付款凭证真实浏览器闭环：`CG20249` 真实 file chooser 上传 PNG、新增 1 元、编辑与凭证 200 回读、采购/财务跨页一致性、页面删除、71500 基线恢复和资源 404 清理；采购/销售财务凭证统一复用 `FinanceVoucherStorage`。
evidence/260717-procurement-inbound-source-parity-fix-browser-regression.md - 2026-07-17 采购订单入库信息源站对照修复：接入既有父单入库单/产品读取，补 source view/create、来源单号和事实状态；`CG20249` 空态、`CG20248/RK20246` 正向历史及生成表单取消通过真实浏览器。
evidence/260717-shipping-pending-source-parity-fix-browser-regression.md - 2026-07-17 顶层待出运订单源站对照修复：10 条历史样本逐行一致；修复 tenant-scoped 出口公司资料、产品包装字段可见性和服务商空值显示，`XS202414` 表单真实浏览器只读回归通过。
evidence/260717-shipping-orders-source-parity-permission-fix-browser-regression.md - 2026-07-17 顶层出运单源站对照与权限修复：6 条历史样本、产品/看板/8 模板一致；补齐出运导出目录，正式版套餐 439 -> 440，重新进入商户后导出入口真实浏览器回归通过。
evidence/260718-shipping-orders-merge-export-browser-regression.md - 2026-07-18 出运单合并导出真实浏览器回归：真实点击 `CY20246` 虚拟表格 checkbox，按钮启用，`ids=11&mode=merge` GET 200，8 个模板回读，关闭和取消选择恢复；无脚本、下载或业务写入。
evidence/260718-shipping-order-write-and-association-metrics-browser-regression.md - 2026-07-18 出运真实提交与删除恢复：`XS202414` 出运数量 1 创建、编辑、待出运/销售关联跨页回读和逆向清理；修复关联页误用整单包装汇总，`60/840/900/7.5` 回归为 `1/14/15/0.125`。
evidence/260717-inventory-stock-source-parity-browser-regression.md - 2026-07-17 库存查询源站对照与最小修复：15 条/7470、入库 15、出库 0 一致；补齐盘点模板和全局明细，库存/盘点 CSV 真实浏览器下载回读通过。
evidence/260717-inventory-audit-source-parity-browser-regression.md - 2026-07-17 库存盘点源站对照与最小修复：补齐仓库/日期/备注筛选及二阶段导入规则；两次可清理盘点写闭环、详情、正负筛选和最终 0 条通过真实浏览器，实际文件上传保持 OPEN-BROWSER。
evidence/260717-inventory-pending-inbound-source-parity-browser-regression.md - 2026-07-17 待入库源站对照与最小修复：补齐三项筛选、数量事实状态和完整部分入库表单；真实浏览器完成部分入库、入库单详情、删除及采购/库存回滚。
evidence/260717-inventory-in-orders-source-parity-browser-regression.md - 2026-07-17 入库单源站对照与最小修复：4 张采购入库和 15 条全局明细一致；补齐五项筛选，真实浏览器完成其他入库、详情、删除及库存回滚。
evidence/260717-inventory-warehouse-source-parity-browser-regression.md - 2026-07-17 仓库管理源站对照与真实浏览器回归：源站 2 条/7 项筛选/表单/删除确认；租户 26 CRUD、重复编号、清理和默认租户引用删除拒绝通过，并修复业务异常响应泄漏调用栈。
evidence/260717-finance-purchase-payables-source-parity-browser-regression.md - 2026-07-17 采购应付款源站对照与真实浏览器回归：源站 7 条/5 项筛选/三种导出/完整付款表单；当前补齐日期范围、选中导出、历史创建人和复用付款入口，完成付款新增编辑、跨页回读、删除及应付恢复。
evidence/260717-finance-purchase-paid-source-parity-browser-regression.md - 2026-07-17 采购已付款源站对照与真实浏览器回归：源站/当前 5 条、总额 71500 逐行一致；补齐付款日期范围和预计交货日期，完成组合筛选、重置、三种导出、删除确认及临时付款删除恢复证据关联。
evidence/260717-finance-sales-receivables-source-parity-browser-regression.md - 2026-07-17 销售应收款源站对照与真实浏览器回归：源站/当前 8 条核心业务字段及 185099.8/22044/163055.8 汇总一致；补齐日期范围、选中导出、完整收款入口和软删除状态口径，完成收款新增编辑、跨页回读、删除及应收恢复。
evidence/260717-finance-sales-receipts-source-parity-browser-regression.md - 2026-07-17 销售已收款源站对照与真实浏览器回归：源站/当前 17 条及 115124/767505 汇总逐行一致；补齐日期范围、订单完整列、其他信息和软删除状态口径，完成五筛选、三种导出、删除确认及跨页应收恢复证据关联。
evidence/260717-finance-sales-payables-source-parity-browser-regression.md - 2026-07-17 销售应付款源站对照与真实浏览器回归：源站/当前 XS20211 一条/700、21 字段、一般付款 5 条/5300、采购成本 1 条/25000 一致；补齐日期范围、付款类型、完整付款路由和服务商账户回填，完成三种导出及付款新增编辑删除清理，凭证上传保持独立缺口。
evidence/260717-low-permission-login-route-guard-browser-regression.md - 2026-07-17 极低权限 fresh 回归：tenant 25 仅控制台用户登录正常、客户直达在请求前退回控制台、无 500/循环；密码已轮换并返回 tenant 26。
workflow/260716-waimao-source-parity-and-saas-full-system-test-goal.md - 当前新的顶层 Goal：先完成源站业务基线与当前 Vue 差异矩阵，再执行平台套餐、租户、进入商户、返回平台、权限隔离和商户 64 页面及核心业务闭环；包含功能清单、调用链、浏览器 case、阶段状态、停止条件和恢复协议。
`workflow/260716-waimao-saas-full-system-test-goal.md` - 当前代码优先的全系统 SaaS 测试 Goal；冻结真实路由、82/351/431/82/96/50 权限基线，覆盖平台套餐、租户生命周期、进入商户/返回平台、商户全业务链、菜单权限、数据范围、双租户隔离、浏览器证据、停止条件和恢复协议。
`evidence/260716-saas-full-system-browser-execution.md` - 2026-07-16 真实浏览器执行记录：平台/套餐/租户进入返回、商户菜单和业务预填回归、CodeGraph 调用链、最小修复、验证结果、风险与下一步。
`workflow/260712-waimao-current-full-system-test-goal.md` - 基于当前 Vue + `waimao_platform` + `waimao_crm` 代码、CodeGraph 调用链和历史执行证据重写的全系统测试 Goal；按当前 82 页面、349 动作、431 权限覆盖平台套餐、租户生命周期、进入商户/返回平台、商户全业务闭环、双租户隔离、执行顺序、证据规范和停止条件。
`workflow/260709-permission-catalog-source-audit.md` - 权限目录源站对照审计与修复记录，基于源站 `系统管理 -> 角色权限 -> 配置权限`，记录源站 82 条权限目录、控制台 6 个指标权限、源站化左侧菜单、套餐/角色权限树 82 页 328 动作 410 权限、`waimao:migrate-seed` 维护命令、`plugin/admin` 依赖判断、API 细粒度权限兼容增强、平台/商户浏览器验证、低权限角色负向验收，以及 `data_scope_child/self` 在客户、销售、采购、出运、库存、财务和统计核心入口的查询范围接入；客户列表已完成 `data_scope_self` / `data_scope_child` 浏览器行级 readback。
`workflow/260708-waimao-saas-full-system-test-plan.md` - 外贸 ERP SaaS 全系统测试计划，基于当前 CodeGraph 调用链和历史 workflow 文档，覆盖平台端套餐/租户/进入商户/返回平台，以及商户端 64 页、套餐权限、双租户隔离、跨模块业务闭环、执行顺序和验收证据标准。
`workflow/260705-platform-package-permission-tree-fix.md` - 平台端套餐管理权限弹窗树形结构修复记录，包含 `PackageController::permissions/savePermissions` 调用链、前端树结构改造、`WorkbenchLegacyService` 旧类报错排查、浏览器证据和验证命令。
`workflow/260705-current-code-route-entry-audit.md` - 当前系统路由入口代码复审，基于 CodeGraph 从平台端和商户端路由入口追踪 public 控制器调用链，记录当前源码仍存在的问题、潜在风险、解决方案和后续 TDD/浏览器验收切片。
`workflow/260703-system-code-audit.md` - 当前系统代码问题与优化审查，基于 CodeGraph 路由入口、平台/商户身份权限、租户隔离、导出下载、金额计算、库存分页和大文件结构问题形成的有序问题清单与修复建议。
`workflow/260702-waimao-saas-platform-goal-plan.md` - 外贸 ERP SaaS 平台端需求开发计划，当前后续 goal 主入口；第 23 节为当前最终入口，第 22 节为最新需求开发任务书，基于当前提交 `6eb23f0 完善重构`、CodeGraph 结构复核和参考项目取舍，集中定义平台端独立产品面、统一登录分流、平台插件、平台前端目录、租户/套餐/套餐权限、平台代理进入商户、返回平台、全域租户隔离、P0 串行闭环、P1 并行条件、验收矩阵、停止条件、共享核心文件、最终验证命令和 goal 启动提示
`workflow/260701-waimao-saas-platform-requirements.md` - 外贸 ERP SaaS 平台端需求开发历史细节和执行记录，后续 goal 需要细查已完成浏览器证据、旧阶段记录、P0/P1/P2 拆分、平台 API 权限策略补强和浏览器验收缺口时读取；当前入口以 `workflow/260702-waimao-saas-platform-goal-plan.md` 为准
`workflow/260630-waimao-saas-platform-tenant-plan.md` - 外贸 ERP SaaS 平台端与多租户改造早期计划文档，保留为历史设计线索和旧执行记录；当前后续执行以 `workflow/260702-waimao-saas-platform-goal-plan.md` 为准
`workflow/260629-full-browser-source-parity-acceptance.md` - Art Design Pro 改版后当前 64 页全量浏览器源站对齐验收任务文档，覆盖测试 case、逐页逐按钮矩阵、源站只读合同、缺陷根因修复流程、evidence 规范和最终打包验收口径
`workflow/260624-art-design-pro-goal-execution.md` - Art Design Pro 全面改版 goal 执行版，面向后续 goal/任务执行使用，聚焦 token 上下文认证、Vue 唯一前端、后端纯 API、菜单权限、业务域拆分、旧 view 删除与最终验收标准
`workflow/260623-art-design-pro-vue-rework.md` - Art Design Pro 全面改版 goal 任务拆分，覆盖 token 上下文认证、Vue 唯一前端、后端纯 API、菜单重建、移除旧 view/iframe 和 62 页原生化阶段
`workflow/260609-waimao-erp-source-parity-goal.md` - 外贸 ERP 源站功能对齐长任务规划，从基线冻结、8781 验证、62 页回归到代码规范收敛
`workflow/260325-admin-click-parity-round2.md` - 历史逐页逐按钮任务，当前作为源站对齐线索，完成口径以 260609 长任务为准
`workflow/260327-admin-page-parity-r4.md` - 历史页面对齐任务，当前作为源站对齐线索，完成口径以 260609 长任务为准

## 验收证据
验收口径：2026-06-11 起，业务验收必须通过浏览器页面真实操作完成；脚本、接口直调、直接 DB 查询或直接 DB 修改只能作为工程辅助证据，不再计入业务验收结论。
`evidence/260715-procurement-inventory-browser-regression.md` - 商户端真实浏览器回归证据：采购订单生成、待入库、采购入库、库存增加、待出库、销售出库、库存扣减，以及权限目录/套餐同步修复后的回归与测试数据清理。
`evidence/260609-local-menu-http-results.json` - 本地 8781 菜单页面 HTTP 基线证据：62 个业务菜单页面 href 全部返回 200，无登录跳转、404、未实现或 PHP 错误信号
`evidence/260609-local-menu-browser-regression.json` - 本地 8781 后台壳页浏览器基线证据：通过后台壳页打开 62 个业务 iframe，全部 opened=true、error_signal=false
`evidence/260609-source-high-risk-fresh-results.json` - 源站高风险页面 fresh 只读基线证据：待出运 10、销售明细 77、采购应付款 7，且不含本地历史污染单号
`evidence/260609-p1-parity-fix-results.json` - P1 口径修复证据：本地双跑后待出运 10、销售明细 77、采购应付款 7、销售应收款 8，且不含 `XS202615`、`CG202610`、`CG202611`
`evidence/260609-regexp-sort-fix-http-results.json` - MySQL 不支持 `REGEXP_REPLACE` 的排序兼容修复证据：9 个受影响接口均 `http=200`、`code=0`
`evidence/260610-source-report-export-parity-results.json` - 查询统计导出口径当前准据：源站 fresh 反证与本地 8781 纠偏结果，确认采购/报价/销售/出运不复用页面筛选、员工业绩复用筛选
`evidence/260610-source-readable-tab-action-intents-results.json` - 源站现有可读页签只读动作意图试点证据：待入库、待出库、采购应付款、销售应收款、销售应付款 5 个已打开源站页签仍可读并与本地 8781 对照；新源站页面导航已跳转 `login?isLogin=0`，不能作为 62 页 fresh 全量证明
`evidence/260610-local-62-page-action-contract-results.json` - 本地 8781 62 页只读动作合同矩阵：62 页 HTTP 200、无登录页或错误信号；控制台为只读介绍页，其余 61 页具备可见动作和请求意图；这是本地合同基线，不替代源站 62 页 fresh 证明
`evidence/260610-closed-loop-local-results.json` - 核心业务闭环本地 8781 验收证据：客户、供应商、报价、销售、采购、出运、入库、出库、收款、付款和 5 个统计接口 33 项检查全部通过，临时数据清理为 0
`evidence/260610-finance-payment-flow-local-results.json` - 财务通用收付款本地 8781 状态流转验证，并补充采购应付、销售应收、销售应付三类源站/本地弹窗只读对照
`evidence/260610-finance-payable-cg20212-amount-results.json` - 采购应付款 `CG20212` 金额口径修复证据，确认本地 8781 返回 `22760/10000/12760`，列表总数仍为 7
`evidence/260610-finance-management-local-action-results.json` - 财务管理 7 页本地 8781 动作级验收证据：页面、列表、收付款状态流转、采购应付金额口径、订单利润明细/提成保存删除导出和清理 87 项检查全部通过
`evidence/260610-cw-lirun-note-explicit-route-results.json` - Phase 5 财务域路由规范收敛证据：订单利润说明页已迁入 `/admin/cw_lirun_note` 显式路由，订单利润页下发新路径，新旧入口 HTML 完全一致
`evidence/260610-cw-lirun-action-explicit-route-results.json` - Phase 5 财务域路由规范收敛证据：订单利润明细、提成列表、提成表单、提成保存/删除/导出已迁入显式路由，页面下发新路径，新旧只读入口内容一致
`evidence/260611-finance-repository-time-engineering-results.json` - Phase 5 ORM/时间处理工程辅助证据：财务仓储收付款、提成和收付款删除后状态同步写库时间改用对应模型 `nowString()`；浏览器 MCP 不可用，不能作为业务验收
`evidence/260611-order-profit-commission-time-engineering-results.json` - Phase 5 ORM/时间处理工程辅助证据：订单利润提成保存写库时间改用 `CommissionRecord::nowString()`；浏览器 MCP 不可用，不能作为业务验收
`evidence/260610-finance-payment-delete-explicit-route-results.json` - Phase 5 财务域路由规范收敛证据：采购已付款、销售已付款、销售已收款删除动作已迁入 `/admin/finance/*_payment_delete` 显式路由，真实临时收付款删除、状态回滚、清理和全菜单 legacy_action 空扫描均通过
`evidence/260610-finance-more-explicit-route-results.json` - Phase 5 财务域路由规范收敛证据：采购应付款、采购已付款、订单利润 3 个 legacy 更多说明入口已迁入 `/admin/cw_*_more` 显式路由，新旧入口 HTML 完全一致，62 页运行态 legacy 动作扫描为空
`evidence/260610-field-config-explicit-api-results.json` - Phase 5 字段配置 API 路由规范收敛证据：运行态字段配置请求已迁入 `/admin/field_config/*` 显式路由，新旧 meta JSON 等价，旧 `/admin/legacy_field_config/*` 当时仅保留 fallback，62 页运行态旧字段配置路径扫描为空
`evidence/260611-field-config-legacy-fallback-removal-results.json` - Phase 5 字段配置旧 fallback 删除证据：5 个 `/admin/legacy_field_config/*` 旧路由已删除，显式 `/admin/field_config/*` 路由保留，3 个字段设置页与 62 页运行态均不再下发旧路径
`evidence/260610-lookup-explicit-api-results.json` - Phase 5 lookup API 路由规范收敛证据：运行态关联字段/表头提示请求已迁入 `/admin/lookup*` 显式路由，新旧 lookup JSON 等价，旧 `/admin/legacy_lookup*` 当时仅保留 fallback，62 页运行态旧 lookup API 路径扫描为空
`evidence/260611-lookup-legacy-fallback-removal-results.json` - Phase 5 lookup 旧 fallback 删除证据：`/admin/legacy_lookup` 与 `/admin/legacy_lookup_header` 旧路由已删除，显式 `/admin/lookup*` 路由保留，62 页运行态不再下发旧 lookup API
`evidence/260611-parity-registry-explicit-action-sync-results.json` - Phase 5 parity registry 路径同步证据：订单利润任务矩阵中的“明细”动作已从旧 `/admin/legacy_action/cw_lirun_detail` 同步为 `/admin/cw_lirun_detail`，62 页运行态旧订单利润动作路径扫描为空
`evidence/260611-cw-lirun-legacy-fallback-removal-results.json` - Phase 5 订单利润旧 action fallback 删除证据：明细、提成列表、提成表单、保存、删除、导出仅保留 `/admin/cw_lirun_*` 显式路由，旧 `/admin/legacy_action/cw_lirun_detail|cw_lirun_commission_*` 不再注册，62 页运行态旧订单利润 action 扫描为空
`evidence/260611-legacy-action-fallback-removal-results.json` - Phase 5 全局 legacy_action 旧 fallback 删除证据：剩余 15 条 `/admin/legacy_action/*` 旧路由已删除，显式业务路径保留，62 页运行态不再下发 legacy_action/entity/template 路径
`evidence/260610-inventory-inout-flow-local-results.json` - 库存入库/出库本地 8781 状态流转与源站待入库 fresh 口径修正证据：待入库列表按历史范围保留，入库验收聚焦源单数量/状态和库存流水同步
`evidence/260610-inventory-attribute-fields-results.json` - 库存入库/出库弹窗属性1-10本地展示、提交、表结构、落库和列表排序验证证据，源站仅做只读字段对照
`evidence/260610-inventory-management-local-action-results.json` - 库存管理 7 页本地 8781 动作级验收证据：页面、列表、库存导出/明细、盘点、其他入库、其他出库、仓库新增编辑删除和清理 64 项检查全部通过
`evidence/260610-menu-route-controller-matrix-results.json` - 菜单 href、显式/动态路由、控制器入口与 8781 运行时页面矩阵验证证据：62 个业务菜单 HTTP 全部通过，库存 4 页已改为显式控制器入口
`evidence/260610-inventory-page-registry-column-results.json` - 库存 4 个显式页面接管 legacy 字段配置动态列的验证证据：4 页 HTTP 200，列表 API code=0，页面 HTML 已下发动态列和操作列
`evidence/260610-inventory-warehouse-explicit-route-results.json` - Phase 5 库存域路由规范收敛证据：仓库新增、编辑、保存、删除已迁入 waimao_crm 插件显式路由，本地 8781 新增、编辑、删除和清理 8 项检查全部通过
`evidence/260610-inventory-inout-delete-explicit-route-results.json` - Phase 5 库存域路由规范收敛证据：入库单、出库单删除已迁入 waimao_crm 插件显式路由，本地 8781 页面动作、空选中 FAIL、真实硬删除和 DB 残留 0 检查通过
`evidence/260610-inventory-detail-explicit-route-results.json` - Phase 5 库存域路由规范收敛证据：库存明细、入库明细、出库明细弹窗已迁入 waimao_crm 插件显式路由；库存/入库有效样本 200，出库当前无样本，仅验证新路由和业务错误页
`evidence/260611-inventory-repository-time-engineering-results.json` - Phase 5 ORM/时间处理工程辅助证据：库存仓储采购入库、销售出库、盘点和库存流水写库时间改用对应模型 `nowString()`；浏览器 MCP 不可用，不能作为业务验收
`evidence/260611-inventory-form-time-engineering-results.json` - Phase 5 ORM/时间处理工程辅助证据：库存盘点、其他入库、其他出库保存写库时间改用对应模型 `nowString()`；浏览器 MCP 不可用，不能作为业务验收
`evidence/260611-inventory-source-form-time-engineering-results.json` - Phase 5 ORM/时间处理工程辅助证据：采购入库和销售出库表单写库时间改用 `InventoryInOrder::nowString()`、`InventoryOutOrder::nowString()`；浏览器 MCP 不可用，不能作为业务验收
`evidence/260610-legacy-registry-explicit-path-sync-results.json` - Phase 5 legacy 默认页面动作配置收敛证据：已将已验证显式路由同步回 legacy 默认 registry，源码目标旧路径为空，62 页运行态 legacy 路径扫描为空
`evidence/260610-controller-audit-report-controller-results.json` - Phase 5 控制器审查证据：46 个 admin 控制器均继承插件 BaseController，ReportController 11 个 public 方法注释已补齐，查询统计 5 个列表接口复测通过
`evidence/260610-controller-audit-customer-legacy-dict-results.json` - Phase 5 客户基础字典控制器审查证据：CustomerLegacyDictController 21 个 public 方法注释已补齐，4 页/4 接口本地 8781 冒烟通过
`evidence/260610-controller-audit-product-controller-results.json` - Phase 5 产品控制器审查证据：ProductController 19 个 public 方法注释已补齐，产品列表、属性配置、图片库和汇总接口本地 8781 冒烟通过
`evidence/260610-controller-audit-remaining-public-comments-results.json` - Phase 5 剩余控制器 public 注释收敛证据：8 个控制器 68 个 public 方法注释已补齐，全域 admin 控制器 public 中文注释缺口归零，24 页/12 接口本地 8781 冒烟通过
`evidence/260611-controller-public-comment-current-audit-results.json` - Phase 5 控制器 public 中文注释当前复核证据：594 个 admin 控制器 public 方法扫描，缺口为 0，修正 Goal 中过期的 108 缺口描述
`evidence/260610-controller-audit-try-catch-json-results.json` - Phase 5 控制器 try/catch 与直接 json 返回审查证据：legacy 文本/HTML/下载响应保持显式处理，查询型 json 返回允许保留
`evidence/260610-seeder-support-schema-guard-audit-results.json` - Phase 5 Seeder 审查证据：SeederSupport 表名规范化简化，migrate_seed 真实执行成功，status 仍为表/菜单完整
`evidence/260611-seeder-support-time-engineering-results.json` - Phase 5 ORM/时间处理工程辅助证据：SeederSupport 公共 seed 支撑写库时间改用 `BaseModel::nowString()`；浏览器 MCP 不可用，不能作为业务验收
`evidence/260611-product-category-runtime-schema-guard-removal-results.json` - Phase 5 运行期 schema guard 审查证据：产品分类仓储删除 `remark` 列运行期探测，迁移服务负责补列，8781 产品分类备注写入/读取/删除闭环通过
`evidence/260611-product-category-time-normalization-results.json` - Phase 5 ORM/时间处理审查证据：产品分类仓储删除裸 `date('Y-m-d H:i:s')`，改用模型 `nowString()`，8781 产品分类新增/删除时间戳和清理闭环通过
`evidence/260610-product-baseline-seeder-dead-code-results.json` - Phase 5 Seeder 审查证据：删除 ProductBaselineParitySeederService 不可达的私有树形 seed 代码，php -l、migrate_seed 和 database status 通过
`evidence/260610-finance-receivable-parity-dead-code-results.json` - Phase 5 Legacy/parity Seeder 审查证据：删除 LegacyFinanceReceivableParitySeederService 中 `XS202615` 历史隐藏应收补数旧路径，migrate_seed、database status 和 3 个关键口径接口通过
`evidence/260610-procurement-parity-dead-code-results.json` - Phase 5 Legacy/parity Seeder 审查证据：删除 LegacyProcurementParitySeederService 中 `CG202610/CG202611` 历史隐藏采购统计补数旧路径，migrate_seed、database status 和 3 个关键口径接口通过
`evidence/260610-legacy-parity-demo-seeder-dead-code-results.json` - Phase 5 Legacy/parity Seeder 审查证据：删除 LegacyParityDemoSeederService 中不可达的供应商/公司名 helper，migrate_seed、database status 和 6 个相关读接口通过
`evidence/260610-legacy-parity-detail-seeder-dead-code-results.json` - Phase 5 Legacy/parity Seeder 审查证据：删除 LegacyParityDetailSeederService 中不可达的订单明细裁剪/出运明细兜底 helper，migrate_seed、database status 和 6 个订单/统计读接口通过
`evidence/260610-inventory-service-wrapper-removal-results.json` - Phase 5 代码简化证据：删除 InventoryService 无意义转发层，库存 8 个读接口与快速入/出库无效参数校验通过
`evidence/260610-inventory-out-order-form-dead-code-results.json` - Phase 5 代码简化证据：删除 InventoryOutOrderFormService 中不可达的动态字段配置 helper，出库新增页和产品选择接口通过
`evidence/260610-workbench-service-dead-forwarders-results.json` - Phase 5 代码简化证据：删除 WorkbenchService 中不可达的列表转发方法，工作任务和常用笔记读接口通过
`evidence/260611-workbench-time-normalization-results.json` - Phase 5 ORM/时间处理审查证据：工作台笔记保存与任务分配删除裸 `date('Y-m-d H:i:s')`，改用模型 `nowString()`，8781 临时笔记/任务时间戳和清理闭环通过
`evidence/260611-legacy-workbench-time-normalization-results.json` - Phase 5 ORM/时间处理审查证据：工作台页面任务/笔记保存删除删除裸 `date('Y-m-d H:i:s')`，改用模型 `nowString()`，8781 页面接口临时数据时间戳和清理闭环通过
`evidence/260610-workbench-local-action-results.json` - 工作台 3 页本地 8781 动作级验收证据：控制台统计与日程保存/编辑/删除、工作任务新增/跟进/分配/删除、常用笔记新增/编辑/删除和清理均通过
`evidence/260610-product-management-local-action-results.json` - 产品管理 5 页本地 8781 动作级验收证据：产品、供应商、同行、产品目录、单位的新增/编辑/代表动作/导出或 PDF/删除清理通过
`evidence/260611-product-catalog-time-normalization-results.json` - Phase 5 ORM/时间处理审查证据：产品目录保存和删除删除裸 `date('Y-m-d H:i:s')`，改用模型 `nowString()`，8781 临时目录/目录项时间戳和清理闭环通过
`evidence/260611-service-provider-time-normalization-results.json` - Phase 5 ORM/时间处理审查证据：服务商保存、快速属性、编号补齐和删除删除裸 `date('Y-m-d H:i:s')`，改用模型 `nowString()`，8781 临时服务商时间戳和清理闭环通过
`evidence/260611-bank-time-normalization-results.json` - Phase 5 ORM/时间处理审查证据：结算账户保存、快速属性、编号补齐和删除删除裸 `date('Y-m-d H:i:s')`，改用模型 `nowString()`，8781 临时结算账户时间戳和清理闭环通过
`evidence/260611-legacy-dict-time-normalization-results.json` - Phase 5 ORM/时间处理审查证据：基础数据同构字典保存、快速属性和删除删除裸 `date('Y-m-d H:i:s')`，改用模型 `nowString()`，8781 运输方式代表页时间戳和清理闭环通过
`evidence/260611-legacy-option-dict-time-normalization-results.json` - Phase 5 ORM/时间处理审查证据：客户来源、跟进进度、跟踪方式、国家设置共享客户字典仓储写库时间改用 `DictItem::nowString()`，8781 跟踪方式代表页新增/编辑/快速属性/删除和清理闭环通过
`evidence/260611-system-department-role-time-normalization-results.json` - Phase 5 ORM/时间处理审查证据：系统管理部门/角色仓储写库时间改用 `Department::nowString()`、`Role::nowString()`，8781 部门和角色新增/编辑/删除与清理闭环通过
`evidence/260611-role-permission-time-normalization-results.json` - Phase 5 ORM/时间处理审查证据：角色权限替换写入改用 `RolePermission::nowString()`，8781 `/admin/role/save_permissions` 保存、读取、清空和清理闭环通过
`evidence/260611-role-permission-matrix-time-normalization-results.json` - Phase 5 ORM/时间处理审查证据：源站角色权限矩阵保存写库时间改用模型 `nowString()`，权限目录无变化时跳过重复写库，8781 `/admin/juese_quanxian_save` 与 legacy scope 保存/读取/清理 11 项检查通过
`evidence/260611-system-setting-time-normalization-results.json` - Phase 5 ORM/时间处理审查证据：系统设置保存改用 `SystemSetting::nowString()`，8781 `/admin/system_update` 基本设置字段、alias 双写和恢复清理闭环通过
`evidence/260611-template-time-normalization-results.json` - Phase 5 ORM/时间处理审查证据：模板管理保存写库时间改用 `DocTemplate::nowString()`，8781 上传、保存、预览、下载、软删和清理 12 项检查通过
`evidence/260611-report-export-task-time-normalization-results.json` - Phase 5 ORM/时间处理审查证据：报表导出任务创建、运行、成功、失败和重置时间改用 `ReportExportTask::nowString()`，8781 列表、详情、下载和清理 11 项检查通过
`evidence/260611-legacy-entity-crud-time-normalization-results.json` - Phase 5 ORM/时间处理审查证据：通用实体 CRUD 保存和软删时间改用具体模型 `nowString()`，8781 仓库管理新增、编辑、列表、软删和清理 23 项检查通过
`evidence/260611-payroll-time-engineering-results.json` - Phase 5 ORM/时间处理工程辅助证据：工资单确认、工资调整明细和提成明细写库时间改用薪资模型 `nowString()`；浏览器 MCP 不可用，不能作为业务验收
`evidence/260611-supplier-service-time-normalization-results.json` - Phase 5 ORM/时间处理审查证据：供应商保存、删除和供应商产品汇总导入关系时间改用模型 `nowString()`，8781 新增、编辑、列表、CSV 导入插入/更新、删除和清理 33 项检查通过
`evidence/260611-legacy-biz-crud-time-normalization-results.json` - Phase 5 ORM/时间处理审查证据：产品新增、编辑和软删时间改用 `Product::nowString()`，8781 产品新增、编辑、列表、删除和清理 24 项检查通过
`evidence/260611-product-supplier-rel-time-normalization-results.json` - Phase 5 ORM/时间处理审查证据：产品供应商关联保存时间改用 `ProductSupplierRel::nowString()`，8781 关联页、新增、更新、删除和临时数据清理 11 项检查通过
`evidence/260611-product-field-config-time-normalization-results.json` - Phase 5 ORM/时间处理审查证据：产品字段属性配置更新、开关、排序交换时间改用 `ProductFieldConfig::nowString()`，并修复普通更新路径 `Request::has()` 500，8781 页面、列表、更新、开关、排序和原值恢复 13 项检查通过
`evidence/260611-product-field-config-sync-time-engineering-results.json` - Phase 5 ORM/时间处理工程辅助证据：产品字段配置同步服务更新时间和新增时间改用 `ProductFieldConfig::nowString()`；浏览器 MCP 不可用，不能作为业务验收
`evidence/260611-legacy-field-config-time-normalization-results.json` - Phase 5 ORM/时间处理审查证据：通用字段配置标签、宽度、开关和排序更新时间改用 `LegacyFieldConfig::nowString()`，8781 `/admin/field_config/*` 代表接口和原值恢复 14 项检查通过
`evidence/260611-product-copy-time-normalization-results.json` - Phase 5 ORM/时间处理审查证据：产品复制 `created_at/updated_at` 改用 `Product::nowString()` 且共用同一时间，8781 `/admin/product/copy` 临时产品复制、列表回读和清理 9 项检查通过
`evidence/260611-product-controller-template-time-engineering-results.json` - Phase 5 ORM/时间处理工程辅助证据：产品 CSV 导入、产品字段配置缺失补齐和模板导出前更新时间改用模型 `nowString()`；浏览器 MCP 不可用，不能作为业务验收
`evidence/260610-product-master-explicit-route-results.json` - Phase 5 产品域路由规范收敛证据：同行和单位新增/编辑/保存/删除已迁入 waimao_crm 插件显式路由，本地 8781 新增、编辑、删除和清理 14 项检查全部通过
`evidence/260610-product-summary-detail-explicit-route-results.json` - Phase 5 产品域路由规范收敛证据：供应商/同行产品汇总详情弹窗已迁入显式路由，本地 8781 页面下发新路径、有效样本、无效参数和旧 fallback 冒烟通过
`evidence/260610-product-catalog-help-explicit-route-results.json` - Phase 5 产品域路由规范收敛证据：产品目录帮助弹窗已迁入显式路由，本地 8781 页面下发新路径，新旧入口 HTML 完全一致
`evidence/260610-product-party-transfer-explicit-route-results.json` - Phase 5 产品域 transfer 路由规范收敛证据：产品导入/导出/批量修改、供应商导入/导出/批量类型、同行导入/导出已迁入显式业务路径，62 页运行态 `/admin/legacy_product|legacy_party` 扫描为空
`evidence/260611-product-party-legacy-fallback-removal-results.json` - Phase 5 产品域 transfer 旧 fallback 删除证据：21 个 `/admin/legacy_product|legacy_party` 旧路由已删除，显式 `/admin/product_*|gongyingshang_*|tonghang_*` 路由保留，9 个目标页与 62 页运行态均不再下发旧路径
`evidence/260610-quotation-order-local-action-results.json` - 报价管理 1 页和订单管理 2 页本地 8781 动作级验收证据：报价、寄样、销售订单页面/新增/编辑/详情/返单/状态/跟踪/模板导出/删除清理 70 项检查全部通过
`evidence/260610-trade-document-explicit-delete-route-results.json` - Phase 5 交易单据删除路由规范收敛证据：报价、寄样、销售订单删除动作已迁入 waimao_crm 插件显式路由，本地 8781 页面动作、空选中 FAIL、真实软删除和残留清理检查通过
`evidence/260611-legacy-quotation-fallback-removal-results.json` - Phase 5 报价单批量打印旧 fallback 删除证据：报价单批量打印入口已保留 `/admin/yw_baojiadan_batch_print_page` 显式路由，旧 `/admin/legacy_quotation/batch_print_page` 返回 404，62 页运行态不再下发旧报价路径
`evidence/260610-template-management-explicit-route-results.json` - Phase 5 模板管理路由规范收敛证据：模板列表、添加、编辑、上传、保存、删除、浏览、下载已迁入 waimao_crm 插件显式路由，本地 8781 上传保存预览下载软删除通过；删除接口只软删记录，测试上传文件由验证脚本清理
`evidence/260611-legacy-template-fallback-removal-results.json` - Phase 5 模板管理旧 fallback 删除证据：6 个 `/admin/legacy_template/*` 旧路由已删除，显式 `/admin/moban_*` 路由保留，旧 GET/POST 入口返回 404，62 页运行态不再下发旧模板路径
`evidence/260611-legacy-entity-fallback-removal-results.json` - Phase 5 通用实体旧 fallback 删除证据：薪资配置 3 页已迁入显式 `/admin/salary_*` 路由，6 个 `/admin/legacy_entity/{scene}/*` 旧路由已删除，代表旧入口返回 404，62 页运行态旧实体路径扫描为空
`evidence/260611-doc-route-fallback-consistency-results.json` - Phase 5 文档与当前路由事实一致性证据：PRD/Goal 中过期的旧路由保留描述已修正，当前路由表 8 类旧 legacy 后台路径计数均为 0，源码扫描仅剩导出目录名
`evidence/260611-legacy-page-action-time-engineering-results.json` - Phase 5 ORM/时间处理工程辅助证据：采购返单复制和收付款删除后状态同步写库时间改用模型 `nowString()`；浏览器 MCP 不可用，不能作为业务验收
`evidence/260610-template-help-explicit-route-results.json` - Phase 5 模板帮助页路由规范收敛证据：模板参考字典、自定义模板制作说明已迁入 `/admin/moban_dictionary`、`/admin/moban_guide`，模板列表页下发新路径，新旧入口 HTML 完全一致
`evidence/260611-customer-category-time-normalization-results.json` - Phase 5 ORM/时间处理审查证据：客户类型仓储删除裸 `date('Y-m-d H:i:s')`，改用模型 `nowString()`，8781 客户类型新增/删除时间戳和清理闭环通过
`evidence/260610-procurement-local-action-results.json` - 采购管理 2 页本地 8781 动作级验收证据：待采购、采购订单页面/新增/编辑/状态/付款/导出/合并导出/返单/删除清理 54 项检查全部通过
`evidence/260610-procurement-explicit-action-route-results.json` - Phase 5 采购订单动作路由规范收敛证据：返单、合并导出已迁入 waimao_crm 插件显式路由，本地 8781 页面动作、空参数失败、真实返单、导出和清理检查通过
`evidence/260610-procurement-more-explicit-route-results.json` - Phase 5 采购订单更多说明页路由规范收敛证据：采购订单页“更多”已迁入 `/admin/yw_caigoudingdan_more`，页面下发新路径，新旧入口 HTML 完全一致
`evidence/260611-procurement-time-normalization-results.json` - Phase 5 ORM/时间处理工程辅助证据：采购订单保存/删除、采购付款、应付同步、采购跟踪和状态更新写库时间改用模型 `nowString()`；浏览器 MCP 不可用，不能作为业务验收
`evidence/260611-sales-time-normalization-results.json` - Phase 5 ORM/时间处理工程辅助证据：销售收付款、应收/应付同步、销售订单快捷状态、销售跟踪和销售触发采购写库时间改用模型 `nowString()`；浏览器 MCP 不可用，不能作为业务验收
`evidence/260611-crm-trade-sample-time-normalization-results.json` - Phase 5 ORM/时间处理工程辅助证据：报价单、销售订单、寄样单及其明细写库时间改用模型 `nowString()`；浏览器 MCP 不可用，不能作为业务验收
`evidence/260610-shipping-local-action-results.json` - 出运管理 2 页本地 8781 动作级验收证据：待出运、出运单页面/新增/编辑/状态/模板导出/合并导出/删除清理 26 项检查全部通过
`evidence/260611-shipping-time-normalization-results.json` - Phase 5 ORM/时间处理工程辅助证据：出运单新增/编辑/删除、快捷状态修改和销售单出运状态同步写库时间改用模型 `nowString()`；浏览器 MCP 不可用，不能作为业务验收
`evidence/260610-system-management-local-readonly-results.json` - 系统管理 4 页本地 8781 只读验收证据：基本设置、组织机构、角色权限、用户管理、表单页、权限配置页、用户日志页和读接口均可访问
`evidence/260610-system-role-permission-readonly-fix-results.json` - 系统管理权限配置页修复证据：角色权限页面 GET 从运行时写权限表改为只读，权限目录同步接入 DatabaseCodeSeederService
`evidence/260610-system-management-source-path-parity-results.json` - 系统管理源站正确入口对照证据：角色权限源站路径为 `juese_quanxian?juese_id=`，本地已补兼容；用户日志源站基线为全局登录日志
`evidence/260610-system-user-login-log-parity-results.json` - 系统管理用户日志口径修复证据：本地 `get_user_log` 已改为全局登录日志，`count=454`，字段和 `user_id/id` 忽略行为与源站一致
`evidence/260610-customer-management-local-action-results.json` - 客户管理 7 页本地 8781 动作级验收证据：客户字典 CRUD、主客户新增/编辑/查重/跟进/提醒/更多批量动作、公海移入/领取/删除清理通过，并修复空领取和客户编号高频冲突问题
`evidence/260611-customer-batch-claim-time-normalization-results.json` - Phase 5 ORM/时间处理工程辅助证据：客户公海批量领取写库时间改用 `Customer::nowString()`；该文件含接口/DB 回读，不能作为业务验收
`evidence/260611-customer-follow-time-normalization-results.json` - Phase 5 ORM/时间处理工程辅助证据：客户跟进日志时间改用 `CustomerFollowLog::nowString()`；该文件含接口/DB 回读，不能作为业务验收
`evidence/260611-customer-more-follow-time-normalization-results.json` - Phase 5 ORM/时间处理工程辅助证据：客户更多动作批量跟踪底层时间改用 `CustomerFollowLog::nowString()`；该文件含接口/DB 回读，不能作为业务验收
`evidence/260611-customer-reminder-time-normalization-results.json` - Phase 5 ORM/时间处理工程辅助证据：客户提醒创建时间改用 `CustomerReminder::nowString()`；该文件含接口/DB 回读，不能作为业务验收
`evidence/260611-customer-progress-time-normalization-results.json` - Phase 5 ORM/时间处理工程辅助证据：客户跟进进度更新时间改用 `Customer::nowString()`；该文件含接口/DB 回读，不能作为业务验收
`evidence/260611-customer-crud-time-normalization-results.json` - Phase 5 ORM/时间处理工程辅助证据：客户主档新增、编辑、删除写库时间改用 `Customer::nowString()`；该文件含接口/DB 回读，不能作为业务验收
`evidence/260611-customer-crud-browser-results.json` - 客户列表主档浏览器业务验收证据：从后台菜单进入客户列表，通过页面完成临时客户新增、编辑、删除和按名称查询 0 结果，全程未使用脚本、接口直调或 DB 直查作为验收依据
`evidence/260611-customer-write-paths-browser-results.json` - 客户列表跟进、提醒、更多批量动作和公海移入浏览器业务验收证据：页面验证批量跟踪、批量修改进度、移入公海和公海可见；公海领取点击不稳定根因为页面每秒自动重建表格，已删除定时刷新但尚未完成浏览器领取复验，未计为通过
`evidence/260610-recycle-restore-local-results.json` - 回收站 4 类实体本地 8781 恢复状态流转验证，并补充源站/本地恢复入口、确认文案、请求意图只读对照
`evidence/260611-recycle-restore-time-engineering-results.json` - Phase 5 ORM/时间处理工程辅助证据：回收站恢复写库时间改用 `RecycleRecord::nowString()`；浏览器 MCP 不可用，不能作为业务验收
`evidence/260610-masterdata-transport-mode-local-action-results.json` - 基础数据运输方式页本地 8781 动作级验收证据：页面/表单路径、新增、编辑、快速属性修改、删除和清理均通过
`evidence/260610-masterdata-payment-type-local-action-results.json` - 基础数据付款类型页本地 8781 动作级验收证据：页面/表单路径、新增、编辑、快速属性修改、删除和清理均通过
`evidence/260610-masterdata-same-dict-batch-local-action-results.json` - 基础数据 8 个同构字典页本地 8781 批量动作级验收证据：收款类型、收汇方式、价格条款、币种、装运港口、目的港口、销售订单状态、采购订单状态的新增、编辑、快速属性修改、删除和清理均通过
`evidence/260610-masterdata-remaining-special-pages-local-action-results.json` - 基础数据剩余 3 个特殊页本地 8781 动作级验收证据：模板管理上传/保存/编辑/浏览/下载/删除通过，服务商管理和结算账户新增、编辑、快速属性修改、删除和清理均通过
`evidence/260610-report-export-parity-results.json` - 查询统计导出任务筛选条件历史修复证据；其中“前四页全部导出复用筛选”的早期判断已被源站 fresh 反证推翻，不能单独作为源站等价通过证明
`evidence/260610-report-filtered-export-browser-results.json` - 查询统计 5 页本地 8781 历史浏览器筛选导出验证；前四页筛选后全部导出口径已废弃，仅保留为修复过程记录
`evidence/260717-finance-sales-payments-source-parity-browser-regression.md` - S-35 销售已付款源站/当前 6 条/6000 对照、21 字段与筛选修复、三种导出回读、已付款新增、删除冲销恢复待付款和最终浏览器清理证据
`evidence/260717-finance-order-profits-source-parity-browser-regression.md` - S-36 订单利润源站/当前 14 条对照、利润公式修复、日期范围、详情已付款过滤、退税写回清理、提成摘要和三种导出浏览器回归证据
`evidence/260717-finance-procurement-details-source-parity-browser-regression.md` - S-37 采购明细源站/当前对照、33 列补齐、订单状态下拉、筛选和选中/全部导出浏览器回归及筛选丢失修复证据
`evidence/260717-finance-quotation-details-source-parity-browser-regression.md` - S-38 报价明细源站/当前对照、11 个筛选字段、41 列、筛选和选中/全部导出浏览器回归证据
`evidence/260717-finance-sales-details-source-parity-browser-regression.md` - S-39 销售明细源站/当前对照、11 个筛选字段、43 列、状态/编号筛选和选中/全部导出浏览器回归证据
`evidence/260717-finance-shipping-details-source-parity-browser-regression.md` - S-40 出运明细源站/当前对照、14 个筛选字段、48 列、状态码映射、分页和选中导出浏览器回归证据
`evidence/260717-finance-employee-performance-source-parity-browser-regression.md` - S-41 员工业绩源站/当前 5 名员工、2 个筛选字段、12 个指标列、员工筛选和选中/全部导出浏览器回归证据
`evidence/260718-platform-saas-main-chain-browser-regression.md` - S-42 平台错误/正确登录、套餐列表与 440 项权限树、27 个租户、禁用拒绝、进入商户和返回平台状态清理的 fresh 浏览器回归证据
`evidence/260719-a20-procurement-source-contract.md` - A20 采购订单源站页面、顶部按钮、筛选、列、关联入口和业务规则契约
`evidence/260719-a20-procurement-current-browser-regression.md` - A20 采购订单真实浏览器对照、看板权限/统计口径、编辑、删除、回收站彻底删除和清理证据
`evidence/260719-a21-shipping-pending-current-browser-regression.md` - A21 待出运 10 条源站/当前 fresh 对照、部分出运筛选、XS202414 五项产品表单回读和历史写闭环映射
`evidence/260719-a22-shipping-orders-current-browser-regression.md` - A22 出运单 6 条及状态页签、58 产品看板、CY20246 编辑/状态、8 个导出模板和删除取消的 fresh 浏览器证据
`workflow/260719-a22-shipping-orders-continuation.md` - A22 完成状态、验收基线和恢复到 A23 库存查询的单一下一步
`evidence/260719-a23-inventory-stock-current-browser-regression.md` - A23 库存 15 条/7470、筛选、流水、导出和入出库明细回归，以及快速切换串线竞态修复证据
`workflow/260719-a23-inventory-stock-continuation.md` - A23 完成状态、验证结果和恢复到 A24 库存盘点的单一下一步
`evidence/260719-a24-inventory-audit-current-browser-regression.md` - A24 盘点 0 条清理基线、创建字段、导入五条约束及既有真实写闭环映射
`workflow/260719-a24-inventory-audit-continuation.md` - A24 完成状态和恢复到 A25 待入库的单一下一步
`evidence/260720-a25-pending-inbound-current-browser-regression.md` - A25 源站 8 条/当前 13 条待入库、状态事实、完整入库表单、数量联动与源站历史缺陷对照证据
`workflow/260720-a25-pending-inbound-continuation.md` - A25 完成状态和恢复到 A26 入库单的单一下一步
`evidence/260720-a26-inbound-orders-current-browser-regression.md` - A26 源站/当前 4 条入库单、15 条全局明细、共享入口、详情元数据/产品列与 Excel 修复回归证据
`workflow/260720-a26-inbound-orders-continuation.md` - A26 完成状态和恢复到 A27 待出库的单一下一步
`evidence/260720-a27-pending-outbound-current-browser-regression.md` - A27 源站 13/当前 14 条、XS20216 状态修复、负库存合同和既有写闭环映射
`workflow/260720-a27-pending-outbound-continuation.md` - A27 完成状态和恢复到 A28 出库单的单一下一步
`evidence/260720-a28-outbound-orders-current-browser-regression.md` - A28 全局出库明细、共享详情/Excel修复及临时其他出库创建删除库存恢复证据
`workflow/260720-a28-outbound-orders-continuation.md` - A28 完成状态和恢复到 A29 仓库管理的单一下一步
`evidence/260720-a29-warehouse-current-browser-regression.md` - A29 源站/当前 2 条仓库、7 字段、完整 CRUD、重复编号、引用删除保护和临时数据清理证据
`workflow/260720-a29-warehouse-continuation.md` - A29 完成状态和恢复到 A30 采购应付款的单一下一步
`evidence/260720-a30-purchase-payables-current-browser-regression.md` - A30 源站 7/当前 13 条、金额汇总、共同订单、筛选导出和完整付款弹窗 fresh 对照证据
`workflow/260720-a30-purchase-payables-continuation.md` - A30 完成状态和恢复到 A31 采购已付款的单一下一步
`evidence/260720-a31-purchase-paid-current-browser-regression.md` - A31 源站/当前 5 条、71500 汇总、五项筛选、三种导出、删除确认和既有反向恢复证据映射
`workflow/260720-a31-purchase-paid-continuation.md` - A31 完成状态和恢复到 A32 销售应收款的单一下一步
`evidence/260720-a32-sales-receivables-current-browser-regression.md` - A32 源站/当前 8 条与三项汇总、五项筛选、完整客户收款、凭证和独立退税入口 fresh 对照
`workflow/260720-a32-sales-receivables-continuation.md` - A32 完成状态和恢复到 A33 销售已收款的单一下一步
`evidence/260720-a33-sales-receipts-current-browser-regression.md` - A33 源站/当前两页 17 条、115124/767505、五项筛选、三种导出、删除确认和分页缺陷处理
`workflow/260720-a33-sales-receipts-continuation.md` - A33 完成状态和恢复到 A34 销售应付款的单一下一步
`evidence/260720-a34-sales-payables-current-browser-regression.md` - A34 源站/当前 1 条/700、一般付款 5 条/5300、采购成本 CG20214/25000、采购详情入口修复及真实浏览器回归
`workflow/260720-a34-sales-payables-continuation.md` - A34 完成状态和恢复到 A35 销售已付款的单一下一步
`evidence/260720-a35-sales-payments-current-browser-regression.md` - A35 源站/当前 6 条/6000、六项筛选、三种导出、删除确认及已付款冲销恢复证据映射
`workflow/260720-a35-sales-payments-continuation.md` - A35 完成状态和恢复到 A36 订单利润的单一下一步
`evidence/260720-a36-order-profits-current-browser-regression.md` - A36 源站 14 条/当前 14 条、采购成本人工确认口径、XS20211 详情、提成弹窗和两处修复的 fresh 浏览器证据
`workflow/260720-a36-order-profits-continuation.md` - A36 完成状态和恢复到 A37 采购明细统计表的单一下一步
`evidence/260720-a37-procurement-details-current-browser-regression.md` - A37 源站 32/当前 176 条、9 类筛选、32 个数据列、CG20249 五条同值及导出任务 fresh 浏览器证据
`workflow/260720-a37-procurement-details-continuation.md` - A37 完成状态和恢复到 A38 报价明细统计表的单一下一步
`evidence/260720-a38-quotation-details-current-browser-regression.md` - A38 双端 41 条、11 类筛选、41 个业务列、BJ20257 五条同值及导出任务 fresh 浏览器证据
`workflow/260720-a38-quotation-details-continuation.md` - A38 完成状态和恢复到 A39 销售明细统计表的单一下一步
`evidence/260720-a39-sales-details-current-browser-regression.md` - A39 双端 77 条、11 类筛选、7 个订单状态、43 个业务列、XS202414 五条同值及导出任务 fresh 浏览器证据
`workflow/260720-a39-sales-details-continuation.md` - A39 完成状态和恢复到 A40 出运明细统计表的单一下一步
`evidence/260720-a40-shipping-details-current-browser-regression.md` - A40 双端 27 条、14 类筛选、4 个状态、49 个业务列、CY20246 五条同值及导出任务 fresh 浏览器证据
`workflow/260720-a40-shipping-details-continuation.md` - A40 完成状态和恢复到 A41 员工业绩统计表的单一下一步
`evidence/260720-a41-employee-performance-current-browser-regression.md` - A41 双端 5 人和 12 项统计、查询/刷新/导出、八项合计缺口修复及 fresh 浏览器回归证据
`workflow/260720-a41-employee-performance-continuation.md` - A41 完成状态和恢复到 A42 客户回收站的单一下一步
`evidence/260720-a42-customer-recycle-current-browser-regression.md` - A42 双端 11 类查询、18 个业务列、字典/人员显示、恢复闭环、彻底删除入口收敛和客户数据范围修复证据
`workflow/260720-a42-customer-recycle-continuation.md` - A42 完成状态和恢复到 A43 产品回收站的单一下一步
`evidence/260720-a43-product-recycle-current-browser-regression.md` - A43 双端 7 类查询、20 个业务列、分类/单位/人员显示、图片渲染、恢复回删闭环和产品数据范围修复证据
`workflow/260720-a43-product-recycle-continuation.md` - A43 完成状态、图片文件 404 风险和恢复到 A44 采购订单回收站的单一下一步
`evidence/260720-a44-procurement-recycle-current-browser-regression.md` - A44 双端选择恢复、13 个业务列、11 列排序、删除/恢复/应付闭环、付款删除拒绝和采购数据范围修复证据
`workflow/260720-a44-procurement-recycle-continuation.md` - A44 完成状态、采购派生边界和恢复到 A45 销售订单回收站的单一下一步
`evidence/260720-a45-sales-recycle-current-browser-regression.md` - A45 双端 22 列、排序、空选择、销售恢复/应收重建/重新删除闭环、采购依赖删除拒绝和库存出库字段修复证据
`workflow/260720-a45-sales-recycle-continuation.md` - A45 完成状态、下游依赖和恢复到 A46 模板管理的单一下一步
`evidence/260720-a46-template-current-browser-regression.md` - A46 源站模板合同、权限/自定义类型/排序修复、真实上传 CRUD、查看下载、清理和 PDF 预览能力边界证据
`workflow/260720-a46-template-continuation.md` - A46 完成状态、文件预览边界和恢复到 A47 服务商管理的单一下一步
`evidence/260721-a47-service-provider-current-browser-regression.md` - A47 源站/当前服务商查询、列、排序、25 项属性配置、完整 CRUD、自定义字段、寄样/出运选择器回读、引用删除保护和清理证据
`workflow/260721-a47-service-provider-continuation.md` - A47 完成状态、受引用历史重复主档边界和恢复到 A48 装运港口的单一下一步
`evidence/260721-a48-loading-port-current-browser-regression.md` - A48 源站/当前装运港按钮、折叠查询、列、七列排序、完整 CRUD、报价/销售/出运选择器回读、引用删除保护和清理证据
`workflow/260721-a48-loading-port-continuation.md` - A48 完成状态、共享字典与出运表单修复和恢复到 A49 目的港口的单一下一步
`evidence/260721-a49-destination-port-current-browser-regression.md` - A49 源站/当前目的港完整 CRUD、七列排序、报价/销售/出运选择器回读、引用删除保护和清理证据
`workflow/260721-a49-destination-port-continuation.md` - A49 完成状态和恢复到 A50 收汇方式的单一下一步
`evidence/260721-a50-receipt-method-current-browser-regression.md` - A50 源站/当前收汇方式 CRUD、六列排序、报价/销售回读、模型边界、引用删除保护和清理证据
`workflow/260721-a50-receipt-method-continuation.md` - A50 完成状态和恢复到 A51 价格条款的单一下一步
`evidence/260721-a51-trade-term-current-browser-regression.md` - A51 源站/当前价格条款 CRUD、默认 CIF/FOB 顺序、查询排序、报价/销售回读、初始化与排序根因修复、引用删除保护和清理证据
`workflow/260721-a51-trade-term-continuation.md` - A51 完成状态和恢复到 A52 币种的单一下一步
`evidence/260721-a52-currency-current-browser-regression.md` - A52 源站/当前币种三字段 CRUD、查询排序、报价/销售回读、三类引用删除保护、汇率快照边界和清理证据
`workflow/260721-a52-currency-continuation.md` - A52 完成状态和恢复到 A53 销售订单状态的单一下一步
`evidence/260721-a53-sales-status-current-browser-regression.md` - A53 源站/当前 7 条状态顺序颜色、完整临时数据 CRUD、三字段查询、颜色存储列根因修复、状态机边界和清理证据
`workflow/260721-a53-sales-status-continuation.md` - A53 完成状态和恢复到 A54 采购订单状态的单一下一步
`evidence/260721-a54-purchase-status-current-browser-regression.md` - A54 源站/当前 5 条状态顺序颜色、完整临时数据 CRUD、三字段查询、采购事实边界和清理证据
`workflow/260721-a54-purchase-status-continuation.md` - A54 完成状态和恢复到 A55 结算账户的单一下一步
`evidence/260721-a55-settlement-account-current-browser-regression.md` - A55 双端结算账户查询、列、CRUD、唯一默认、币种映射、排序刷新、销售收款选择器、引用删除保护和清理证据
`workflow/260721-a55-settlement-account-continuation.md` - A55 完成状态、审计时间边界和恢复到 A56 付款类型的单一下一步
`evidence/260721-a56-payment-type-current-browser-regression.md` - A56 双端付款类型 7 条基线、CRUD、查询重置、排序、销售付款下拉回读和引用删除保护证据
`workflow/260721-a56-payment-type-continuation.md` - A56 完成状态、付款计划语义边界和恢复到 A57 收款类型的单一下一步
`evidence/260721-a57-receipt-type-current-browser-regression.md` - A57 双端收款类型 4 条基线、CRUD、查询排序、销售收款下拉、退税分流和引用删除保护证据
`workflow/260721-a57-receipt-type-continuation.md` - A57 完成状态、历史值兼容与退税语义边界，以及恢复到 A58 运输方式的单一下一步
`evidence/260721-a58-transport-mode-current-browser-regression.md` - A58 双端运输方式 2 条基线、CRUD、查询排序、销售/出运选择器回读、引用删除保护和清理证据
`workflow/260721-a58-transport-mode-continuation.md` - A58 完成状态、业务引用删除保护和恢复到 A59 基础设置的单一下一步
`evidence/260722-a59-system-settings-current-browser-regression.md` - A59 源站/当前 13 个公司字段、真实 LOGO multipart 上传与清理、11 组编号默认值、保存校验及租户数据恢复证据
`workflow/260722-a59-system-settings-continuation.md` - A59 完成状态、文件生命周期边界和恢复到 A60 组织机构的单一下一步
`evidence/260722-a60-department-current-browser-regression.md` - A60 源站组织树/类型契约、当前完整树、编辑回读、循环与引用删除保护及租户数据恢复证据
`workflow/260722-a60-department-continuation.md` - A60 完成状态、数据范围引用边界和恢复到 A61 角色权限的单一下一步
`evidence/260722-a61-role-current-browser-regression.md` - A61 源站角色/权限契约、超级管理员保护、普通角色权限回读、目录上限和清理证据
`workflow/260722-a61-role-continuation.md` - A61 完成状态、角色权限消费者边界和恢复到 A62 用户管理的单一下一步
`evidence/260722-a62-user-current-browser-regression.md` - A62 源站/当前用户契约、密码安全、真实头像、租户绑定、禁用会话、登录日志权限和清理证据
`workflow/260722-a62-user-continuation.md` - A62 完成状态、用户安全与审计边界，以及图谱 A01-A62 全部完成的收尾记录
`evidence/260723-a63-shipping-create-form-current-browser-regression.md` - A63 出运新增入口、默认待出运量、数量派生联动和合计行的源站/当前可见浏览器对照及修复证据
`workflow/260723-a63-shipping-create-form-continuation.md` - A63 出运新增表单续跑状态、调用链、修复结论和下一步
`workflow/260723-a63plus-security-and-known-differences-continuation.md` - A63 后安全与已知差异续跑完成记录；销售付款动态撤权、产品数据范围、批量采购、tenant 25/26 双向隔离和历史图片失效数据修复均已闭环，源站销售行利润入口以外部 `SOURCE-BLOCKED` 终态记录
`evidence/260723-a63plus-sales-payment-permission-current-browser-regression.md` - 销售付款旧表单撤权 HTTP 403、无写入回读及销售行编辑/删除动作裁剪证据
`evidence/260723-a63plus-product-recycle-scope-current-browser-regression.md` - 产品回收站全部数据旧行恢复被拒、仅本人刷新为 0 及统一实体数据范围证据
`evidence/260723-a63plus-batch-procurement-source-parity-browser-regression.md` - 源站/当前批量采购逐字段对照、零数量默认、默认供应商关系价 300、入口与包装物流列修复证据
`evidence/260723-a63plus-tenant25-26-isolation-current-browser-regression.md` - tenant 25 历史套餐续期，以及客户列表/详情/联系人写入、产品回收站恢复和导出任务下载的 tenant 25/26 双向租户隔离证据
`evidence/260723-a63plus-product-image-lifecycle-browser-repair.md` - A11-IMG 历史测试文件被清理但软删除记录仍引用旧路径的根因、可见 UI 数据修复和重新回收站回读证据
`evidence/260723-source-sales-profit-entry-browser-blocker.md` - 源站销售行利润入口账号权限、HTTP 客户端拦截与旧 TLS 阻塞的最终可见浏览器记录
`evidence/260723-a42-a44-recycle-low-permission-browser-regression.md` - A42/A44 仅本人回收站列表 0 条、真实客户/采购 guessed-ID 恢复失败及测试清理证据
`evidence/260723-a45-sales-recycle-dependency-browser-regression.md` - A45 销售付款缺口修复、无下游删除恢复，以及付款/收款/采购/出运依赖拒绝证据
`evidence/260723-a46-template-content-preview-browser-regression.md` - A46 源站 PDF.js 与当前浏览器内工作簿内容预览对照、历史文本 XLS 中文兼容证据
`workflow/260723-a42-a46-remaining-parity-continuation.md` - A42/A44 权限、A45 复杂依赖、A46 内容预览剩余项收尾记录
`evidence/260722-section6-sales-payment-purchase-detail-browser-regression.md` - 第 6 节销售付款关联采购详情源站/当前逐字段对照、只读模式修复和浏览器回归证据
`evidence/260722-section6-sales-outbound-parent-browser-regression.md` - 第 6 节销售单出库父级关联临时正向创建、抽屉回读、删除清理和数量恢复证据
`workflow/260722-section6-association-continuation.md` - A01-A62 后第 6 节非菜单关联页续跑状态与单一下一步
`evidence/260718-export-notification-dynamic-route-browser-regression.md` - S-43 导出通知按权限标识解析动态菜单路径的修复、原按钮回归，以及任务 169 完成 27 行并真实下载的浏览器证据
`evidence/260718-inventory-audit-import-browser-regression.md` - S-44 库存盘点真实 CSV 文件选择/multipart 上传、导入备注丢失修复、详情回读、页面删除和库存恢复证据
`evidence/260718-inventory-pending-outbound-date-filter-browser-regression.md` - S-45 待出库历史日期真实日历选择、精确筛选请求、唯一结果和重置恢复证据
`evidence/260718-sales-finance-voucher-upload-browser-regression.md` - S-46 销售付款/收款真实图片上传、multipart 保存、编辑预览、文件类型拒绝、页面删除和附件清理证据

## 全局重要记忆
- 页面对齐优先级：功能一致性 > 风格一致性 > 代码重构。
- 数据库变更必须走代码迁移 provider，不使用 SQL 文件。
- 当前本地后端验收端口为 `8781`，唯一业务前端入口为 `http://127.0.0.1:3016/#/auth/login`；旧 `/app/admin#` 与 `/admin/*` HTML 入口已下线。
- 旧 R5/R6 文档只能作为历史线索；当前完成标准以源站 fresh 行为证据、本地 8781 fresh 证据和 DB 幂等同步证据为准。
- 源站现网只读：收付款、入库、出库、恢复等写动作不得在源站确认提交；只能采集入口、字段、确认文案和请求意图。
- 2026-06-10 源站 fresh 新页面导航会跳转 `login?isLogin=0`；当前只能复用已打开的源站业务页签做只读采集，62 页源站动作合同仍需恢复登录会话后继续补齐。
- 2026-06-10 本地 8781 已形成 62 页只读动作合同矩阵，控制台按只读页验收，其余 61 页记录可见动作和请求意图；后续源站恢复登录后按同一矩阵补 fresh 对照。
- 2026-06-23 Art Design Pro 改版目标已调整为 Vue 唯一前端、token 上下文认证、后端纯 API；后续不要再以 session 登录、旧 view、Layui 页面或 iframe fallback 作为新后台目标方案。
