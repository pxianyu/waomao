# V3.7 交互与 Apple-inspired H5 设计系统

在项目根目录执行 `python -m http.server 8080`，浏览器打开 `http://localhost:8080/`。直接进入 `http://localhost:8080/showcase.html` 体验交互设计系统；商品编辑入口为 `pages/pc/product-edit.html`。总览仍保留 152 个原有入口（含6个设计变体），另增加 Showcase。新旧 H5 仅切换视觉层，不创建另一套业务数据。Showcase 内的独立组件使用示例数据，不产生真实业务单据；其中业务页面预览加载实际项目 HTML。建议独立端口运行并备份原有演示数据，勿上传真实客户资料。

当前有效需求：`functional-spec-v3.7.md`；审查：`ui-review-v3.7.md`；验证：`test-v3.7.md`。设计令牌位于 `design_system/mobile-design-system-v3.7.json`。测试脚本需要 Python、Playwright、Chromium；当前环境使用源码注入与模拟 localStorage，非真实跨页/生产环境测试。

# V3.6 客户档案、跟进及阶梯价统一维护

项目根目录执行 `python -m http.server 8080`，访问 `http://localhost:8080/`。重点入口：`pages/pc/customers.html`、`pages/pc/follow.html`、`pages/staff/follow.html`、`pages/pc/product-edit.html`。国际资料和拜访已并入既有业务入口；旧链接保留兼容。152 个总览入口。需求以 `docs/functional-spec-v3.6.md` 开头的当前合同为准，测试见 `docs/test-v3.6.md`。建议使用独立端口或备份历史演示数据。

# V3.5 商品表单统一维护

运行项目根目录 `python -m http.server 8080`；打开 `http://localhost:8080/`。直接访问 `pages/pc/product-edit.html`，或商品中心新增/编辑。商品可售范围与阶梯价已并入商品表单，旧独立入口重定向商品中心。完整合同：`docs/functional-spec-v3.5.md`，测试：`docs/test-v3.5.md`。建议用独立端口或备份旧本地数据；生产仍需 Webman 接口实现。

# V3.4 国内业务操作优化版

运行：项目根目录 `python -m http.server 8080`，打开 `http://localhost:8080/`。新增商品目录模板入口 `pages/pc/catalog-templates.html`，普通目录与专属目录入口 `pages/pc/digital-catalog.html`。`catalog-preview.html` 为普通目录的本地分享预览页，不是公网分享服务。沿用旧演示数据键；推荐不同端口测试并备份数据。详细需求以 `docs/functional-spec-v3.4.md` 为准。

# V3.3 操作优化版

运行方法：在项目根目录执行 `python -m http.server 8080`，浏览器打开 `http://localhost:8080/`。保留 V3.2 数据键与旧页面入口；建议测试时使用独立浏览器环境。新版修改集中在 assets/b2b32.js、b2b32.css、locales/en-US.js 及 mobile25.js 的新版表格分页排除规则。

# 渠序 DMS V3.0 · Studio Business

完整交互原型；进入项目根目录执行 `python -m http.server 8080`，浏览器访问 `http://localhost:8080/`。所有独立页面在 index.html 平铺，PC 采购门户可直接进入 `pages/dealer-pc/home.html`。

新增报价单模板：`pages/pc/quote-templates.html`；售后策略：`pages/pc/settings.html`。在报价详情或 PC 报价列表选择发送邮箱，生成真实带附件的 EML 草稿；未接邮件服务，必须由用户在客户端确认发送。

V3.0 继承 V2.9。新增 `assets/revision30.js`、`assets/revision30.css`；经销商 PC 门户修改 `assets/mobile29.js`；业务引擎只针对客户邮箱、报价附件导出、业务配置文案作局部修改。共享模拟数据继续使用原有 localStorage 键。勿输入真实个人数据。

完整需求见 `functional-spec-v3.0.md`（第27章覆盖旧描述）。全量入口检查及回归见 `test-v3.0.md`，原始逐页结果为 `page-audit-v3.0.json`。正式开发采用 Webman / Art Design Pro / unibest + Wot Design Uni；原型不是生产后端或认证系统。


## V3.1

在项目根目录运行 `python -m http.server 8080`，打开 `http://localhost:8080/`。总览可通过语言预览切换全部页面；单端顶部选择器保存该演示账号偏好，H5 我的 → 设置内亦可修改。正式账号及语言偏好跨设备同步、全量文案翻译、商品翻译与单据语言尚需正式开发。详见 functional-spec-v3.1.md、test-v3.1.md。

## V3.2 国际 B2B 功能

普通方式：`python -m http.server 8080`（静态交互、XLSX/CSV/TXT、PDF/EML 生成）。浏览器打开 `http://localhost:8080/`，顶部点击 V3.2 新功能。企业 PC 新增客户商品目录、阶梯定价、询价、数字目录、国际商务资料、授信、商务单据、采购单识别、拜访、自定义属性；员工与采购双端新增相应页面。

如要体验 PDF、图片、复杂 EML 采购单提取，关闭普通静态服务后执行 `python tools/prototype_server.py`，访问 `http://127.0.0.1:8080/`。可选系统依赖：Poppler 的 `pdftotext`、`pdftoppm`；Tesseract 与英文模型 `eng`。缺少工具时提示人工粘贴，未接大模型或真实邮箱。解析服务只绑定本机，不允许公开部署。切换方式建议关闭旧端口服务；两个地址不同 origin，模拟数据不会互通。仅使用虚构演示数据，勿上传真实客户资料。

生产基线：`docs/functional-spec-v3.2.md`（第28章优先）；实际测试：`docs/test-v3.2.md`；原始结果 `render-v3.2.json`、`flows-v3.2.json`、`extract-v3.2.json`。旧 localStorage 键继续沿用以便兼容旧数据，同源同时运行 V3.1 与 V3.2 可能共享演示数据，建议先备份或使用不同端口。所有新页面为模拟交互，不可直接用于正式客户或财务数据。
