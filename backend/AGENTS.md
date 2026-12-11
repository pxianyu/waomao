
## Webman 请求隔离强制规范

1. 所有请求级数据（uid、tenantId、request、token、
   orderId 等）不得存储在静态属性、全局变量、
   缓存的单例对象或长生命周期 Service 的可变属性中。

2. 允许使用构造函数和 private 属性，但必须证明
   对象是当前请求独立创建的，且不会逃逸到长生命周期容器。

3. 使用 Container::get() 之前，必须审查目标对象
   及其依赖对象是否持有请求状态。
   不能确认时，不得直接将其当作请求级对象。

4. Service 原则上保持无状态。
   请求级数据优先通过方法参数传递。
   必须保存状态时，使用请求独立实例。

5. 使用协程时，不得在多个协程之间共享可变的
   Service 实例、Query Builder、事务或活动数据库连接。
   跨调用请求数据优先使用受当前协程隔离的 Context。

6. 涉及认证、租户、订单等敏感状态时，必须执行
   同一 Worker 内不同用户交替请求测试。
   协程场景额外执行交错并发测试。

7. Code Review 时必须检查：
   static、单例、Container::get()、
   构造函数属性赋值、Bootstrap、Timer、闭包捕获。
   发现请求状态跨请求保留时，必须明确指出风险。

## Project Context

- This is a Webman + Laravel Eloquent + MySQL + Redis project.
- The PHP 8.3 business applications are `app/platform/`, `app/merchant/`, and `app/dealer/`. Each owns its explicit `route.php`.
- Maintain one `*DataBase` class per table in `app/database/tables/`. `MenuPermissionSchemaService::migrate()` calls each table's `init()` explicitly. The platform and CLI share `initMenuPermissionSystem()`.
- GatewayWorker and WebSocket code is under `plugin/webman/gateway/`.
- Route-first investigation starts from `app/liveapi/routes/`, `app/live/routes/`, or the route file named by the task.
- The task-document index is `.agentdocs/index.md`.
- The current branch and working tree may contain user changes; inspect status before modifying files.

## Code Discovery

- If `.codegraph/` exists, use CodeGraph before broad grep/glob for symbols, routes, classes, and call chains.
- For a route or behavior bug, trace: public route -> middleware -> controller -> service -> model/query -> queue/event -> external side effect.
- Read the actual current source and schema before proposing a field, limit, validation rule, or compatibility behavior.
- For string literals, configs, SQL files, and non-code files, use `rg` when CodeGraph is insufficient.

## Architecture and Reuse

- Follow the existing Controller -> Service -> Model structure.
- Reuse existing services, models, validators, queues, Redis key conventions, and response helpers.
- Do not create a wrapper, helper, compatibility layer, or new dependency for a single one-off caller.
- Keep changes within the modules and ownership boundaries implied by the request.
- Do not perform unrelated refactors, optimization, UI work, or metadata cleanup.

## Tenant and Data Rules

- Confirm the `uniacid` scope for every user, order, entitlement, configuration, and permission query.
- Do not use a frontend-provided `uid`, `uniacid`, UnionID, openid, phone number, or order ID as proof without resolving it through the authenticated context and server-side records.
- Cross-tenant reads require an explicit platform-level path and an explicit authorization check.
- Preserve existing soft-delete, status, expiration, and refund semantics.
- Before changing a limit or validation rule, inspect the database schema and the current generation/consumer code.

## Webman and Long-Running Runtime

- GatewayWorker and queue workers are long-lived processes. Do not keep mutable request, session, or user state in static properties.
- WebSocket hot paths must avoid per-heartbeat database queries, per-connect log floods, unbounded Redis key scans, and unnecessary allocations.
- Redis locks must have a bounded TTL and owner-safe release. Redis keys must have an intentional TTL and a documented lifecycle.
- Treat connect, reconnect, heartbeat, disconnect, timeout repair, worker restart, and duplicate delivery as separate states.
- Queue and event handlers must be idempotent because retries and duplicate delivery are expected.

## Authentication and Sensitive Data

- Keep platform contracts distinct: H5/公众号, 小程序, and other OAuth sources do not automatically share openid semantics.
- UnionID can be used for cross-AppID matching only after the open-platform relationship and AppID context are verified.
- Never log session keys, access tokens, raw payment credentials, full phone numbers, or plaintext activation tokens.
- Identity merge, phone reassignment, entitlement grant/revoke, refund, and payment-status changes are high-risk operations and require conflict handling plus audit evidence.

## Task Documents and Goal

- For complex or cross-module work, read `.agentdocs/index.md` and the relevant workflow documents before editing.
- Create or update one task document under `.agentdocs/workflow/` for the current feature, review, or remediation.
- Keep the task document factual: current call chain, decisions, changed files, verification evidence, blockers, and next action.
- Use Goal for the active top-level objective and completion state; do not use Goal as a substitute for the detailed task document.
- Do not put a temporary checklist, current branch status, or unfinished design into this file.

## Validation

- PHP syntax: `php -l <changed-file>`.
- Backend change: run the narrowest related PHPUnit/Pest test, queue check, database check, or endpoint verification available.
- Route or auth change: verify the real route, middleware, tenant context, and failure response.
- Redis/queue/WebSocket change: verify key shape, TTL, atomicity, duplicate delivery, reconnect, timeout, and restart behavior.
- Frontend or user-visible change: inspect the real page or client flow when possible.
- If full validation is blocked by local auth, missing service, or external credentials, record the exact blocker and the checks that did run.

<!-- SPECKIT START -->
For additional context about technologies to be used, project structure,
shell commands, and other important information, read the current plan
<!-- SPECKIT END -->
