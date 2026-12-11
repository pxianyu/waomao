# Webman Harness：现有 Webman + Vue 3 项目工程治理改造手册

> 版本：V1.0 · 适用对象：已有多个 Webman + Vue 3 项目的开发团队或个人开发者。  
> 用途：作为仓库级实施规格，交给 Codex / Claude Code 等编程 Agent 分阶段落地；不是一个已经发布到 Packagist 的第三方框架。  
> 文档基准：2026-12-11。官方 Webman Skill 核对基准为 `webman-php/skills` 的 `main` 文件树 SHA `de2a23de932638ccd248e2cd96a7691dcfcdd47c`（文件树标识，不是 commit SHA）。

## 0. 实施目标与边界

目标是建立一套可执行、可复用、独立于 AI 模型的工程治理系统。AI 负责实现，人类负责批准正确性标准，自动化系统负责验证并决定是否允许交付。

五个核心组件缺一不可：

| 组件 | 核心职责 | 最小落地产物 |
|---|---|---|
| Webman Rules | 将 Webman 常驻进程、架构、安全及 Vue 3 工程规范变为机器约束 | PHPStan Rules、依赖规则、ESLint 规则及规则自身测试 |
| Business Laws & Oracle | 独立定义业务不变量、状态迁移和可观察行为 | Law 注册表、独立参考模型、真实系统适配器、随机/确定性反例测试 |
| Verification Engine | 统一启动、检查、验证、收集证据和复现失败 | CLI、测试环境适配器、Feature Map、PHPUnit、Playwright、报告 |
| Correction Engine | 将发现的缺陷沉淀成能拦截同类错误的规则和测试 | Correction 档案、失败反例、回归测试、规则更新和复验 |
| Quality Gate | 防止不符合规范的代码合并或发布 | 受保护 CI、独立验收标准、报告校验、非零退出码、审批机制 |

不改变现有项目的业务架构作为前提。不得为了接入 Harness 强制将所有 Controller 改成 DDD、切换 ORM、升级 PHP/Webman、重写 Vue 项目、统一响应格式或替换已有组件库。已有项目可使用 Eloquent、ThinkORM、Pinia、Vue Router、Element Plus 等不同组合；通过项目配置与 Adapter 支持差异。

**强制原则**：

1. Skills 是指导，不是强制执行机制；所有关键规则必须落实到代码结构、数据库约束、测试或 CI。
2. 测试预期不得调用被测实现的计算逻辑。实现和验收标准必须可独立修改、审查。
3. 测试只使用专用隔离环境。生产凭据、真实支付、短信、邮件、队列、直播通知等外部副作用不得进入测试环境。
4. 未运行、跳过、环境异常、零测试或证据缺失不能视为通过。
5. 首期实施先选一个试点项目、三个关键场景（权限隔离、核心业务流程、Vue 页面端到端），再扩展至其他项目；不要求全仓库一次性达标。
6. 旧业务规则不明确时标记 `draft` / `needs-review`，不能由 AI 把当前实现直接宣布为正确规格。

---

## 1. 总体技术架构和跨项目复用策略

```mermaid
flowchart TD
    H[人工批准业务规格与设计标准] --> S[Specs / Laws / Feature Map]
    W[官方 webman-development Skill] --> A[AI Coding Agent]
    K[项目 Harness Skills] --> A
    S --> A
    A --> B[Webman + Vue 3 业务实现]
    S --> O[独立 Oracle / 验收测试]
    B --> V[Verification Engine]
    O --> V
    R[Webman Rules / Vue Rules] --> V
    V --> E[结构化证据及报告]
    E --> G[独立 CI Quality Gate]
    G -->|通过| M[允许合并或发布]
    G -->|失败| C[Correction Engine]
    C -->|新增回归验证| O
    C -->|新增可执行约束| R
    C -->|修复任务| A
```

采用三层模式：

- **公共核心 `webman-harness`**：CLI、配置校验、执行器、报告协议、通用规则、规则测试、Law runner、Gate、Correction 校验器、Skill 模板。最终独立仓库，按 SemVer 版本发布，多个项目共享。
- **技术适配器**：Webman Runtime、Eloquent/ThinkORM 数据库测试适配器、Redis/队列适配器、Vue/Vite/Playwright、CI 平台适配器。公共仓库仅包含可配置实现，不引用任何项目业务类。
- **项目层**：保留在各项目仓库中，包含真实 API、租户策略、状态机、业务 Law、Oracle、UI 基准、Fixtures、环境脚本及历史纠错。禁止公共库依赖具体业务表名、菜单或路由。

首期可将公共代码放入试点项目 `harness/src/`，稳定后提取到自己的 Git 仓库。不要在三个项目分别维护三份核心。跨仓库共享首先考虑普通 Composer dev library（非 Composer plugin，避免自动执行安装钩子）；前端通用验证代码后续可发布内部 npm 包；CI 可复用独立仓库的受保护 workflow。初期允许 Git subtree 等版本化方案，但须固定版本，禁止运行时下载 main 分支执行。

推荐目录（假设后端和 Vue 在同一仓库，后端根目录为 `../backend`，前端为 `frontend/`；实际目录在阶段 0 自动识别。如后端在仓库根目录，将 backend 配置为 `.`；分仓库时创建集成验证仓库并记录两边 commit）：

```text
project/
├── AGENTS.md
├── backend/                         # 原 Webman 工程，不移动旧代码
│   ├── app/ config/ plugin/ support/ # 按实际结构
│   ├── composer.json composer.lock
│   ├── phpstan.neon
│   ├── phpstan-legacy-baseline.neon
│   ├── phpunit.xml.dist
│   └── tests/                       # 保留原测试框架与约定
│       ├── Unit/ Integration/ Regression/
│       ├── Laws/ Concurrency/ Security/ Rules/
│       └── Fixtures/
├── frontend/                        # 原 Vue 3 工程
│   ├── src/ package.json
│   ├── tests/unit/
│   ├── tests/e2e/                   # Playwright
│   ├── tests/visual/                # 已批准的截图基准
│   └── playwright.config.ts
├── specs/
│   ├── PROJECT.md                   # 项目事实、已安装版本、目录、模块
│   ├── ARCHITECTURE.md              # 现有/目标架构、依赖方向和例外
│   ├── DESIGN.md                    # UI 设计规范、状态、组件标准
│   ├── api/openapi.yaml             # 有覆盖范围的 API 契约
│   ├── features/                    # 每项功能规格
│   ├── laws/                        # 每条业务规则，JSON 或 YAML
│   └── design-tokens.json           # 可执行的部分视觉约束
├── harness/
│   ├── project.json                 # 项目适配配置
│   ├── policy.json                  # Gate 配置
│   ├── bin/harness                  # CLI，独立于 Webman Worker
│   ├── src/                        # 试点阶段公共核心
│   │   ├── Rules/ Laws/ Verification/ Correction/ QualityGate/
│   │   └── Adapter/
│   ├── oracles/                    # 当前项目独立模型
│   ├── adapters/                   # 当前项目 SUT、环境、数据适配
│   ├── feature-map/                # 功能 -> 文件/接口/测试/Law
│   ├── corrections/                # 缺陷复盘与回归测试映射
│   ├── env/                        # 隔离环境配置和脚本
│   ├── schemas/                    # JSON schema 及协议版本
│   └── skills/                     # 自有 Skills 单一真源
├── .agents/skills/                 # Codex 实际发现目录
├── .claude/skills/                 # Claude Code 实际发现目录
├── .github/workflows/              # 示例 CI；其他平台同理
└── .harness-artifacts/              # Git ignore；CI 保存脱敏证据
```

`../specs` 和 `harness/` 位置可配置；所有相对路径以仓库根目录解析，禁止路径穿越和访问仓库外的未授权目录。日志、密钥、浏览器登录态和测试数据库数据不要提交 Git。

---

## 2. 阶段 0：项目盘点（先执行，禁止直接改造）

每一个项目先创建独立改造分支，确认工作树没有未提交的用户变更；有变更则保留，不自动 stash/reset。检查后端与前端的实际路径及版本，生成 `specs/PROJECT.md` 和 `harness/project.json` 草稿。

```bash
# 在仓库根目录
 git status --short
 git rev-parse --show-toplevel
# 在真实 Webman 根目录
 php -v
 php -m
 composer --version
 composer show workerman/webman-framework
 composer show workerman/workerman
 composer show --direct
 composer check-platform-reqs
# 在真实 Vue 根目录
 node -v
 # 使用仓库 lockfile 对应的包管理器
 pnpm -v
```

盘点清单（只读）：

| 范围 | 必须查明 |
|---|---|
| PHP | PHP 版本、扩展、Composer lock、是否已有 PHPUnit/Pest/PHPStan |
| Webman | `start.php`/`windows.php`、`config/app.php` 的 `controller_reuse`、process/server 配置、监听端口、事件循环、进程数、插件、多应用目录 |
| ORM / 中间件 | Eloquent 或 ThinkORM、连接名、连接池、事务、租户作用域、身份认证、异常处理、响应协议 |
| Redis/队列 | 客户端类型、Session Redis、业务 Redis、队列消费者、重试、分布式锁、定时器、外部依赖 |
| Vue | Vue 3/Vite 版本、TS 或 JS、路由、权限菜单、Pinia、UI 组件库、CSS/Tokens、构建命令、前端 API baseURL、已有测试 |
| 交付 | CI、部署方式、数据库迁移入口、生产环境隔离、代码审批权限 |
| 业务 | 核心模块、主状态机、跨模块依赖、权限角色、金额/库存等不变量、已知事故、历史缺陷 |

输出每项结论的文件出处、待确认点、当前测试和检查的真实状态。不得读取或输出生产密钥值，只记录变量名与目标类别。发现测试命令可能触碰生产环境时停止执行并报告。

项目配置示例（以下为样例路径和端口，须按实际项目填写；尚未实现的命令不得填为 `true` 或 `echo pass`）：

```json
{
  "schemaVersion": 1,
  "projectId": "dealer-ordering",
  "backend": {"root": "backend", "orm": "eloquent", "php": "8.3", "workerMode": "discover", "tenantColumn": "tenant_id"},
  "frontends": [{"id": "admin", "root": "frontend", "packageManager": "pnpm", "baseURL": "http://127.0.0.1:15173"}],
  "testEnvironment": {"mode": "isolated-compose", "apiBaseURL": "http://127.0.0.1:18787", "requiresDatabase": true, "requiresRedis": true},
  "criticalModules": ["auth", "order", "inventory"],
  "profiles": ["fast", "pr", "release"]
}
```

`workerMode: discover` 必须在实施后替换成核对到的实际运行配置或引用，Gate 不得用默认值假定启用了协程。多前端可以分别注册管理后台、经销商 PC、H5；没有某模块时从项目清单中移除，不能假造覆盖。

---

## 3. 阶段 1：安装官方 Skills 与基础验证工具

### 3.1 官方 Webman Skill（必须保留完整目录）

官方仓库 [webman-php/skills](https://github.com/webman-php/skills) 目前提供 `webman-development` Skill；它包含主入口、可选 OpenAI agent 元数据以及按需加载的 references。它不会自动给业务项目创建 PHPStan 规则、测试、Oracle 或质量门禁。这些由本手册实现。

优先使用 Composer，以下在 Webman 根目录运行（不是固定在仓库根目录）：

```bash
composer require --dev webman/skills
php vendor/bin/webman-skills install --agents=codex,claude-code
```

官方安装命令也支持仅安装一个 Agent，例如 `--agents=codex`。如果采用 npx，则不再重复 Composer 安装：

```bash
npx skills add webman-php/skills --skill webman-development -a codex -a claude-code
```

如果是后端子目录、而 Agent 从仓库根目录工作，项目级安装通常落到 Webman 子目录；应检查 Agent 的实际发现范围。必要时将完整 `webman-development/` 目录（含 references）复制到仓库根的 `.agents/skills/` 和 `.claude/skills/`，保留官方目录名，避免重复发现。不要直接覆盖已有同名自定义 Skill；先备份并人工检查冲突。每次更新同步并验证实际发现路径。可用 `php vendor/bin/webman-skills --help` 检查当前版本支持的选项。

官方更新方式：

```bash
composer update webman/skills
php vendor/bin/webman-skills update --agents=codex,claude-code
# 若使用 npx 安装，则走对应的更新路径：npx skills update webman-development
```

保留并提交适用的 lockfile；安装/更新需检查依赖 diff，不能全量 composer update。官方 Skill 的作用分配如下：

| 官方 reference | Harness 如何消费其知识 |
|---|---|
| `core-runtime.md` | Worker 常驻内存、控制器复用、状态污染规则与同 Worker 测试 |
| `coroutine-runtime.md` | 真实 eventLoop 下的交错请求、连接/资源释放与事务验证 |
| `data-recipes.md` | ORM 适配器、真实 MySQL/Redis、事务、锁和数据一致性验证 |
| `routing-and-middleware.md`、`controller-recipes.md`、`validation-recipes.md` | 权限矩阵、路由覆盖、接口负例、参数验证、响应契约 |
| `process-and-async.md` | 队列重复投递、消费者异常、定时器及多进程测试 |
| `testing-and-debugging.md` | 测试环境安全、验证证据分级、禁止把语法检查当作真实验证 |
| `production-and-security.md` | 安全门禁、日志脱敏、代理/部署验证 |
| `console-generators.md`、`plugin-development.md` | 按安装版本选择脚手架；不强制安装 console 或改造插件体系 |
| `application-services.md`、`http-recipes.md`、`manual-index.md` | 异常、日志、Session、HTTP 行为及版本相关查询 |

禁止把官方 Skill 内容全文复制到 AGENTS.md。官方 Skill 管理框架知识，自有 Skills 管理治理流程，项目 specs 管理业务语义。

### 3.2 安装工具（先解决依赖兼容性）

首期后端：PHPStan、已有 PHPUnit 或 Pest、Symfony Process；Deptrac 用于有分层要求的项目。以下示例只适用于尚无对应工具的项目，先 `--dry-run` 查看兼容性，再执行实际安装。现有测试框架不要替换。

```bash
composer require --dev phpstan/phpstan symfony/process --dry-run
composer require --dev phpstan/phpstan symfony/process
# 没有测试框架才安装：
composer require --dev phpunit/phpunit --dry-run
composer require --dev phpunit/phpunit
# 需要依赖方向约束时：
composer require --dev deptrac/deptrac --dry-run
composer require --dev deptrac/deptrac
```

旧 PHP 版本可能需要锁定可兼容的工具主版本，或通过独立工具目录/容器运行，但要确保 PHPStan 可解析目标代码且测试使用目标 PHP 版本。不要使用 `--ignore-platform-reqs` 掩盖问题。项目本身的 PHP、ORM、Webman 版本不因工具安装而被无关升级。PHPStan 扩展规则使用当前安装的 API。

Vue：保留已有 ESLint、TypeScript、Vitest 配置。若是 pnpm 项目，可按需要安装：

```bash
pnpm add -D @playwright/test @axe-core/playwright
# 已有 Vitest / Vue Test Utils 则复用；没有才安装
pnpm add -D vitest @vue/test-utils jsdom
pnpm exec playwright install chromium
# Linux CI 按镜像需要运行 playwright install --with-deps chromium
```

JS 项目不强制引入全量 TS 改造；TS 项目增加 `vue-tsc --noEmit`（按实际 tsconfig）。将 `lint`、`typecheck`（适用时）、`test:unit`、`build`、`test:e2e`、`test:visual` 设为明确的 package scripts，禁止覆盖已有不等价命令。各项目保留 npm/yarn/pnpm 对应 lockfile。

后续按风险引入 Infection（变异测试）、属性测试库（如 Eris，先核对 PHPUnit 兼容性）、Schemathesis（OpenAPI）、k6、Gitleaks 等。不要在首期强行安装所有工具。

---

## 4. 核心组件一：Webman Rules（机器可执行规范）

### 4.1 规则分级与编号

建立规则清单 `harness/rules/catalog.json` 或公共库同等注册表。每条规则必须有 ID、作用域、级别、依据、检测实现、明确例外和正反测试。先启用确定性高的规则；不要用字符串搜索替代语义分析后宣称完整覆盖。

| ID | 规则 | 实现与验证 | 建议级别 |
|---|---|---|---|
| WM-001 | HTTP/业务处理代码禁止 exit/die；禁止用 echo/var_dump 返回 HTTP | PHPStan AST + 正反 fixtures；CLI 合法退出例外 | block |
| WM-002 | 不在请求路径 pcntl_fork | AST + 作用域识别 | block |
| WM-003 | Request、用户、租户、Session 不进入长生命周期静态/全局/缓存对象 | AST/类型规则 + 同 Worker 双身份测试 | block（高置信命中） |
| WM-004 | 可复用 Controller 不保留请求级可变属性 | 按 controller_reuse 配置检测 + A/B/A 请求验证 | block（明确污染） |
| WM-005 | 不跨协程共享活动事务或连接 | 特定 API 检测 + 真实交错并发验证 | block（验证失败） |
| WM-006 | 不在请求中做无界慢任务、无界并发 | 超时/并发配置、队列及压力测试；静态部分 advisory | warn→block |
| SEC-001 | 不绕过统一认证/授权或租户隔离 | 路由权限清单 + 跨租户 API 测试 + DB 访问边界 | block |
| SEC-002 | 不硬编码密钥、不记录 Token/密码 | Secret scanner + 日志脱敏测试 | block |
| DATA-001 | 避免未约束的批量 update/delete 与危险原生 SQL | AST 检测已知危险入口、DB 最小权限、异常审批 | block（高置信） |
| DATA-002 | 事务必须有正确异常路径，同连接结束 | 真实 MySQL 集成/故障注入；AST 辅助 | block |
| DATA-003 | 关键金额计算使用整数最小货币单位或十进制定点值 | 类型/边界规则 + 属性测试 | block（适用模块） |
| ARCH-001 | 限制跨层/跨模块依赖 | Deptrac 或自定义 PHPStan Rule | 按项目批准 |
| VUE-001 | 页面只能使用项目认可的 API client，不自行重复造请求封装 | ESLint imports 限制 + 例外目录 | block |
| VUE-002 | 权限判断不能仅靠前端隐藏按钮 | E2E + 后端拒绝路径测试 | block |
| VUE-003 | 设计 Token、组件库、图标规则统一 | ESLint/Stylelint + DOM 检查 | warn→block |
| VUE-004 | 不将认证 Token/敏感信息写入日志或未经批准的持久化存储 | AST + E2E | block |
| VUE-005 | 加载、空态、失败、禁用、提交中状态有明确行为 | Feature Spec + Vitest + Playwright | 关键功能 block |

规则边界：不存在一个可靠的通用 AST 规则可以证明所有查询都已正确加租户条件。优先建立 `TenantScope`/项目已有的数据访问边界，从经过认证的上下文取租户值；静态规则只拦截已知绕过路径，真实授权测试验证最终行为。后台合法跨租户操作采用显式权限、审计、独立接口与专门测试，不应通过全局忽略绕开。

### 4.2 PHPStan 规则实现示例（WM-001 的一个窄子规则）

以下示例目标为 PHP 8.1+、PHPStan 2.x 兼容代码风格；锁定版本不同需适配。禁止 `exit/die` 只在配置的 HTTP/Service 目录启用。公共核心不硬编码 `app/controller`。

在后端 `composer.json` 的 `autoload-dev.psr-4` 合并（不要覆盖已有映射）：

```json
{"Harness\\": "../harness/src/"}
```

如后端在根目录则路径改为 `harness/src/`。`composer dump-autoload` 后注册规则。示例文件 `harness/src/Rules/NoExitInRequestRule.php`：

```php
<?php
declare(strict_types=1);

namespace Harness\Rules;

use PhpParser\Node;
use PhpParser\Node\Expr\Exit_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/** @implements Rule<Exit_> */
final class NoExitInRequestRule implements Rule
{
    /** @param list<string> $requestPathPrefixes Absolute directory paths. */
    public function __construct(private array $requestPathPrefixes) {}

    public function getNodeType(): string
    {
        return Exit_::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $file = str_replace('\\', '/', $scope->getFile());
        foreach ($this->requestPathPrefixes as $prefix) {
            $prefix = rtrim(str_replace('\\', '/', $prefix), '/') . 'WEBMAN-HARNESS.md/';
            if (str_starts_with($file, $prefix)) {
                return [RuleErrorBuilder::message(
                    'WM-001: Request-handling code must not exit or die.'
                )->identifier('harness.webman.noExit')->build()];
            }
        }
        return [];
    }
}
```

`backend/phpstan-harness.neon`：

```neon
parameters:
    customRulesetUsed: true
    paths:
        - app
    reportUnmatchedIgnoredErrors: true
services:
    -
        class: Harness\Rules\NoExitInRequestRule
        arguments:
            requestPathPrefixes:
                - %currentWorkingDirectory%/app/controller
                - %currentWorkingDirectory%/app/service
        tags:
            - phpstan.rules.rule
```

命令必须从后端根目录运行：

```bash
php vendor/bin/phpstan analyse -c phpstan-harness.neon --no-progress
```

PHP 8.4 对 exit/die 的语法和 PHP-Parser AST 解析可能有版本差异；实施者必须实测已安装解析器的节点类型，必要时补充 FuncCall/其他语法检测。该示例不是完整的 WM-001，也不能识别所有间接调用。规则本身必须编写 `PHPStan\Testing\RuleTestCase`：请求目录内 `exit(1)`、`die()` 应被拒绝；CLI 正常退出、目录名相似但不在作用域、合法响应返回应允许。`RuleTestCase::analyse()` 断言错误消息及行号，并确认规则没有扩大到 vendor、迁移脚本、CLI。

对 WM-003/004 先做两类高置信检测：对明确 Request 类型的属性/静态属性赋值、对指定请求上下文 API 的返回值写入已知长生命周期对象。遇到动态别名或不确定逃逸时产生 advisory，而不是宣称完整数据流分析。规则应通过真实 Worker 测试补足。

### 4.3 历史债务处理

保持普通 `phpstan.neon`（类型检查）与独立 `phpstan-harness.neon`（关键治理规则）入口。普通检查按现状选择初始级别，如 3–5，并逐步提高：

```bash
php vendor/bin/phpstan analyse -c phpstan.neon --generate-baseline=phpstan-legacy-baseline.neon
```

生成 baseline 是一次经人工批准的初始化步骤；随后在 `phpstan.neon` 的 includes 引入。不要将 baseline 用于新增高危规则。若历史高危违规暂不能修复，建立带精确路径、规则 ID、负责人、整改期限和补偿测试的例外，不允许通配整个目录；Gate 需拒绝新增或过期例外。注意 PHPStan 自身 baseline 按消息/路径/次数匹配，并不保证精确定位“新行”，故对高危历史问题还要采用独立规则及差异检测。

Deptrac：根据真实 namespace 建立 Controller、Service、Model/Repository、Infrastructure 等层，以及允许依赖矩阵。目标是保护现有架构，而不是强行使用某种分层。先设置警告、审查旧违规，再阻断新增违规。Vue 的 imports 规则同理；共享组件、跨模块 API、Pinia store 之间的依赖按项目约定管理。

组件验收：人为在测试 fixture 中引入一条已知违规，规则检查必须非零退出；正常 fixture 必须通过；规则覆盖范围和已知漏检场景有记录；不靠 AGENTS.md 口头要求完成。

---

## 5. 核心组件二：Business Laws & Oracle（独立验证业务行为）

### 5.1 Law 数据结构与注册表

推荐 JSON，PHP 可以直接解析；也允许 YAML，但需固定解析器并做 Schema 验证。Law ID 永久稳定，不随实现文件变化。`specs/laws/ORDER-001.json` 示例（是待业务负责人确认的业务规则）：

```json
{
  "id": "ORDER-001",
  "title": "相同幂等请求不得重复创建订单",
  "status": "draft",
  "severity": "critical",
  "module": "order",
  "scope": "same tenant, same idempotency key, same canonical payload",
  "preconditions": ["authenticated dealer", "valid product and sufficient stock"],
  "invariants": ["one committed order", "one stock reservation", "same order identity on valid retry"],
  "counterexamples": ["duplicate POST", "concurrent retry", "response lost after commit", "same key with different payload"],
  "checks": ["order.idempotency.oracle", "order.idempotency.http", "order.idempotency.concurrent"],
  "owner": "project-maintainer"
}
```

先明确相同 key 不同请求体、失败重试、取消之后再次使用 key、幂等记录保留时间、跨租户 key 命名空间等具体语义，批准后改为 `approved`。Gate 对已启用关键功能要求 Law 为 approved，不能把 draft 静默当成通过。注册表同时维护稳定 check ID 到真实测试的映射（文件、suite、test filter、runner），通过 Schema 和实际测试发现验证不存在重复、悬空、零执行或未知 ID。

业务公理候选模板（根据具体项目裁剪，不能直接作为已批准规则）：

| 类别 | 典型公理 |
|---|---|
| AUTH | 不允许水平/垂直越权；禁用用户、撤销权限之后无法继续执行受保护操作（具体缓存时效要定义） |
| TENANT | 未授权的其他租户 ID 无法读取/更新/删除/导出；相同业务 ID 的缓存必须隔离 |
| ORDER | 状态机只允许批准的转移；重试不重复生成业务效果；金额快照保持不变 |
| STOCK | 约定的可用库存不得为负；入库、占用、释放、发货、退货满足数量守恒 |
| FINANCE | 收款分配总额不超过有效收款；借贷或资金流水平衡；退款和冲减遵循批准的舍入规则 |
| PRICE | 客户等级、专属价、阶梯价优先级和有效期符合确认表；同一购物车后端算价一致 |
| QUEUE | 重复消息不会重复执行业务效果；失败重试保留可恢复状态 |
| LIVE（适用时） | 同一会话心跳重复/乱序的有效观看时长按批准口径结算；奖励发放幂等；在线统计与实际口径一致 |

### 5.2 Oracle 接口及最小独立模型

不要为了使用 Oracle 重写所有业务。优先选择库存、金额、计费、权益、状态机等容易定义数学性质的领域。Oracle 只使用简单数据结构，不依赖真实 Service、Model、ORM 或生产计算帮助类。真实系统（SUT）由独立 Adapter 通过实际 API/Service 调用并读取可观察结果。

下面是“库存占用、取消、幂等记录在本次模型生命周期内保留”的简化参考模型。它不是完整订单系统，也不模拟发货、库存补充、持久化故障等其他领域行为。示例行为需要项目批准。

`harness/oracles/ReservationOracle.php`：

```php
<?php
declare(strict_types=1);

final class ReservationOracle
{
    private array $records = [];

    public function __construct(private int $available)
    {
        if ($available < 0) { throw new InvalidArgumentException('stock'); }
    }

    public function reserve(string $key, int $qty): string
    {
        if ($qty <= 0) { return 'invalid'; }
        if (isset($this->records[$key])) {
            $old = $this->records[$key];
            if ($old['qty'] !== $qty) { return 'conflict'; }
            return $old['status']; // 不因取消后重试再次扣库存
        }
        if ($qty > $this->available) { return 'insufficient'; }
        $this->available -= $qty;
        $this->records[$key] = ['qty' => $qty, 'status' => 'reserved'];
        return 'reserved';
    }

    public function cancel(string $key): string
    {
        if (!isset($this->records[$key])) { return 'not_found'; }
        if ($this->records[$key]['status'] === 'reserved') {
            $this->available += $this->records[$key]['qty'];
            $this->records[$key]['status'] = 'cancelled';
        }
        return 'cancelled';
    }

    public function snapshot(): array
    {
        $records = $this->records;
        ksort($records);
        return ['available' => $this->available, 'records' => $records];
    }
}
```

模型使用抽象字符串结果；SUT Adapter 只做协议映射与真实状态读取，不实现库存计算，不吞异常，不使用 Oracle 返回值伪造实际状态。真实业务若使用不同的状态/幂等语义，需修改已批准 Law 后再改模型。示例 `insufficient` 不保存失败记录，这也是需要明确的业务决策。

公共接口（命名空间按实际项目）：

```php
interface ReservationSut
{
    public function reset(int $stock): void;
    public function reserve(string $key, int $qty): string;
    public function cancel(string $key): string;
    public function snapshot(): array;
    public function cleanup(): void;
}
```

Adapter 实现要求：reset 仅对当前 run 的测试租户、SKU、订单初始化；reserve/cancel 调用真实入口，snapshot 从独立的真实查询获得库存与占用流水、状态，并标准化字段、排序；cleanup 只能清理本次 fixture，不能全表清空或 flush Redis。对于 HTTP 多进程，不要假设测试进程的事务可以回滚 Worker 的提交。

测试算法：

1. 固定回归序列先执行：初始 10，占用 10，同 key 同数量重试，同 key 不同数量，取消，重复取消，再次重试已取消 key。
2. 用固定 seed 生成初始库存、操作序列、key 和数量。初期 20 个 seed × 30 步，发布/定时扩展至 100+ 个 seed（按实际时间预算）。生成器可先使用 `Random\Randomizer(new Random\Engine\Mt19937($seed))`（PHP 8.2+）或兼容版本库，之后按需引入 Eris；不要在测试中重置进程全局随机源影响其他测试。
3. 对每一步分别执行 Oracle 与真实 SUT，比较返回结果、完整归一化快照，并独立检查库存不变量。每个 seed 使用新的隔离 fixture。
4. 发现差异即保留 seed、完整操作序列、最小化后的反例（如有）、初始数据、失败步骤、期望/实际值、commit 与环境信息。使用 `finally` 清理。回归时优先直接重放保存的序列，避免随机库版本变化导致无法复现。
5. 将反例加入 `tests/Regression`，不能只提高随机次数。

伪代码（真实测试必须实现 `ReservationSut` 和 seed 生成/保存逻辑，不要把下列伪代码当已运行测试）：

```php
foreach ($seeds as $seed) {
    $ops = generateOperations($seed);
    $oracle = new ReservationOracle(10);
    try {
        $sut->reset(10);
        foreach ($ops as $index => $op) {
            $expected = applyOperation($oracle, $op);
            $actual = applyOperation($sut, $op);
            // 若有差异，先保存反例，再使用 PHPUnit 断言失败
            assertSame($expected, $actual);
            assertSame($oracle->snapshot(), $sut->snapshot());
        }
    } finally {
        $sut->cleanup();
    }
}
```

序列属性测试并不证明并发正确性。必须单独设计并发测试：至少两个独立客户端真实并发提交同一 key，使用同步 barrier 尽量制造竞争；核对数据库唯一约束、库存流水、最终订单数，覆盖事务失败、超时和消息重投。对并发操作的结果可验证允许的串行化历史或独立不变量，不能拿任意一个顺序 Oracle 结果直接判所有并发合法结果为错。必要时用 TLA+ 检查有限状态模型，注意形式化模型与真实代码实现仍需一致性测试。

### 5.3 验证测试本身是否有效

关键 Law 必须有反向验证：临时在隔离 worktree 中关闭重复扣减防护、移除授权条件、改变边界比较等可控变异，观察对应测试失败，恢复后再通过。不要在生产仓库分支遗留故障。也可使用 Infection 仅对核心模块生成变异；统计 killed、survived、uncovered 并人工处理等价变异，不将某个覆盖率数字当作正确性证明。高危模块要求批准的关键故障注入全部被拦截。

组件验收：至少一个 approved Law 有真实 API/数据库验证、独立 Oracle、可重放反例、负例与并发场景（适用时）；故意制造错误时能失败；正常实现可通过。

---

## 6. 核心组件三：Verification Engine（统一验证与证据）

### 6.1 CLI 与公共接口

推荐使用独立 PHP CLI `php harness/bin/harness`，通过 Composer 加载公共核心。不要让验证入口依赖 Webman Worker 已经启动；安装 webman/console 的项目可额外提供薄包装命令，核心入口保持独立。CLI 第一版必须实现以下真实命令，不能只写空壳：

| 命令 | 行为 |
|---|---|
| `doctor` | 检查 PHP/Node/依赖、路径、测试环境标识、连接目标、可用端口及测试脚本 |
| `catalog` | 列出规则、功能、Law、check ID 与实际测试映射 |
| `spec:validate` | 验证 specs 的 Schema、唯一 ID、引用、批准状态、关键功能覆盖 |
| `verify --profile=fast` | 开发阶段静态检查、规则测试、纯单元测试、前端 lint/typecheck |
| `verify --profile=pr` | 所有必选检查，包括真实 HTTP/DB、关键 Law、隔离测试、Vue E2E/视觉和 build |
| `verify --profile=release` | PR 全量检查 + 关键并发、迁移、消费者、适用的安全/性能测试 |
| `verify --feature=...` | 根据 Feature Map 选择关联验证，仅供开发反馈，不能代替 release 或 PR Gate |
| `replay --case=...` | 从已保存的反例文件重放完整输入和操作 |
| `correct:validate` | 检查纠错记录、关联规则与可复现回归测试是否存在 |
| `gate --report=... --profile=pr` | 使用受保护策略校验本次执行报告及原始证据，拒绝不完整结果 |

`env:up` / `env:down` 可通过独立脚本先实现；其后统一为 CLI。CI 执行 profile 时禁止 `--skip`、`--force-pass`、任意自定义命令或基线更新参数。退出码协议：0 = 通过；1 = 验证失败；2 = 环境/配置异常或未执行；3 = 审批/证据/策略失败。CLI 输出既支持机器 JSON，也支持摘要。所有执行器统一返回稳定 check ID、命令数组、cwd、退出码、耗时、测试统计、证据文件、状态。

核心类建议：

```text
ConfigLoader     -> Schema 校验、路径约束
CheckRegistry    -> 注册稳定 ID、runner、profiles、风险级别
Environment      -> 隔离环境生命周期、doctor、cleanup
ProcessRunner    -> 安全 argv、cwd、timeout、退出码、日志
EvidenceParser   -> JUnit/Playwright/静态检查等真实报告解析
FeatureResolver  -> 功能依赖、变更影响分析
Verification     -> 计划执行、结果汇总
Correction       -> 反例与纠错记录验证
QualityGate      -> 独立策略、证据完整性及审批检查
```

以下是最小执行器示例（需要已安装 Symfony Process，PHP 8.1+）。仅负责执行受信任的命令，不负责环境隔离或测试计数，不可单独作为完整 Gate：

```php
<?php
declare(strict_types=1);

namespace Harness\Verification;

use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

final class ProcessRunner
{
    public function run(string $id, array $argv, string $cwd, int $timeout): array
    {
        $start = microtime(true);
        $process = new Process($argv, $cwd, null, null, $timeout);
        try {
            $code = $process->run();
            return [
                'id' => $id,
                'status' => $code === 0 ? 'EXECUTED' : 'FAIL',
                'exitCode' => $code,
                'durationMs' => (int) ((microtime(true) - $start) * 1000),
            ];
        } catch (ProcessTimedOutException $e) {
            return ['id' => $id, 'status' => 'ERROR', 'reason' => 'timeout'];
        } catch (\Throwable $e) {
            return ['id' => $id, 'status' => 'ERROR', 'reason' => 'process_error'];
        }
    }
}
```

生产级实现需补：执行前检查 argv 只来自批准的注册表、cwd 在仓库内、可用工具存在；敏感环境变量通过隔离容器和白名单注入（`Process` 默认可能继承父进程环境，不能把上例作为秘密隔离）；限制输出容量、写入脱敏文件、超时终止整个所属进程组或容器；`EXECUTED` 经过对应 EvidenceParser 后才能升级为 `PASS`。对命令字符串、用户提供的文件名、feature ID 不允许 shell 拼接。runner 必须对每条失败有可复现命令，但不要打印秘密参数。

注册表示例（命令需在实际目录运行，依赖及脚本存在后才启用）：

```json
{
  "checks": [
    {"id":"php.static", "cwd":"backend", "argv":["php","vendor/bin/phpstan","analyse","-c","phpstan.neon","--no-progress"], "timeout":180, "evidence":"exit-code"},
    {"id":"php.rules", "cwd":"backend", "argv":["php","vendor/bin/phpstan","analyse","-c","phpstan-harness.neon","--no-progress"], "timeout":180, "evidence":"exit-code"},
    {"id":"php.tests", "cwd":"backend", "argv":["php","vendor/bin/phpunit","--log-junit","../.harness-artifacts/phpunit.xml","--fail-on-empty-test-suite"], "timeout":600, "evidence":"junit"},
    {"id":"vue.lint", "cwd":"frontend", "argv":["pnpm","run","lint"], "timeout":180, "evidence":"exit-code"},
    {"id":"vue.build", "cwd":"frontend", "argv":["pnpm","run","build"], "timeout":300, "evidence":"exit-code"},
    {"id":"vue.e2e", "cwd":"frontend", "argv":["pnpm","exec","playwright","test","--update-snapshots=none"], "timeout":600, "evidence":"playwright-junit"}
  ]
}
```

`--fail-on-empty-test-suite` 和 Playwright `--update-snapshots=none` 应通过锁定版本的 `--help` 核对；若不支持，以独立 JUnit 解析和 CI 禁止修改快照为准。`php.tests` 不能代替 Law 到具体测试的映射：解析 JUnit testcase 或其他机器报告，要求每个 mandatory check 对应的实际用例已执行且通过。不要把测试全部成功退出等同于核心 Law 已覆盖。前端 `typecheck`、Vitest、Deptrac、并发等检查按已批准项目 profile 增加。上述固定 artifact 路径仅为单次运行示例，实际必须使用独立 run ID 的目录并传给各 runner；执行前创建空目录，防止复用上次报告。

### 6.2 安全测试环境（先于运行任何有副作用的测试）

建议在 Linux / WSL2 / CI 容器中运行完整验证。保留 Windows 日常开发方式，但不得用 Windows 单进程验证代替 Linux 多 Worker 测试。为每个 run 创建隔离的 Docker Compose project 和单独的私有网络，不挂载生产文件、不使用生产数据库导出、不复用在线 Redis。环境拓扑：

```text
isolated run network
  webman (PHP 与目标版本一致，真实 Worker)
  mysql  (与项目主版本、字符集/排序规则及关键 SQL mode 一致)
  redis  (独立实例，业务/会话/队列按配置)
  vue    (Vite 测试服务或构建产物)
  browser / test runner
  fake third-party services (payment/email/sms/callback)
```

`harness/env/compose.yaml` 由 Agent 根据现有 Dockerfile、扩展、依赖、迁移方式生成，不规定所有项目统一基础镜像。测试服务只绑定 loopback 或 Compose 私网。外部网络默认禁止，依赖下载单独阶段完成。用于测试的 DB 账号只允许访问本 run 的库，禁止生产网络路由和生产凭据；Redis 需独立实例，不把 DB index 当强隔离。启动脚本注入专用环境配置，启动前和启动后分别确认有效配置，不能只检查 `APP_ENV=test` 字符串。

`doctor` 强制检查：

- PHP/Node 工具可用、依赖 lockfile 与预期版本一致；必需测试配置/迁移/fixture 脚本存在。
- run ID、环境标签、实际连接端点和 DB 名称匹配测试清单；数据库连接后核对 `DATABASE()`、服务器身份等非秘密信息，Redis/队列目标同样核对。服务实际运行配置与 test runner 保持一致。
- 测试容器对生产网络、外部回调及敏感目录不可达；测试账户最小权限，支付等使用本地替身。
- 服务 ready 检查实际 HTTP 返回预期健康/就绪信息（包括 DB/Redis 可达性，若启用），不能只检查端口开放。若项目无 health 路由，采用已知无副作用测试接口或仅在测试环境暴露的受保护诊断入口，禁止在生产暴露内部状态。
- `up` / `down` 只能管理当前 run 的明确标识和资源；禁止全局 `docker system prune`、Redis `FLUSHALL`、无条件全库清理。超时/失败也执行 `finally` 或 CI `if: always()` 清理。

命令契约示例（必须先创建 Compose、脚本并验证后使用）：

```bash
export HARNESS_RUN_ID="local-$(date +%s)-$$"
# 由 env 脚本建立唯一 compose project、生成安全配置、等待 readiness
bash harness/env/up.sh
php harness/bin/harness doctor
php harness/bin/harness verify --profile=pr
# 在同一 run 下执行清理（CI 应使用 always/finally）
bash harness/env/down.sh
```

实际 Webman Linux 启动入口常为 `php start.php start`（前台）；Windows 用项目自身 windows.php/bat。普通业务配置变更一般 reload，依赖安装、事件循环、进程/监听配置改变需 restart，具体以项目版本为准。Harness 只能重启它自己创建的测试实例，不得执行生产重启。测试前禁用非必要 monitor 自动 reload（避免破坏同 Worker 验证），保留与目标相关的进程配置；关键并发 profile 使用与目标相同的事件循环及实际资源池配置。

### 6.3 Feature Map：避免遗漏关联功能

为业务功能建立稳定 ID。`harness/feature-map/dealer.order.create.json` 示例：

```json
{
  "id": "dealer.order.create",
  "status": "active",
  "risk": "critical",
  "spec": "specs/features/dealer.order.create.md",
  "routes": ["POST /api/dealer/orders"],
  "pages": [{"frontend":"admin","route":"/dealer/orders/create","roles":["dealer","salesman"]}],
  "paths": ["backend/app/order/**", "frontend/src/views/order/**"],
  "dependsOn": ["auth", "product", "pricing", "inventory", "credit"],
  "laws": ["ORDER-001", "TENANT-001"],
  "checks": ["order.http", "order.idempotency.oracle", "order.idempotency.concurrent", "order.ui", "order.visual"],
  "requiredStates": ["ready","loading","empty","error","submitting","permission-denied"],
  "evidence": ["junit", "playwright-trace-on-failure", "approved-screenshot"]
}
```

模块/功能依赖图必须定义完整引用（示例依赖需要注册），支持循环检测或安全遍历；路径/路由以实际仓库为准。生成候选可以借助 AI 扫描路由、菜单、Controller、Vue Router 和测试文件，但必须人工确认关键业务覆盖，不能宣称扫描结果完整。影响分析从 Git diff 的 merge base 开始，匹配文件、变更类型与反向依赖，变更共享组件、全局中间件、schema、鉴权、配置或未知路径时扩大检查范围，无法判断时跑全量。PR/release 仍运行所有强制检查；fast/feature 不是 Gate。

### 6.4 Webman 真实运行验证矩阵

| 场景 | 测试要求 |
|---|---|
| 请求状态污染 | 一个真实 Worker，确认 A/B/A 请求的 Worker PID 一致（测试诊断信号），每次用户/租户/权限独立，不能仅构造三个 Request 对象 |
| 多 Worker | 恢复目标 Worker 数；不同客户端并行访问，记录 Worker 覆盖与状态隔离，不把单 Worker 结果扩展为多 Worker |
| 协程 | 若已启用，构造两个请求在 I/O 等待处真实交错；检测租户、认证、上下文、连接/事务释放。未启用时明确 N/A 并由策略批准 |
| 权限 | 正常角色、未登录、禁用用户、其他租户、低权限、直接调用未显示的接口、导出/批量接口、默认路由入口 |
| 事务 | 操作前后真实表数据断言；中途故障、重复请求、锁竞争、回滚，使用实际 MySQL 而非 SQLite 替代 |
| Redis | 跨租户 key、TTL、锁释放与过期、缓存失效、服务不可用时降级规则 |
| 队列 | 真消费者；成功、异常、重试、重复、乱序与超时，检查业务效果而非仅消息已入队 |
| 迁移 | 空库安装、已有测试 schema 升级、数据完整性、不可逆步骤的审批及恢复演练；不在生产测试 |
| 性能/泄漏 | 固定环境、固定并发、预热；观察 p95/p99、错误率、内存增长、连接数。阈值通过基准确定，不用任意统一数字 |

API 契约：从现有项目已有响应规范和路由生成 OpenAPI 草稿，人工确认错误码、字段、分页、认证和边界。可用 Schemathesis 或已有工具验证；尤其 Webman 业务错误可能仍返回 HTTP 200，必须检查 body 的业务 code、数据库未改变等语义，不能只断言 HTTP 状态。API schema 验证不能代替业务 Law。

### 6.5 Vue 3 UI/UX 验证（核心，不是可选截图）

将 Vue 的验证拆为四个可执行层和两个人工辅助层：

| 层 | 内容 | 工具 |
|---|---|---|
| 1 | lint、类型、组件依赖、设计 Token、构建 | ESLint / vue-tsc / Stylelint / Vite |
| 2 | 组件状态、表单、Store、权限计算、数据边界 | Vitest + Vue Test Utils |
| 3 | 真实登录、真实 API、路由、页面操作、错误/空态/重试 | Playwright E2E |
| 4 | 桌面/移动端布局、截图差异、无障碍 | Playwright screenshot、axe-core、DOM 几何检查 |
| 5 | 信息层级、设计一致性、美观程度 | AI 截图审查作辅助，人工批准基准 |
| 6 | 用户任务效率、操作是否别扭、真实易用性 | 人工任务走查、真实用户反馈 |

`specs/DESIGN.md` 由现有项目视觉标准整理，不强行统一多个项目的风格。应明确组件使用、颜色/字体、间距、表格/分页、表单验证、弹窗、图标、移动端、加载/空态/错误/禁用状态。`design-tokens.json` 只写可量化且已批准的部分，与 CSS variables 或组件库主题建立一对一映射。优先复用 Element Plus 等项目现有主题，而不是逐页硬编码。针对设计 Token 的 lint 规则要排除图表、第三方组件、图片及已批准例外。

Playwright 配置示例 `frontend/playwright.config.ts`（假设隔离环境已启动 Vue，真实后端经 Vite proxy 或测试网关提供 API）：

```ts
import { defineConfig, devices } from '@playwright/test';

if (!process.env.HARNESS_UI_URL) throw new Error('Missing isolated UI URL');
const baseURL = process.env.HARNESS_UI_URL;

export default defineConfig({
  testDir: './tests/e2e',
  forbidOnly: !!process.env.CI,
  retries: 0,
  workers: process.env.CI ? 1 : undefined,
  outputDir: process.env.HARNESS_PW_OUTPUT || '../.harness-artifacts/playwright',
  reporter: [
    ['list'],
    ['junit', { outputFile: process.env.HARNESS_PW_JUNIT || '../.harness-artifacts/playwright.xml' }],
  ],
  use: { baseURL, trace: 'retain-on-failure', screenshot: 'only-on-failure', timezoneId: 'Asia/Shanghai', locale: 'zh-CN' },
  projects: [
    { name: 'desktop', use: { ...devices['Desktop Chrome'], viewport: { width: 1440, height: 900 } } },
    { name: 'mobile', use: { ...devices['Pixel 7'] } },
  ],
});
```

移动端项目需要根据真实设备和业务端类型调整；桌面专属后台的移动布局验收规则须明确（可以定义合理的最小宽度或禁止进入，而非盲目要求每个宽表格都无内部滚动）。iOS WebKit 及 Safari 兼容性有业务要求时另建 project。手机 H5 和原生小程序是不同运行环境，Playwright H5 不证明小程序正确。测试配置不得允许生产 URL；由隔离环境 doctor 做实际地址/连接校验。

E2E 示例：`frontend/tests/e2e/dealer-order.spec.ts`。以下页面路由、data-testid、账号初始化和 API 状态为示例；必须按真实页面、项目登录 fixture 和后端数据替换。不能只新增假的 demo 页面让测试通过。

```ts
import { test, expect } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';

// 真实项目必须在专用 fixture 中创建测试租户、角色、SKU、库存并登录。
// 以下默认已通过 test fixture/setup 项目注入独立登录态。
test('order.create: basic UI and approved baseline', async ({ page }) => {
  const pageErrors: string[] = [];
  page.on('pageerror', e => pageErrors.push(e.message));
  await page.goto('/dealer/orders/create');
  await expect(page.getByTestId('order-create-ready')).toBeVisible();

  const overflow = await page.evaluate(() =>
    document.documentElement.scrollWidth > document.documentElement.clientWidth + 1);
  expect(overflow).toBe(false);
  await expect(page.getByRole('button', { name: '提交订单' })).toBeVisible();

  const a11y = await new AxeBuilder({ page }).analyze();
  const critical = a11y.violations.filter(v => ['critical', 'serious'].includes(v.impact ?? ''));
  expect(critical.map(v => v.id)).toEqual([]);

  await page.evaluate(() => document.fonts.ready);
  await expect(page).toHaveScreenshot('order-create.png', { animations: 'disabled' });
  expect(pageErrors).toEqual([]);
});
```

上例只是基础页面及视觉检查。真实下单 E2E 必须继续选择测试 SKU、输入数量、断言报价、提交并等待真实 POST，断言响应业务码、订单详情，再通过独立测试 API/查询验证订单、库存、授信实际变动。检查重复点击只产生一次业务效果、失败可恢复、越权按钮与后端拒绝一致。禁止通过 `page.route()` mock 成功响应作为真实链路的唯一验收。组件错误态测试允许 mock，但报告须明确类型。

更多必须落实的 UI 检查：

- 页面初始化成功信号必须来自实际数据加载完成，而非任意 `sleep`；路由无 404、非预期请求失败、JS 错误、资源加载失败；预期 401/403/业务拒绝按场景声明。
- 表单验证、回车提交、双击/重复提交、失焦、取消弹窗、Esc/焦点、返回路径、分页筛选、空态重置；流程逐项按功能规格设计。
- 移动端重点测试宽度 375/390/414 等批准视口、触控区域、键盘弹出、长文本、列表与弹窗；避免无意遮挡、内容截断。DOM overlap 检测只能针对已知元素和布局约束，合法 overlay、固定导航与弹窗遮罩要允许。
- 登录态每个角色独立，数据通过 fixture 创建，浏览器 storageState 不进 Git；多角色并行必须隔离业务数据。截图、trace 与报告仅使用合成测试数据，避免暴露秘密。
- 视觉基准只在固定浏览器版本、操作系统镜像、字体、视口、locale、timezone、测试数据和动画策略中生成。时间、图片、随机值稳定；允许的动态区域明确记录。不得用大面积 mask 或无依据提高 diff 阈值掩盖问题。
- 初次生成快照须显式授权并由人确认设计；常规 CI 禁止自动更新快照且确认运行后 git diff 未修改基准。修改已有快照须同时说明对应规格与视觉差异；不能以截图对比通过宣称审美正确。
- 首次 UI 审查交付桌面和移动截图、操作录屏/trace、关键断言清单、设计规范对照、未验证事项。AI 可以提出问题，但不能自行批准视觉基准。

### 6.6 报告协议及复现

每次运行在 `.harness-artifacts/<run-id>/` 生成原始报告、执行摘要及 manifest。JSON 例（演示数据，不是实际运行结果）：

```json
{
  "schemaVersion": 1,
  "runId": "ci-12345",
  "commit": "<tested commit SHA>",
  "profile": "pr",
  "policyDigest": "<sha256>",
  "toolVersions": {"php":"8.3.x","node":"22.x"},
  "environment": {"isolated":true,"workerMode":"verified runtime fingerprint"},
  "checks": [
    {"id":"php.static","status":"PASS","exitCode":0,"durationMs":1200},
    {"id":"order.idempotency.concurrent","status":"FAIL","exitCode":1,"tests":1,"failures":1,"evidence":["concurrency.xml","counterexample.json"]}
  ],
  "unverified": [],
  "gate": "FAIL"
}
```

状态限定 `PASS/FAIL/ERROR/SKIPPED/NOT_APPLICABLE`；可选检查的 N/A 必须有受保护策略中的理由。`EXECUTED` 为 runner 内部态，不是最终结论。报告中没有真实证据的检查不允许为 PASS。测试报告至少核对 tests/failures/errors/skipped 以及实际 case ID；不能只凭日志中出现 PASS 字样。只接受本 run 新产生的 evidence，记录 hash、大小、相对路径。输出文件写入后原子落盘；失败同样保留证据。原始日志脱敏、限制体积，CI artifact 设置访问权限和保留期。

---

## 7. 核心组件四：Correction Engine（缺陷变成长期约束）

它不是自动记一段提示词，而是维护“失败现象 → 根因 → 约束 → 回归验证 → 生效证明”的链路。

### 7.1 工作流

1. 发现错误：人工、线上事故复盘、静态规则、UI 测试、Oracle、并发失败均可创建记录。线上资料先脱敏，不能直接用生产数据测试。
2. 复现：保留最小输入、角色、状态、数据前提、环境版本和实际/预期行为；明确是否已有 approved Law。
3. 分类根因：规范不完整、架构绕过、静态漏检、并发/事务、UI 状态遗漏、测试不足、环境差异等。
4. 选择最高确定性约束：优先代码结构/类型/DB 唯一约束 → 静态规则/架构规则 → 独立回归/属性测试 → Skill 或文档说明。并非每个 UI 审美反馈都能写成自动化规则，不能硬凑。
5. 先证明新测试能捕获原缺陷（在受控旧版本或临时 worktree），再修复；修复后同一测试应通过。涉及业务规则变化须单独批准。
6. 合并规则、测试、纠错档案，纳入 Feature Map 和受保护 Gate；确认未来相同类型变更会执行该检查。

`harness/corrections/COR-0001.json` 示例（假设问题尚在处理，不能提前标 verified）：

```json
{
  "id": "COR-0001",
  "status": "open",
  "severity": "critical",
  "feature": "dealer.order.create",
  "lawIds": ["TENANT-001"],
  "symptom": "租户 A 可通过订单 ID 读取租户 B 的订单",
  "rootCause": "某查询绕过了认证租户作用域",
  "reproduction": "tests/Regression/TenantOrderReadTest.php",
  "guards": ["SEC-001", "order.tenant.regression"],
  "expected": "拒绝访问且不泄露订单字段",
  "proof": {"redRun":null,"greenRun":null},
  "owner": "project-maintainer"
}
```

状态 `open → reproduced → guarded → verified`；`verified` 必须引用真实 red/green 报告及关联 commit、测试 ID；证据可引用受控 CI artifact 或持久化脱敏反例。若无法复现，标 `needs-investigation`，不能伪造 red。业务规则尚未确认时先进入规格评审。旧代码事故的规则与其他项目通用部分提炼到公共 Core，但业务表、数据及具体租户实现只留在项目层。

纠错例子：

| 问题 | 必须沉淀的可执行保护 |
|---|---|
| 忘记租户条件 | 统一租户访问入口、跨租户读取/修改/导出负例、识别已知绕过路径的规则 |
| 优惠券/订单/奖励重复 | 数据库业务唯一键、幂等设计、并发重复提交测试及实际流水断言 |
| 事务异常未释放 | 同连接事务封装、异常注入、后续请求连接与数据检查 |
| Worker 偶发串号 | 删除长生命周期请求状态、同 Worker A/B/A 回归、协程交错测试（适用时） |
| AI 页面风格不统一 | 修订已批准组件/Token，加入 lint 与视觉基准；审美仍人工确认 |
| UI 双击重复请求 | 提交状态组件测试、真实双击 E2E、后端幂等 Law |
| 修改接口影响另一个端 | 增补 Feature Map 依赖、OpenAPI 契约、各端关键流程回归 |

`correct:validate` 需要真正解析每份档案：ID 唯一；feature、law、guard、测试文件均存在；高危已关闭记录有有效 red/green 证据；测试未被删除或移出强制套件。已知高危 open 缺陷是否阻止发布由策略批准，不能由 AI 自行降低级别。治理系统自身的缺陷也遵循这套流程。

---

## 8. 核心组件五：Quality Gate（真正阻止绕过）

### 8.1 策略、覆盖与失败条件

`harness/policy.json`（示例，先按项目真实能力建立已批准的 profile）：

```json
{
  "schemaVersion": 1,
  "profiles": {
    "fast": {"required": ["php.static", "php.rules", "php.unit", "vue.lint"]},
    "pr": {"required": ["spec.validate", "php.static", "php.rules", "php.tests", "php.rule-tests", "laws.critical", "tenant.isolation", "vue.lint", "vue.unit", "vue.build", "vue.e2e", "vue.visual", "correction.validate"]},
    "release": {"extends": "pr", "required": ["concurrency.critical", "migration.verify", "security.scan"]}
  },
  "forbidRequiredSkip": true,
  "forbidEmptySuites": true,
  "forbidUnapprovedLaw": true,
  "forbidUnapprovedBaselineChange": true,
  "protectedPaths": ["specs/**", "harness/policy.json", "harness/feature-map/**", "harness/oracles/**", "harness/adapters/**", "harness/src/**", "harness/env/**", "harness/skills/**", "backend/tests/**", "backend/phpstan*.neon", "backend/phpunit*.xml*", "frontend/tests/**", "frontend/playwright.config.*", ".github/**", "**/composer.json", "**/composer.lock", "**/package.json", "**/*lock*", "AGENTS.md"]
}
```

规则：`release` 是 PR 的超集，`extends` 合并后 required 去重；任何未知或重复 check ID、非法 profile、循环继承都报错。此配置不能原样启用未实现的检查，必须先实现注册表及 runner；但也不能通过从 profile 删除必须检查来宣布完整实施。每个 frontend ID 和 critical Law ID 应展开成明确要求；TypeScript 项目加入 vue.typecheck、分层项目加入 arch、队列/协程项目加入对应测试。业务不存在的能力由维护者批准 N/A，而非实现 Agent 自行决定。

Gate 算法（核心逻辑须编写独立测试）：

```text
读取可信 policy + 已批准的 check catalog
校验本次 run 与预期 commit、profile、policy hash
从可信 Feature Map / Law registry 展开 required checks
拒绝空/未知/重复 ID；拒绝缺失检查、失败、超时、ERROR、SKIPPED
对每条 required 检查校验本 run 原始证据、退出码及测试实际执行数
拒绝用例漏执行、无理由 N/A、过期例外、未批准规格或视觉基准
核对受保护文件 diff 与独立审批机制（不能只相信报告内布尔字段）
全部条件满足 -> 0，否则 -> 非零
```

工具执行成功并不是报告可信的充分条件。CI 必须在实际被测试 commit/merge SHA 上由受保护执行入口生成报告；不能消费 Agent 提交的 JSON 并直接给出 PASS。Check ID 要求对应指定测试清单，零用例必拒，核心场景跳过必拒。测试重试后通过的 flaky 要单独记录；关键门禁默认不把重试掩盖的失败当作稳定通过。

### 8.2 真正的信任边界：保护验证系统本身

在 GitHub 等平台配置分支保护/Rulesets，阻止 direct push、强推和无审批合并，要求最新提交/合并候选的必需状态检查通过。使用独立维护者身份审批 protected paths；实现 Agent 只有普通分支写权限，没有 CI 管理、分支保护修改或生产部署权限。PR 中的脚本即便恶意，也不能获得生产 secrets 或写权限。个人开发者由自己审批治理变更，AI 不得自行 merge；如平台或套餐不支持所需保护，应明确 Gate 仅是建议性而非真正强制，并通过独立部署权限、受保护发布脚本补齐。

GitHub CODEOWNERS 示例（将 `@YOUR-MAINTAINER` 替换为实际有写权限的维护者；规则需匹配真实仓库路径，以下路径不穷尽）：

```text
/specs/                       @YOUR-MAINTAINER
/harness/                     @YOUR-MAINTAINER
/backend/tests/               @YOUR-MAINTAINER
/backend/phpstan*.neon        @YOUR-MAINTAINER
/backend/phpunit*.xml*        @YOUR-MAINTAINER
/backend/composer.json        @YOUR-MAINTAINER
/backend/composer.lock        @YOUR-MAINTAINER
/frontend/tests/              @YOUR-MAINTAINER
/frontend/playwright.config.* @YOUR-MAINTAINER
/frontend/package.json        @YOUR-MAINTAINER
/frontend/pnpm-lock.yaml      @YOUR-MAINTAINER
/.github/                     @YOUR-MAINTAINER
/AGENTS.md                    @YOUR-MAINTAINER
```

CODEOWNERS 只是匹配审查人，必须启用 require code owner review、dismiss stale approvals/require approval of latest reviewable push 等适用设置，禁止未经审查的治理配置修改。覆盖所有可改变验证语义的文件，如 test bootstrap、Vite/TS/ESLint config、GitHub reusable workflow 调用、测试适配器、依赖、快照、脚本等。注意 CODEOWNERS 模式语义与项目配置 schema 的 glob 不一定相同，需单独测试。

更强的多项目方案：把公共 Gate、受信任 runner 与关键隐藏/独立验收测试放在专门的治理仓库或组织控制的 CI，固定到已审批的不可变 commit 或内部发布版本；候选代码只作为被测输入，不能改写验证器、策略或最终状态上报。核心验收测试可从已批准的 base 版本注入候选 worktree，新/改验收标准在独立 PR 中批准。CI 容器无秘密、无生产网络、隔离读写权限；禁止用 `pull_request_target` 搭配执行未受信任 PR 代码获取特权。不要把“同一个 Agent 不能改测试”的文字指令当成权限隔离。

### 8.3 CI 骨架（GitHub Actions 示例，需要按实际项目配置）

下面是完成项目脚本之后可接入的 workflow 结构。`setup.sh` 负责从 lockfile 安装并检查工具版本、建立 run 目录；`up.sh`/`down.sh` 管理隔离环境。初期用现有 CI 的 PHP/Node setup 步骤或固定测试镜像实现依赖；第三方 Actions 固定可信 commit SHA，不能将文中的占位符直接提交运行。受保护 CI 与维护者审批要求在仓库设置中启用，不是单靠 YAML 实现。

```yaml
name: Harness
on:
  pull_request:
  merge_group:
permissions:
  contents: read
jobs:
  quality-gate:
    runs-on: ubuntu-latest
    timeout-minutes: 30
    env:
      HARNESS_RUN_ID: ci-${{ github.run_id }}-${{ github.run_attempt }}
    steps:
      # 必须替换为已审核的真实 actions/checkout commit SHA
      - uses: actions/checkout@<PINNED_COMMIT_SHA>
      - name: Setup locked toolchain
        run: bash harness/env/setup.sh
      - name: Start isolated environment
        run: bash harness/env/up.sh
      - name: Verify and gate
        run: |
          php harness/bin/harness doctor
          php harness/bin/harness verify --profile=pr
          php harness/bin/harness gate --profile=pr --report=".harness-artifacts/$HARNESS_RUN_ID/report.json"
      - name: Preserve evidence
        if: always()
        # 必须替换为已审核的真实 upload-artifact commit SHA
        uses: actions/upload-artifact@<PINNED_COMMIT_SHA>
        with:
          name: harness-${{ github.run_id }}-${{ github.run_attempt }}
          path: .harness-artifacts/${{ env.HARNESS_RUN_ID }}/
          retention-days: 14
      - name: Cleanup isolated resources
        if: always()
        run: bash harness/env/down.sh
```

注意：以上是仓库内 CI 的基础版本，不是独立可信执行器的完整实现。对抗 Agent 主动篡改时须采用上一节的独立方案。若 `verify` 非零直接退出 shell，则独立 Gate 步骤不会执行但该 job 已失败；需要收集 Gate 细节时明确保留退出码再执行 Gate，并以任一非零为失败。任何 `continue-on-error`、伪造同名 check、自动跳过关键 job、伪造 artifacts 均禁止。发布流程必须验证对应已合并 commit 的 release profile，而不是仅凭旧 PR 状态。性能/长耗时变异测试可以定时运行，但 critical 检查缺失时不得宣称 release 完整验证。

### 8.4 Gate 自身验收（必须演练，不只写配置）

在独立测试仓库或改造分支演练：正常通过；故意加入静态违规；删除必需 test；测试全 skip；制造零测试；缺少报告；报告 commit/策略 hash 不符；伪造 PASS JSON；未批准更新截图；新增 blanket ignore；尝试普通 Agent 直接推送保护分支。前述异常必须失败或由权限系统拒绝。通过实际故障演练证明 Gate 有效。

---

## 9. AI Agent 工作流：官方 Skill + 自有 Harness Skills

自有 Skills 放在 `harness/skills/`，以完整目录同步到 Agent 实际发现路径。官方 `webman-development` 不修改、不改名。一个 Skill 只负责一个工作流，按需读取 specs、命令帮助与参考资料，避免全部塞进上下文。

| Skill | 输入 | 必须输出 |
|---|---|---|
| `harness-spec` | 需求、既有架构、关联功能 | 功能规格、Law 草案、验收矩阵、待确认项 |
| `harness-implement` | 已批准规格、Feature Map | 最小范围实现、对应测试、未验证项 |
| `harness-verify` | feature/PR、真实测试环境 | CLI 执行结果、原始证据、失败反例 |
| `harness-ui` | 页面规格、DESIGN.md、测试角色 | 真实浏览器操作、桌面/移动截图、状态矩阵 |
| `harness-law` | 已批准业务不变量 | 独立 Oracle、SUT adapter、反例、Law 映射 |
| `harness-correct` | 缺陷/失败报告 | 根因、red/green、可执行规则、Correction 档案 |
| `harness-ship` | 候选 commit、报告、审批 | Gate 结论、未验证风险、必要的 reload/restart 建议（不直接部署） |

`harness/skills/harness-verify/SKILL.md` 示例：

```markdown
---
name: harness-verify
description: Verify a changed Webman + Vue project through approved project checks, real isolated runtime and auditable evidence; use before declaring implementation complete.
---

# 验证流程
1. 若涉及 Webman，先使用 webman-development Skill，按任务读取官方 references，尤其 testing-and-debugging。
2. 阅读 specs/PROJECT.md、功能规格、Feature Map、关联 approved Laws。
3. 检查真实 project 配置及测试环境，执行 php harness/bin/harness doctor。
4. 执行 php harness/bin/harness verify --feature=<id> 获取快速反馈；修复实现后执行适用的完整 profile。
5. 读取实际报告、反例、日志、截图、trace。失败时定位根因并新增回归验证；不得只修改测试使其变绿。
6. 汇总每条验收要求、执行命令、结果、证据路径、未执行项及风险。未通过 Gate 不宣称任务完成。

# 安全与权限
- 禁止连接生产环境、发送真实支付/邮件/消息、清空共享 DB/Redis、修改生产配置。
- 禁止擅自降低 PHPStan 级别、更新 baseline、修改 approved Laws/Oracle/验收测试、跳过用例、更新视觉基准、伪造报告。
- 若规格需要变更，先提出独立审批，不得将实现行为反推为正确标准。
- 无法运行测试时标 ERROR/未验证并说明，不得使用成功字样掩盖。
```

项目 `AGENTS.md` 建议精简到入口信息；将以下内容合并到原有 AGENTS.md，禁止覆盖用户已有说明：

```markdown
# Engineering Harness

本仓库是 Webman + Vue 3 项目，目录、版本、架构以 specs/PROJECT.md 为准。
Webman 任务必须参考已安装的 webman-development Skill 及相关 reference。
所有变更遵循 specs/ARCHITECTURE.md、功能规格、approved Laws、DESIGN.md。

## 工作方式
- 先发现现有实现、依赖和测试，不擅自更换架构/ORM/UI 组件库。
- 明确需求、关联功能和验收条件；歧义业务语义进入规格评审。
- 用对应 Harness Skill 工作；先验证或复现，再实现、再复验。
- 本地执行 doctor、feature/fast 验证；PR 必须通过完整受保护 Gate。
- 提供可复现命令、真实测试报告和 UI 截图/trace；说明未验证范围。
- 不得绕过租户/权限隔离、常驻进程安全或业务不变量。
- 不得未经批准改验收标准、规则、baseline、测试或门禁来使结果通过。
- 禁止生产环境测试及未经授权的部署、迁移、reload/restart。

工程治理说明见 WEBMAN-HARNESS.md；具体入口见 harness/project.json。
```

注意：如果 AGENTS.md 写“必须使用某 Skill”，只能提高 Agent 遵循概率；真正阻断仍由测试/CI 执行。Skill 安装同步脚本需只管理自身命名的目录，不删除整个 `.agents`/`.claude`，检查目标 Agent 实际可发现；每次同步对齐公共版本与项目配置。

---

## 10. 具体实施计划与交付验收

按照以下顺序逐步合并，每个阶段单独 commit/PR，失败可回滚，不直接大规模重构生产逻辑。每一阶段都要求真实命令执行证据，不能只创建目录。

### P0：盘点与官方 Skill

- 产物：PROJECT.md、配置草稿、依赖现状/风险清单、官方 Skill 完整安装。
- 验收：Agent 可发现 `webman-development`，版本/目录/事件循环可追溯；未触及生产；已有测试及构建结果真实记录。

### P1：基础 Rules + CLI + 隔离环境

- 产物：PHPStan 普通入口与独立治理入口、至少 WM-001 的窄规则和正反测试、Vue lint/build、`doctor`、ProcessRunner、报告、独立环境脚本。
- 验收：测试环境能启动和清理；正常检查运行；故意引入违规会失败；历史债务有明确 baseline；没有重构无关业务。

### P2：业务 Laws + Oracle + Feature Map

- 产物：试点项目至少三条经确认的核心 Law（例如权限隔离、状态机、幂等/金额）、至少一个独立 Oracle + 真实 SUT Adapter、固定反例、真实 API/DB 集成测试及关键并发测试。
- 验收：故意破坏幂等/权限会被捕获；正常实现通过；保存反例可重放；Law 与测试 case ID 可追溯；不使用 Mock 冒充真实运行。

### P3：Vue 3 验证

- 产物：真实功能的 Vitest/Playwright、桌面及适用移动视口、批准的 DESIGN.md 和视觉基准、关键错误/空态/提交状态、基本无障碍检查。
- 验收：至少一个真实端到端业务闭环，验证实际 DB/业务结果；至少一个拒绝/错误路径；故意破坏按钮/流程或视觉基准能失败；无未授权 baseline 更新。

### P4：Correction + 完整 Gate

- 产物：Correction 注册/校验、完整 PR/release profiles、CI、protected paths、维护者审批及独立报告校验。
- 验收：至少一次真实或受控缺陷 red/green 纠错演练；缺失测试/skip/超时/篡改报告均拒绝；有权限的维护者实际验证分支保护；正常 PR 可以通过。

### P5：跨项目提取与推广

- 将稳定的 CLI、规则、协议、验证器、Gate、Skill 模板提取为独立 Composer dev library。另一个项目以自己的真实目录和依赖接入，保证公共 Core 不引用试点项目业务类。
- 共享库建立独立测试，覆盖至少两种目录结构（根目录/子目录）、已支持的 PHP/Webman 版本、不同 ORM（若实际需要），Vue 可配置不同 UI 库。未测试的组合不宣称支持。
- 公共库使用固定版本、lockfile、迁移说明、升级测试及可回滚版本。每个项目保留独立 Laws、Oracle、设计基准、测试 fixture。公共治理更新须逐项目 PR 验证后升级。

内部 Composer 库方案示例（发布地址/包名需自行创建；不是现有公共包）：

```json
{
  "repositories": [{"type":"vcs","url":"git@YOUR-GIT-HOST:YOUR-ORG/webman-harness.git"}],
  "require-dev": {"your-org/webman-harness": "^1.0"}
}
```

公共库 `composer.json` 配置 `type: library`、PHP 兼容范围、PSR-4 与 `bin`，例如 `bin/harness`；安装后用 `php vendor/bin/harness --help`。初始化器需支持 `--dry-run`、冲突检测、非覆盖默认、幂等重复执行、备份/升级说明。禁止在 Composer 安装脚本中自动重构业务、自动联网获取未固定脚本或启动生产服务。原试点内的 CLI 可保留薄包装，统一入口不变。

### 完成定义（Definition of Done）

| 项目 | 必须有的证据 |
|---|---|
| 官方 Skill | 安装路径与版本、完整 references、实际发现验证 |
| Webman Rules | 正负 fixture、规则真实运行、违规非零退出 |
| Business Laws | 经批准规格、测试映射、独立模型、真实 SUT 结果、反例复现 |
| Verification Engine | doctor、独立环境、真实测试、结构化原始报告、超时处理 |
| Vue 3 验证 | 真实功能操作、真实 API、必要视口及 approved baseline、失败证据 |
| Correction Engine | 真实或受控 red/green、长期保护、可追溯记录 |
| Quality Gate | 正常放行和异常阻断证据、实际权限边界、不能绕过的 CI/发布配置 |
| 复用能力 | 第二项目实际接入成功，不包含试点业务依赖 |

未达到相应行要求时只能标注“部分实现/未验证”，不能宣布完整 Harness 已建成。

---

## 11. 可直接交给 Codex / Claude Code 的实施指令

将本文件放入项目根目录，先从一个项目开始。建议在新的 Git 分支使用以下指令。涉及依赖安装、环境资源创建、规格批准、CI 权限设置的行为仍需真实授权，不允许 Agent 自行伪造确认。

```text
请阅读仓库根目录的 WEBMAN-HARNESS.md，按其要求为当前 Webman + Vue 3 项目建设 Webman Harness。

目标：落地 Webman Rules、Business Laws & Oracle、Verification Engine、Correction Engine、Quality Gate 五个组件，并整合官方 https://github.com/webman-php/skills 的 webman-development Skill。

先执行 P0：检查实际 PHP/Webman/Workerman/ORM/Vue/Node 版本、目录、composer.lock、前端 lockfile、路由、中间件、事件循环、控制器复用、数据库、Redis、队列、测试、CI 和现有规范。生成 specs/PROJECT.md、架构与风险盘点、harness/project.json 草稿。不得暴露秘密或访问生产系统。

保留现有项目架构、ORM、组件库、API 协议、业务逻辑和测试工具；除非必要且获批准，不进行依赖大版本升级或全量重构。检查官方 Skill 的完整安装路径和 discoverability，不改写官方内容。

随后按 P1 到 P4 分阶段实施。先构建真实 CLI、隔离测试环境、规则与规则自身测试，再建立独立业务 Law/Oracle/真实系统适配器和 Vue Playwright 验证，最后落实 Correction 和受保护 Gate。不能只建目录、写说明或生成空壳命令。所有示例中的路径、业务状态、命令和配置必须根据当前项目实际代码调整。

从权限/租户隔离、一个核心业务不变量、一个真实 Vue 功能闭环选择试点。对不明确的业务语义写为 draft 并提交确认；不得将当前代码当成验收标准。先用受控旧实现/临时故障证明关键测试能失败，再验证正确实现通过。

要求独立、可执行、可复现、可追溯：每个检查具有真实命令、稳定 ID、退出码和证据；任何缺失、跳过、零用例、超时、报告不匹配必须阻断对应 Gate；禁止擅自降低检查级别、更新视觉基准、修改已批准验收标准或跳过测试。所有测试必须在专用隔离环境运行。

每阶段输出：变更文件、执行命令、真实结果、证据路径、未运行/失败项、架构决策、风险和下一阶段前置条件。遵守官方 Skill 对安装、数据操作、reload/restart 的授权边界；不自动部署或操作生产。

P4 完成后再提出公共 Composer library 提取方案，在第二个项目验证通用性。不要为每个项目重新维护一份 Harness Core。
```

如果项目尚未建测试环境、业务规则不明确或没有 CI 管理权限，Agent 应先完成可执行的基础部分和盘点，列出缺失的授权/配置/规格，等待维护者确认相关外部操作；不能使用假测试、假报告代替。

## 12. 参考资料、核验范围与假设

- [Webman 官方 Skills 仓库](https://github.com/webman-php/skills)；[README](https://github.com/webman-php/skills/blob/main/README.md)；[主 Skill](https://github.com/webman-php/skills/blob/main/skills/webman-development/SKILL.md)；[测试与调试参考](https://github.com/webman-php/skills/blob/main/skills/webman-development/references/testing-and-debugging.md)。已通过 GitHub 读取仓库元数据、README、文件树、主 Skill 和专项参考；文中的安装方式来自该仓库，不代表已经在你的项目中安装。
- [Webman 官方文档](https://www.workerman.net/doc/webman/)；[单元测试](https://www.workerman.net/doc/webman/components/unitest.html)；[命令行](https://www.workerman.net/doc/webman/plugin/console.html)；[协程](https://webman.workerman.net/doc/zh-cn/coroutine/coroutine.html)。
- [PHPStan 自定义规则](https://phpstan.org/developing-extensions/rules)、[规则测试](https://phpstan.org/developing-extensions/testing)、[Baseline](https://phpstan.org/user-guide/baseline)、[配置](https://phpstan.org/config-reference)；[Symfony Process](https://symfony.com/doc/current/components/process.html)。
- [Playwright 配置](https://playwright.dev/docs/test-configuration)、[截图断言](https://playwright.dev/docs/api/class-pageassertions)、[Vue Test Utils](https://test-utils.vuejs.org/)、[Vitest](https://vitest.dev/)、[Playwright 无障碍测试](https://playwright.dev/docs/accessibility-testing)。
- [Deptrac](https://github.com/deptrac/deptrac)、[Eris](https://github.com/giorgiosironi/eris)、[Infection](https://github.com/infection/infection)、[Schemathesis](https://schemathesis.readthedocs.io/)。
- [GitHub 分支保护](https://docs.github.com/en/repositories/configuring-branches-and-merges-in-your-repository/managing-protected-branches/about-protected-branches)、[CODEOWNERS](https://docs.github.com/en/repositories/managing-your-repositorys-settings-and-features/customizing-your-repository/about-code-owners)。
- 方法论参考：[poteto.fyi](https://poteto.fyi/)。这里设计的 Harness 是独立方案，不声称官方 Webman Skill 已实现五个组件，也不声称 PHP 有与 TanStack Oracles 完全等价的现成框架。

**本文档的实施假设**：优先 Linux/WSL2/容器，示例后端 PHP 8.1+（Randomizer 示例 8.2+），前端 Vue 3/Vite，示例使用 pnpm 和 PHPUnit，示例 CI 使用 GitHub Actions。具体版本、路径、ORM、业务协议、数据库版本与审批权限需按每个项目核对。没有获取你的实际项目源码、配置和 lockfile，因此代码片段属于参考实现/接口契约，部分明确为伪代码或需替换的配置；不能把它当已经完整安装运行的成品包。实际依赖兼容、真实 HTTP、并发、Vue UI 与分支保护必须在项目中验证。手册采用“公共核心 + 项目适配器 + 项目规格”的方式，先试点再复用，而非一次性全仓重构。
