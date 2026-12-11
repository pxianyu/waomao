# Waimao 工程治理盘点

基准分支 `engineering/webman-harness`，基准提交 `279b9005b031da7cdaa90183ef9e1d42e5770250`。盘点包含工作树中已有的订货报价改动，保留所有既有改动。本文件记录 P0 事实与待复核事项，业务验收规格独立审批。

## 后端

| 项目 | 实际情况与出处 |
| --- | --- |
| 工具链 | 本机 PHP 8.3.23 ZTS、Composer 2.10.3。现有 vendor 通过 `composer check-platform-reqs`。PHP 具备 PDO MySQL、Redis、BCMath、xlswriter、GD、DOM、XML 及 ZIP。版本来源为 `php -v`、`php -m`、`backend/composer.lock`。 |
| Webman | Webman 2.2.5、Workerman 5.2.4、Eloquent 13.45.0、webman/database 2.1.10、webman/validation 2.2.1。业务入口是 `backend/config/route.php`，显式加载 platform、merchant、dealer，默认路由关闭。 |
| 进程 | Windows 入口 `backend/windows.php`，Linux 入口 `backend/start.php`。 `config/process.php` 的 HTTP `eventLoop` 为空，本机无 event 扩展时 Workerman 选择 Select。已安装 Revolt 和 coroutine 依赖。生产实际事件循环和进程覆盖待验证。普通 HTTP worker 数为 CPU 数 × 4，testing 为 1。监听默认 8781，testing 默认 18787。默认绑定所有接口，Harness 需要通过私网或隔离端口映射约束访问。 `config/app.php` 的 `controller_reuse` 为 false。 |
| 数据库 | `config/database.php` 的 mysql 连接由 `DB_HOST`、`DB_PORT`、`DB_DATABASE`、`DB_USERNAME`、`DB_PASSWORD`、`DB_PREFIX` 配置。MySQL，utf8mb4，严格模式，连接池最小 1、最大 5。数据库服务端主版本、实际 SQL 模式及部署连接权限待维护者核实。表以 `app/database/tables/*DataBase.php` 建模。迁移入口为 `php webman waimao:migrate`，平台维护与 CLI 共用 `MenuPermissionSchemaService`。 |
| Redis 和进程 | 部署包含 Redis 会话、业务 Redis、文件缓存与 Redis 队列。 `config/session.php` 读取 `REDIS_*`，`config/redis.php` 与队列插件另有默认连接配置。队列插件配置 8 个消费者进程、5 次尝试和 5 秒重试参数。另有 GatewayWorker 与 Monitor。隔离须覆盖所有连接和进程，并验证队列消费者和外部副作用。 |
| 中间件与响应 | `TokenAuthMiddleware`、`PlatformTokenAuthMiddleware` 和 `DealerTokenAuthMiddleware` 建立各自的身份域。 `CurrentUserContext` 使用请求上下文保存商户身份。 `ApiPermissionPolicy` 与套餐授权、角色授权共同约束商户接口，数据范围另外处理。平台显式执行跨租户操作。经销商子账号按渠道授予能力。 `config/exception.php` 指向 `app/exception/Handler.php`，JSON API 同时检查 HTTP 状态和业务 `code`。 |
| 层次与业务 | 保留 Controller → Service → Repository 或 Model。平台管理套餐、租户和维护。商户管理经销商、商品及定价、报价订单、库存履约、账款、提成工资和系统权限。采购端负责目录、地址、购物车、下单、签收、售后与账单。 `DealerOrderService`、`DealerFulfillmentService`、`SalesOrder`、`DealerFinanceService` 可追溯订单提交、审核、出库、签收与应收的写入点。 |

## 前端

| 应用 | 路径与依赖 | 页面和接口 | 原有检查 |
| --- | --- | --- | --- |
| 管理 PC | `web/art-design-pro`，Vue 3.5.22、Vite 7.1.7、Pinia 3.0.3、Vue Router 4.5.1、Element Plus 2.11.4 | 登录和静态路由从 `src/router` 进入，`MenuProcessor` 消费服务端菜单生成业务路由。请求入口 `src/utils/http`，代理配置为 `VITE_API_URL`、`VITE_API_PROXY_URL`。 | ESLint、`vue-tsc`、Vite build，Playwright 1.62.1，现有用例在 `e2e/`。 |
| 采购端与员工 H5 | `web/h5`，uni-app 3.0.0-5020620260917001、Vue 3.4.21、Vite 5.2.8、Pinia 2.0.36、Wot UI 2.4.0 | `src/pages/dealer`、`src/pages/staff` 和个人中心。经销商和员工会话分别管理。HTTP 拦截器和 Vite 代理使用 `VITE_SERVER_BASEURL`、`VITE_APP_PROXY_ENABLE`。采购端同一前端提供宽屏布局。 | ESLint、`type-check`、`build:h5`、Vitest 3.2.4。 |

两端均使用 TypeScript 和独立 `pnpm-lock.yaml`。实测本机 Node.js 24.16.0、pnpm 11.7.0。H5 manifest 声明 pnpm 10.10.0，本机 11.7.0 提示忽略 package.json 的 pnpm overrides。后续 CI 须明确固定工具链。已有视觉参考位于 `DESIGN.md`、`UIUX.md`、`docs/dms-v3.7/` 和 H5 公共样式。视觉快照仍需独立批准。

## 测试、交付与风险

- PHPUnit 10.5.67。现有套件包括 Unit、Architecture、Feature、Security、Regression、Integration、Http 和 HttpMaintenance。已有测试覆盖路由授权与租户隔离、订单履约、库存与并发、金额、权限菜单、数据迁移维护。测试清单见 `backend/phpunit.xml` 与 `backend/tests/README.md`。P0 起点未安装 PHPStan、Symfony Process 或 Deptrac。
- 既有完整 runner 需要明确的数据库重建及 Redis 清理确认。本机监听上的 MySQL 和 Redis 实例没有当前运行专属资源凭证。既有 HTTP / E2E 入口可能执行写入，专属实例和实际连接校验纳入 P1。现有 `/health` 只返回服务标识，数据库和 Redis readiness 需另行验证。
- 仓库未发现已跟踪的 GitHub Actions、GitLab CI 或 Jenkins 工作流。H5 有 Dockerfile 与 Nginx 配置，生产拓扑、维护者、托管平台分支保护和发布权限待核实。
- 权限隔离、订单快照及履约库存、采购端提交订货作为三个试点。具体幂等键作用域、失败重试语义、哪些履约状态计入统计、审批与视觉基准状态须在 P2/P3 明确。
- 全量 HTTP 上次验收为 2,167 项、407 失败、27 错误、266 跳过，来源为 V3.7 验收记录。P0 仅重跑以下可证明无业务副作用的检查。该旧结果仅作风险线索。

## P0 验收

| 检查 | 结果 | 原始证据 |
| --- | --- | --- |
| `php vendor/bin/phpunit --testsuite Unit,Architecture` | 90 项、284 断言，通过 | `%TEMP%/waimao-harness-p0/phpunit.log`、`phpunit.xml` |
| PC `pnpm run build` | 类型检查和生产构建通过 | `%TEMP%/waimao-harness-p0/pc-build.log` |
| PC `pnpm exec playwright test --list` | 发现 8 个文件中的 14 项 | `%TEMP%/waimao-harness-p0/pc-e2e-discovery.log` |
| H5 `pnpm exec vitest run --reporter=junit` | 52 项通过 | `%TEMP%/waimao-harness-p0/h5-vitest.xml` |
| H5 `pnpm run build:h5` | 生产编译完成 | `%TEMP%/waimao-harness-p0/h5-build.log` |
| PC / H5 `pnpm exec eslint src` | PC 通过。H5 报告 3,493 项错误 | `%TEMP%/waimao-harness-p0/pc-lint.log`、`h5-lint.log` |
| 官方 Skill | 使用官方 ZIP 手动安装，两个项目发现目录 16 个上游文件逐一比对 SHA256，并保留许可证 | Codex App Server 的 `skills/list` 实际返回 repo scope、enabled=true。Claude Code 的项目目录按官方路径放置，客户端发现结果待验证。 |

Skill 固定至官方提交 `de2a23de932638ccd248e2cd96a7691dcfcdd47c`，版本解析来自 `git ls-remote` 返回的 HEAD。[Webman Skill 上游](https://github.com/webman-php/skills/tree/de2a23de932638ccd248e2cd96a7691dcfcdd47c/skills/webman-development)

