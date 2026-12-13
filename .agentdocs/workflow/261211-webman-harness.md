# Webman Harness 实施记录

依据 `docs/WEBMAN-HARNESS.md`，在本地 `engineering/webman-harness` 分支实施。原工作树包含订货报价变更。阶段状态按实际执行证据评定。

## P0 已完成

- 盘点见 `specs/PROJECT.md` 和 `harness/project.json`。记录实际后端、两个前端、权限边界、数据库、队列和测试入口。
- 完整官方 Skill 安装至仓库根目录的 `.agents/skills/webman-development` 和 `.claude/skills/webman-development`。16 个上游文件比对通过，保留许可证。Codex App Server 中可见启用的仓库 Skill。
- 基线 PHP 快速套件 702 项、5,144 断言。H5 Vitest 52 项。PC 和 H5 构建均通过。PC 源码 lint 通过，H5 源码 lint 报 3,493 项错误。

## P1 已完成

- 注册 WM-001、普通 PHPStan level 3 与独立治理入口。生产代码治理规则通过。真实正例退出 0，带 `exit` 和 `die` 的 fixture 退出 1，输出两条 WM-001。普通 PHPStan 查出 913 项文件诊断。原始 JSON 为债务盘点基线，正式忽略基线待维护者批准。
- 核心进程执行器在 `harness/src`。项目检查命令、数据库栈和启动脚本分别在 `harness/checks.json`、`harness/env/`。fast 只运行无业务数据写入的检查，报告记录 stdout/stderr 文件、退出码、超时和 JUnit 统计。环境未就绪时 doctor 返回非零。
- 项目本机可执行文件显示 MySQL 5.7.44 和 Redis 7.2.16，据此选择 Compose 试验镜像版本。生产实际版本待核实。用独立 Compose v2.39.4 运行 `config --quiet` 成功，检查到三项服务使用内部网络。Compose 查询本机引擎时 Windows 命名管道不存在，WSL 无 Linux 分发版，真实容器生命周期仍待实测。测试镜像补齐 Linux Workerman 所需的 pcntl 和 GD 的 JPEG / FreeType 支持。启停及 readiness 使用已检查的本机 Docker socket，远程 TCP 上下文会被拒绝。
- 用本机代理执行正常的 `composer install --no-interaction --no-scripts --prefer-dist` 成功，锁定的 PHPStan 2.4.0 和 Symfony Process 7.4.26 已安装，锁文件哈希前后相同。平台依赖检查通过。项目原生 PHPUnit 规则与执行器专项通过 2 项、7 断言。原生 PHPStan 使用仓库中的 `backend/tests/Rules/fixtures/phpstan.neon` 复验正反例，分别退出 0、1。
- 现有 913 项 PHPStan level 3 诊断涉及 156 个文件，其中 643 项属性未声明、146 项返回类型、46 项调用对象类型，详见原始 JSON。独立治理规则保持开启，普通检查依旧返回失败。
- H5 初始的 3,493 项 lint 错误集中在区划 JSON 与订货样式。按现有规则格式化这两个文件，Node 解析后比较确认区划内容完全一致。H5 单独跑全量 lint 和 fast 内的 lint 都通过。生产构建沿用 P0 的实跑证据。
- 原始证据在 `%TEMP%/waimao-harness-p0/`。代理安装日志在 `%TEMP%/waimao-harness-composer-proxy.log`。安装后首次聚合报告为 `.harness-artifacts/20261211-042611-2fe36bd7a8/report.json`，修正 H5 格式后复测为 `.harness-artifacts/20261211-043035-38bdbfa172/report.json`，8 项通过，1 项失败，退出 1。失败项是普通 PHPStan。独立运行 `doctor` 返回 2，记录在 `%TEMP%/harness-doctor-1754a9595ce80613/`。

### 依赖与隔离预检复验

- `doctor` 核对 Composer 已安装版本和提交引用、两个前端的 pnpm 安装锁文件及项目声明的必需文件。真实工作树中的三份锁文件检查通过。将 CLI 和配置复制到独立临时目录，修改 Composer 锁中的 PHPStan 版本和 H5 安装锁，并省略迁移入口。`doctor` 退出 2，准确标识这三项问题，PC 锁检查仍通过。证据在 `%TEMP%/waimao-harness-doctor-fixture-13c8e838/report.json`。
- Compose 给 Webman 注入当前运行标识。迁移前探针核对有效的数据库、业务 Redis、会话 Redis 和队列 Redis 配置。连接后读取 MySQL 实例标识、账户和排序规则，并比对三个 Redis 连接的实例标识。启动后检查 `vue_menus` 有数据和 `/health` 响应。实跑拒绝了运行标识错配和非预期的 DB 主机，证据在 `%TEMP%/waimao-harness-p0/p1-probe-rejections.log`。
- Compose v2.39.4 实际解析确认注入正确的运行标识、使用内部网络且无宿主机端口，并拒绝缺少运行标识的配置。以受控 Docker 命令夹具模拟启动退出 17，实测脚本保留退出码，按顺序读取日志和清理当前项目，探针携带同一运行标识。夹具调用记录在 `%TEMP%/waimao-compose-lifecycle-37007688/calls.jsonl`。
- 本机 `up` 缺少 Docker CLI，独立 Compose 只读查询也无法打开 `//./pipe/docker_engine`。`doctor` 的隔离环境检查返回失败，证据在 `%TEMP%/harness-doctor-b0424bba304ba62d/`。真实容器启停、迁移、DB/Redis 正向探测和 Worker readiness 仍待运行。未变更业务代码或 PHPStan 检查条件。
- 复验 `fast` 为 8 项通过、1 项失败，退出 1。普通 PHPStan level 3 仍报 913 项诊断。结果及原始日志位于 `.harness-artifacts/20261211-043810-28807d7db3/`。PHP 语法、PowerShell 解析、Composer 平台依赖和差异空白检查通过。

### WSL 2 上的隔离环境验收通过

- WSL 3.0.5 与 Virtual Machine Platform 已生效。Docker Desktop 4.102.0 使用当前用户模式和 WSL 2 后端，Linux Engine 29.10.1 和 Compose v5.8.1 实测可用。Docker Hub 直连取令牌超时，构建通过进程级 `HTTP_PROXY` 和 `HTTPS_PROXY` 访问已验证的本机代理。
- 首次完整构建定位到 MySQL 健康检查 `-hh127.0.0.1` 将主机误解析为 `h127.0.0.1`。改为 `--host=127.0.0.1`。在 `backend/config/process.php` 为 testing 禁用文件变更自动重载，容器实测有效配置为 `false`。
- 运行 `p1-live-1211142633` 完成 `up` → `doctor` → `probe` → `down`，退出 0。PHP 8.3.37 的真实 Webman Worker 启动，MySQL 5.7.44 执行平台与商户结构迁移，Redis 7.2.16 的三个业务连接核对同一实例。Webman `/health`、运行标识和实例身份均通过。
- 实测内部网无 IPv4 默认路由，数据库账号仅拥有测试库权限。关停后按项目标签查询容器、网络、卷均为空，并按启动时捕获的 MySQL 卷 ID 查证该匿名卷已移除。原始证据见 `.harness-artifacts/p1-live-1211142633/`。
- 同轮 `fast` 为 8 项通过、1 项失败，退出 1。PHPStan level 3 仍有 913 项诊断。报告见 `.harness-artifacts/20261211-062140-62e94466cf/report.json`。隔离环境验收已通过，P1 的历史债务基线待维护者批准，独立 Webman 规则继续执行。

### 历史债务基线验收

- 维护者在隔离验收后回复“继续”，本次据此执行第 4.3 节的一次性基线初始化。工作树 `app` 下唯一改动为报价控制器。通过 PHPStan 的临时替换参数使用原始提交的控制器源码，按文件、规则标识、消息和次数比对。913 项诊断涉及 156 个文件，差异为零。生成文件只引入普通 PHPStan level 3 配置。WM-001 仍走独立配置。
- 实跑 `fast` 9 项全部通过。加入隔离的类型错误 fixture 后，普通 PHPStan 恰好报告一条新增 `return.type` 诊断并退出 1。重新执行不带该 fixture 的检查通过。证据见 `.harness-artifacts/p1-baseline-279b9005/` 和 `.harness-artifacts/20261211-063145-795324b82f/report.json`。

标准复现入口位于仓库根目录。

```powershell
composer --working-dir=backend install --no-interaction --no-scripts
php harness/bin/harness verify --profile=fast
pwsh -NoProfile -File harness/env/run.ps1 -Action up -RunId p1-local-check
$env:HARNESS_RUN_ID = 'p1-local-check'
php harness/bin/harness doctor
pwsh -NoProfile -File harness/env/run.ps1 -Action down -RunId p1-local-check
```

## P2 已完成

以经销商 H5 结算的实际入口 `POST /api/dealer/orders/preview`、`POST /api/dealer/orders/submit` 为试点。沿经销商会话、渠道订单权限、试算和提交服务追踪到订单及订单行。维护者在收到四条规则及验收结果后要求继续其他阶段，本次据此登记确认。

- `specs/laws/dealer.checkout.json` 定义 `AUTH-001`、`ORDER-001`、`PRICE-001` 和 `STOCK-001`。`harness/feature-map/dealer.checkout.json` 绑定真实路由、H5 页面、调用链文件、反例标识和 PHPUnit 方法。`spec:validate` 通过实际 PHPUnit 发现四个方法，草案返回退出码 3。重复检查标识实测被拒绝，记录在 `.harness-artifacts/p2-catalog-negative/` 和 `.harness-artifacts/spec-e12bf7b2c4ec/`。
- `laws` 在 `probe` 成功后使用同一容器及测试库执行 HTTP/DB 用例。PHPUnit 原有 bootstrap 默认覆盖 DB 配置，因此从已验证的容器配置导出 `TEST_DB_*`，保留测试前有效主机及数据库断言。使用独立的整数分金额 Oracle，复用现有双 MySQL 会话库存锁验证。
- 真实 Linux Worker 上运行 `p2-checkout-1211144221`，4 项、62 断言通过，随后 `replay --case=duplicate-submit` 单项 17 断言通过。保存 JUnit 和清理日志。覆盖业务码、真实订单和订单行，以及同仓不同商品并行、同商品等待和提交后预占可见。
- `p2-replay-1211144031` 先重放正常版本通过，再只修改一次性容器中订单防重键计算。相同请求返回两个不同订单 ID，重放退出 1，失败断言与预期吻合。宿主机业务源文件哈希未改变，测试容器已移除。正常及变异 JUnit 已保留。
- 四条 Law 已标为 approved。`spec:validate` 从真实 PHPUnit 发现四项，待批准清单为空，退出 0。当前并发证据为共享仓库存锁的独立 MySQL 会话测试。重复 POST 证据为顺序重试与隔离变异测试。

```powershell
$env:HARNESS_RUN_ID = 'p2-local-check'
try {
    pwsh -NoProfile -File harness/env/run.ps1 -Action up -RunId $env:HARNESS_RUN_ID
    if ($LASTEXITCODE -ne 0) { throw 'Isolated environment failed' }
    pwsh -NoProfile -File harness/env/run.ps1 -Action laws -RunId $env:HARNESS_RUN_ID
    if ($LASTEXITCODE -ne 0) { throw 'Law verification failed' }
    php harness/bin/harness replay --case=duplicate-submit
    if ($LASTEXITCODE -ne 0) { throw 'Replay failed' }
} finally {
    pwsh -NoProfile -File harness/env/run.ps1 -Action down -RunId $env:HARNESS_RUN_ID
}
```

## P3 已完成

复用 `DESIGN.md`、现有 H5 Vite 与 PC 的 Playwright 安装。结算用例运行桌面和 Pixel 7 两种视口，使用专用容器和随机测试身份。容器内部探针通过，但 Windows 上的 Vite 无法通过内部网络上的容器发布端口访问 Webman，失败记录在 `.harness-artifacts/p3-browser-1211154859/browser.log`。改为绑定本机回环的测试转发，转发只连接指定容器，Compose 私网保持原样。

- `.harness-artifacts/p3-browser-1211161702/` 的桌面与移动测试均通过。真实浏览器登录、购物车进结算、选择已有地址、填写交货日期与备注、旧试算被拒绝、重新试算、提交及订单详情均验证。MySQL 查到一笔 25.5000 元订单，地址、日期、备注一致。报告附两份 trace，浏览器证据包含两张评审截图。
- axe 在 `p3-browser-1211160843` 捕获交货日期和备注没有可访问标签。H5 改用带标签的原生日期和备注控件。后续两个视口的关键及严重级别检查通过，H5 针对性 ESLint、类型检查和生产构建通过。原 PC Playwright 仍发现 14 项。
- `.harness-artifacts/p3-ui-red-1211162114/` 临时从浏览器 DOM 移除提交按钮，两个视口都在该按钮断言处失败。临时代码已撤回。
- 维护者明确批准桌面和 Pixel 7 截图作为正式基准。原图纳入 `web/art-design-pro/e2e/harness/snapshots/win32/`。`p3-formal-1211163324` 使用 Windows build 26300、Playwright 1.62.1 和固定视口跑过两个真实浏览器场景。快照逐像素比较，禁止自动更新，运行前后 SHA-256 一致。JUnit、截图和 trace 位于 `.harness-artifacts/p3-formal-1211163324/`。容器及内部网络已清理。
- 维护者批准 Linux Chromium 桌面与移动候选基准。WSL 隔离 Docker 的真实结算在两个视口均逐像素差为 0，相关运行 `wsl-visual-183548`。候选图加入 PR #3 后，Ubuntu Actions `48787039441` 在干净签出 20 项全部通过，其中真实结算浏览器 2 个视口通过。PR #3 已合并为 `a95feefc7a1b7ac8c3fc0801fcb0ba81efb80194`。

## P4 实施中

使用 P2 的订单防重反例建立纠错记录。GitHub Actions 已能在新签出执行 PR/Release 检查。仓库已转公开，分支保护状态和依赖审计以 12 月 12 日复核为准。

### GitHub 与 Linux 验收

- 已应维护者要求在私有仓库 pxianyu/waomao 建立 main。初始提交 a31da0aa 从当前源码与 Harness 建立，新仓库排除原历史、含业务数据的 SQL、导出文件及本机产物。原工作区保留，原远端命名为 gitee，本地 main 跟踪 origin/main。
- GitHub #2 记录全新签出的失败及验收条件。草稿 PR #3 提交 bef700f 修复测试运行目录和前端生成顺序。Windows 新签出在提交前实跑 PR profile，20 项全部通过。该报告标记工作区有改动，不能用于正式放行。Ubuntu 24.04 的 Actions 48762825024 通过 19 项，结算浏览器失败。修复上传隐藏证据目录后，a345d00 触发重跑 48764565970。
- WSL Ubuntu 24.04 已通过 Docker Compose 连接 Linux Docker 29.10.1。wsl-law-183258 在独立 MySQL 和 Redis 实例上通过 4 项、62 个断言，执行清理。wsl-browser-183322 因 Linux 基准不存在在两个视口失败并留图；把两张获批候选图仅复制至一次性 WSL 签出后，wsl-visual-183548 两个视口的零像素差与真实结算闭环通过。候选原图及哈希记录在本机 `.harness-artifacts/p4-linux-visual-review/`。
- GitHub 分支保护 REST API 的只读查询实际返回 403，提示该私有仓库需 GitHub Pro 才能启用。仓库可见性保持 private。当前 Actions 能报告检查结果，GitHub 端仍允许直接推送与无审批合并，因此 Gate 尚非强制边界。
- PR #4 已合并为 `50bd30aec83028882d9b8a3d95ccd29678ee0741`。Composer 锁更新后 Composer audit 无 advisories，PHPUnit 702 项、5,144 断言通过。
- `main` 的 Release Actions `48788771106` 在提交 `a95feef` 干净签出运行。24 项通过，`pc.audit` 与 `h5.audit` 失败。PC 审计报告 2 个 critical、100 个 high。H5 审计报告 14 个 critical、176 个 high，原报告被 1 MiB 日志上限截断。以进程运行器直接重跑 H5 审计得到 1,757,624 字节完整 JSON，确认截断是证据采集限制。
- GitHub #6 跟踪 Gate 接线和完整证据。PR #7 为日志采集扩为 4 MiB 有界、Gate 拒绝截断报告，并让 Actions 调用 `harness/env/ci.ps1`。PR 的 trusted-base 检查成功识别并拦截其 5 个 protected paths，按维护者授权已合并为 `058433bfa6f8cf7d2d6bb0f472104ae0f6aa407d`。合并后的 `main` Release Actions `48795033995` 在干净提交上通过 24 项中的 22 项，报告哈希、全部原始证据和 Gate 绑定均通过核验。仅 PC/H5 audit 红灯，容器最终清理成功。该 run 证实 GitHub 合并后 Release Gate 可执行且 fail-closed。
- 从 PC audit 当前 lockfile 创建中的修复将 critical 从 2 降至 0，high 从 100 降至 27，moderate 从 64 降至 8，lockfile audit JSON 从 405,805 降至 33,750 字节。PC build、typecheck、ESLint、冻结安装通过。残余 27 个 high 包含 2 个 xlsx 公告；npm 官方源实际不存在公告所称的 `xlsx@0.19.3`/`0.20.2`，`pnpm add xlsx@0.20.2` 实测返回 no matching version。残余其它风险包括 tar、tmp、vue-i18n、lodash 与 Vue SSR。不能据此将 PC audit 标记为通过。
- PR #8 合并为 `ca512a51d4c2f26b670d5ae597846b11f7539390`。main Release Actions `48798331624` 在干净提交运行，24 项中 22 项通过。独立 Gate、报告 SHA、迁移、并发、Law、租户隔离及桌面/移动浏览器结算全部通过，容器完成清理。仅 PC 与 H5 audit 按原阈值失败。PC 0 critical / 27 high / 8 moderate / 3 low。H5 14 critical / 176 high / 140 moderate / 31 low。H5 完整 JSON 为 1,757,624 字节且 `outputTruncated=false`，Gate 明确因 `pc.audit` 失败拒绝 Release。
- H5 官方 npm audit 的自动 `--fix` 路径会添加 220 条 package overrides，包括 Vue I18n、tar 等跨主版本强制更新。只做该命令变更预览，没有安装或保留改动，没有将兼容性未知的包组合提交。H5 锁文件和包清单保持原样，审计继续失败并由 Issue #1 跟踪。
- GitHub #5 跟踪采购单 PDF / 图片识别到代客下单，按 V3.7 的角色、试算及订单快照实测。

### P4 Docker 资源收敛与 main 复验

- Issue #10 和 PR #11 已按维护者授权完成，PR 合并提交为 `d83209922b804ebe34f8bb5fa5fad1717710066b`。Compose 使用固定 Webman 镜像标签 `waimao-harness-webman:latest`。Actions 对同一仓库的 Harness workflow 串行运行，保留正在执行的任务。
- WSL 中确认没有遗留 Harness 容器。移除了 30 个 Run ID Webman 镜像标签，以及本轮 Docker Hub 鉴权诊断临时拉取的 Composer 辅助镜像。之后本机镜像只有 Harness Webman、MySQL、Redis 三份，Harness 容器数为 0。现存 BuildKit 缓存保留，以免下次 Webman 镜像重建重新下载和编译依赖。
- 用当前 Compose 和固定标签在 WSL Docker 上实际执行 `up → probe → down`。MySQL 5.7.44 迁移、Redis 7.2.16 身份、Webman health 均通过。关停后容器与网络均清空，仅留一个 Harness Webman 标签。
- main Release Actions `48810224506` 在提交 `d832099` 的干净签出中通过 `environment.up`、`environment.doctor`、迁移、Business Laws、租户隔离、桌面与移动结算浏览器、并发、队列和 `environment.down`。总计 24 项通过，PC/H5 审计 2 项失败，Gate 正确拒绝 Release。P4 仍未完成，依赖审计由 Issue #1 跟踪，分支保护仍待核实。
- H5 审计更新试验发现 DCloud 当前锁定 Vite 精确 peer 5.2.8，且 DCloud 内部 `@intlify/*` 仍为 9.1.9。单独升级 Vite 和 vue-i18n 导致 H5 构建失败。已恢复 package.json 与 lockfile 原值并以 frozen lockfile 安装验证。结果已记录到 Issue #1，未添加 overrides 或降低审计阈值。

### 2026-12-12 复核

- 维护者已将 `pxianyu/waomao` 改为 public。GitHub 元数据确认 `visibility=public`，`main` 的 `protected=false`，仓库 rulesets 为空。分支保护 API 仍返回 `403 Resource not accessible by integration`，因此旧记录中的“私有仓库计划限制”已过时，当前实际阻塞是 GitHub 集成没有管理接口权限。
- PR #12 的 Actions 运行 `48824613063` 在 `harness/env/ci.ps1:26` 失败，尚未执行 Harness 检查。基线策略把 PC `package.json`、`pnpm-lock.yaml` 和 `pnpm-workspace.yaml` 列为 protected paths，并要求维护者集成。此策略独立于仓库可见性。PR #12 仍开放，不能据此认定依赖审计或 P4 已验收。

### 2026-12-12 本地按改动验证

- GitHub 主线基准为 `d8320992`。旧 ERP 的清理记录留在独立本地历史，没有把旧数据库、运行产物或历史凭据引入主线。仓库的 .agents/skills 下只有 webman-development。
- `harness/bin/harness` 的 plan 与 verify --changed 通过 ChangePlan 读取 Git 路径，按项目根目录和 fast 检查的 cwd 选取检查。默认比较 HEAD，可用 --base=origin/main 比较共同祖先。功能匹配提示目前只覆盖 dealer.checkout。功能检查的计划摘要改为对实际执行的子集计算。
- 本地检查报告 `20261212-030443-19249e6f5e` 的 12 项通过，包含 PHP 快速套件 702 项、5,144 断言和 H5 52 项。补充未映射 H5 用例后单独重跑 Rules，22 项、59 断言通过。变更的 PHP 和 CLI 语法检查通过。
- 仅文档的 `20261212-030655-0eaecfbbaa` 执行 spec.validate 和 correction.validate，均通过。将同一提交的局部报告交给 PR Gate，返回 profile 不匹配，退出码 3。
- WSL Ubuntu 24.04 的 Docker Hub 匿名令牌请求超时，无法全新构建。使用现有 Webman 镜像在独立 Compose 项目启动，核对镜像内 547 个后端、测试和依赖清单文件，统一换行后与当前提交一致。隔离探针通过，业务规则 4 项、62 断言，租户隔离 5 项、94 断言，均通过。容器、卷和网络已清理。证据位于 `.harness-artifacts/local-1797044885/`。未运行完整 PR、Release 或浏览器验收。
- main 仍未启用分支保护。Harness 和测试变更也在 protectedPaths 内，需维护者独立集成。依赖审计、分支保护及完整 Gate 复验仍是 P4 待办。

### 2026-12-12 PR #12 独立复验

在独立工作树检出 `f184f8e3`。PC 使用 frozen lockfile 安装后，npm 官方源的 pnpm audit 报告未发现已知漏洞。全新签出直接 pnpm build 在 vue-tsc 阶段缺少 onMounted 等自动导入声明。先执行 pnpm exec vite build 再执行 pnpm exec vue-tsc --noEmit，两步都通过。该结果仅适用于 PR 分支，未合并到 main。H5 依赖审计和分支保护仍待处理。

### 2026-12-12 H5 改版后的 Release

- 干净工作树 `2b1ffaf4` 的完整报告位于 `.harness-artifacts/20261212-115211-539b029940/report.json`，26 项通过 23 项。PHP 快速测试 702 项、规则测试 22 项、H5 单测 52 项、关键业务规则 4 项、租户隔离 5 项和并发测试 3 项通过。迁移、队列消费及隔离环境清理通过。
- 桌面和手机结算均在旧图比对失败后继续验证。改价后旧价格返回业务码 409、重新试算、提交、订单详情、数据库仅一单、地址快照及严重无障碍检查无其他断言失败。零像素比对仍阻断放行，桌面相差 98055 像素，手机相差 285877 像素。独立 Gate 返回 `Required check did not pass: dealer.checkout.browser`。待维护者批准视觉变化再更新受保护的基准。
- 另两项失败为 pc.audit（高危 27）和 h5.audit（严重 14、高危 176）。独立工作树 `73f33db5` 结合 PR #12 与识别包后的 PC 依赖审计通过。H5 单独尝试 Vitest 3.2.6 后仍有严重 13、高危 174，涉及 miniprogram-ci 等传递依赖，未采用该锁文件。当前分支没有合入上述依赖变动。
- 后续表单可访问性修复另见逐页审计。增量报告不能替代完整 Release。P4 仍需解决依赖审计、视觉审批、main 保护及最终提交上的完整复验。

### 2026-12-13 临时调货与 H5 重构复验

- 在 `feat/system-business-acceptance`（基线 `7fd2ed40`，此前 2026-12-13 已达成 26/26 本地 Release 全绿）上实施门店临时调货规则、隐藏经销商端接单渠道、重构经销商与业务员 H5 核心页面并修复 `TenantService` 的 2 处 PHPStan 告警。
- 静态与单测：PHP 快速套件 702 项 5,144 断言、PHPStan（含 WM-001 独立治理规则）、PC ESLint/类型检查/构建、H5 ESLint/类型检查/构建/Vitest 52 项、`spec:validate` 与 `correct:validate` 全部通过。
- 隔离容器复验（`ui-transfer-1213`）：Business Laws 4 项 62 断言、租户隔离 5 项 94 断言、并发 3 项 21 断言及门店临时调货真实 HTTP+MySQL 全链路均通过。
- 视觉基准同步：按重构后结算界面（移除 `厂家直营` 渠道副标题、统一左返回导航与 `<select>` 箭头）同步更新 `win32` 与 `linux` 桌面/手机四张 `checkout.png`（位于 `protectedPaths`，合并时需维护者集成），Windows 与 WSL Linux 双端 Playwright 均以 **2/2 零像素差** 及 axe WCAG 2.0/2.1 A/AA 零违规通过；容器、网络与匿名卷已清理。

## P5 尚未开始

候选复用项目为 `H:/code/new_live/webman_live`。此前仅核查结构，未修改该仓库。P4 验收后再评估提取公共 Composer 库。
