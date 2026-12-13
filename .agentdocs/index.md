# 经销商订货系统

## 从哪里继续

- [业务 PRD](../docs/dealer_order_webman_prd.md) 定义厂家、门店、经销商的业务规则和验收条件。[实施记录](workflow/261129-dealer-order-implementation.md) 记录各阶段证据。M0 已核实隔离库，M1～M6 部分验收，M7 等待供应商试点。
- [V3.7 原型](../docs/dms-v3.7/index.html) 与[逐页审计](workflow/261205-v37-page-audit.md) 用来定位操作和角色。152 个入口的首次盘点是历史快照，后续验收看对应日期的记录。功能和业务规则优先，再统一交互与视觉。PC 和 H5 的页面改动都要用真实角色操作并保留浏览器证据。
- [Harness 设计](../docs/WEBMAN-HARNESS.md) 与[执行记录](workflow/261211-webman-harness.md) 定义验证流程。Release 本地全检（26/26）已在 2026-12-13 验证通过；P4 剩余项为 `main` 分支保护开启与最终提交合并放行。
- 经销商默认直营归属（隐藏经销商端接单渠道展示与切换）、门店跨渠道「临时调货」规则与 H5 经销商/业务员核心页面视觉重构见[逐页审计](workflow/261205-v37-page-audit.md) 2026-12-13 记录。
- [#5 采购单识别](https://github.com/pxianyu/waomao/issues/5)，对应 PC 第 136 页和员工 H5 第 140 页。已支持表格、文本、PDF 和图片。两端完成合成样张识别、错误行修正、试算和代客提交。仍需真实脱敏样张验收。

## 日常开发

从最新的 `origin/main` 建任务分支。一次聚焦一个 Issue 的角色、操作和验收条件，先查对应文档段落，再用 CodeGraph 和源码追踪调用链。Webman 代码遵循项目内的 [webman-development](../.agents/skills/webman-development/SKILL.md)。数据库变更走表定义和迁移入口。

在仓库根目录执行以下命令。默认比较当前工作树与 HEAD，包含未跟踪且未忽略的文件。加 `--base=origin/main` 可从共同祖先算起，覆盖分支已提交的改动。

```sh
php harness/bin/harness plan
php harness/bin/harness verify --changed
php harness/bin/harness plan --base=origin/main
php harness/bin/harness verify --changed --base=origin/main
```

只改模块时执行该模块的快速检查，另加规格和纠错登记校验。只改 docs 或 .agentdocs 下的 Markdown 时只跑后两项，文档内容和链接仍需人工核实。改到公共工具或未知目录时执行全部快速检查。没有改动时 plan 返回空清单，verify 拒绝生成通过报告。

`features` 来自已登记路径，目前只覆盖经销商结算。命中后在具备 Docker、前后端依赖及浏览器的环境运行 `php harness/bin/harness verify --feature=dealer.checkout`。其他功能根据验收条件补充定向 HTTP 和浏览器验证。开发端口以实际配置为准，历史本地端口为 8781。隔离测试只使用 Harness 的测试库和 Redis。

本地报告位于 `.harness-artifacts/<runId>/report.json`。PR 和发布仍执行完整的 pr 或 release 检查及独立 Gate。涉及 [protectedPaths](../harness/policy.json) 的改动由维护者独立集成。保留失败证据，不将局部报告用于放行。
