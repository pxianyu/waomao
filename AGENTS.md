# waimao Agent Guide

## Project Context

- This is a monorepo with a Webman + Laravel Eloquent + MySQL + Redis backend and a Vue frontend.
- The backend runs on PHP 8.3. Shared application code is under backend/app/.
- SaaS platform, merchant, and dealer code live in backend/app/platform/, backend/app/merchant/, and backend/app/dealer/. Each has an explicit route.php included by backend/config/route.php.
- Keep table definitions in backend/app/database/tables/ and wire schema initialization through MenuPermissionSchemaService. The platform maintenance endpoint and `php webman waimao:migrate-seed` share that entry point.
- The PC frontend is web/art-design-pro/. The dealer and salesperson H5 frontend is web/h5/. PC dynamic routes come from backend menus.
- .agentdocs/index.md is the navigation entry for project plans, workflow records, and evidence. Preserve unrelated user changes in the working tree.

## Module Map

| Module | Type | Path | What it owns | How to run | Tests/validation | Docs | AGENTS |
| --- | --- | --- | --- | --- | --- | --- | --- |
| Backend | Webman | backend/ | Shared PHP runtime and database access | Run from backend/; Windows entrypoint is php windows.php | php -l changed PHP files; backend smoke checks | .agentdocs/index.md | backend/AGENTS.md |
| Platform | Webman | backend/app/platform/ | Platform admins, packages, tenants, settings, maintenance, operation logs, and impersonation | Runs through Backend | Route/auth/permission smoke checks | .agentdocs/workflow/ | backend/AGENTS.md |
| Merchant | Webman | backend/app/merchant/ | Merchant auth, menus, permissions, data scope, and business APIs | Runs through Backend | Tenant isolation, data-scope, and API checks | .agentdocs/workflow/ | backend/AGENTS.md |
| Dealer | Webman | backend/app/dealer/ | Dealer auth, catalogue, ordering, quotation, fulfillment, and billing | Runs through Backend | Dealer account, channel scope, and trading HTTP checks | .agentdocs/workflow/ | backend/AGENTS.md |
| Frontend | Vue 3 + Vite | web/art-design-pro/ | Platform pages, merchant pages, auth state, dynamic menus, and API calls | pnpm dev | pnpm lint or pnpm build | .agentdocs/index.md | Root AGENTS.md |

## Cross-Module Workflow

- The frontend calls /api/auth/login through web/art-design-pro/src/api/auth.ts. Platform responses use identityType=platform_admin and /platform/selector. Merchant responses use identityType=tenant_user and the first authorized menu as defaultRoute.
- Platform calls use /api/platform/* and PlatformTokenAuthMiddleware. Merchant calls use the /api group and TokenAuthMiddleware. The opposite token must remain rejected with 403.
- When changing an API, trace the backend route to middleware, controller, service, repository/model, and side effects, then update the matching frontend API type, store, view, or router behavior.
- Platform impersonation is an explicit platform operation. Returning to the platform must switch the token and clear merchant menus, tabs, and dynamic-route state.

## Code Discovery

- A .codegraph/ index exists. Run codegraph status, then use codegraph explore, node, callers, or callees for route, class, and call-chain discovery before broad text search.
- Do not initialize, rebuild, or install CodeGraph merely because the directory exists. Sync or rebuild only when the index is stale or the task requires it.
- For a route or behavior issue, trace public route -> middleware -> controller -> service -> repository/model -> queue, export, notification, or other side effect.
- Read the current source, migration provider, schema, and consumer code before proposing fields, limits, validation, compatibility behavior, or permissions.
- Use structured parsers or repository tools for JSON, YAML, SQL, and other structured data. Use rg for strings and configuration when graph search is insufficient.

## Architecture and Reuse

- Follow the existing Controller -> Service -> Repository/Model boundary. Keep controllers responsible for request input, validation, service calls, and response formatting.
- Reuse existing BaseController response helpers, services, repositories, models, validators, permission policies, and request utilities.
- Define routes explicitly in the owning application's route.php. Keep default routes disabled in backend/config/route.php and apply the matching platform, merchant, or dealer authentication middleware.
- Handwrite PC menu rows in MaintenanceService::setVueMenu(); the application reads the synchronized Vue menu table and filters by role and package grants.
- Do not add a wrapper, compatibility layer, dependency, or speculative abstraction for a single caller. Keep changes inside the module boundary implied by the task.
- Preserve existing soft-delete, status, package, payment, order, inventory, and finance semantics. Do not perform unrelated refactors or metadata cleanup.

## Tenant and Data Rules

- Merchant tenant identity comes from the authenticated Bearer token: TokenAuthMiddleware resolves it and CurrentUserContext provides the request-scoped tenantId. Never treat a frontend tenant_id, merchant_id, user ID, or record ID as authorization.
- The merchant isolation key is tenant_id. Tenant-bearing models and queries must use TenantScope or TenantScopeFilter; direct joins and aggregate queries must apply a qualified tenant filter to every tenant-bearing table.
- Platform routes under /api/platform/ are intentionally cross-tenant management paths. They require PlatformTokenAuthMiddleware, PlatformCurrentContext, and the platform permission policy. Do not apply merchant context blindly, and do not expose platform-wide reads through merchant routes.
- Tenant isolation and row-level data scope are separate checks. DataScopeService resolves SELF, department, department-and-children, or ALL user ownership; DataScopeFilter must be applied to lists, details, writes, exports, and reports where ownership matters.
- Resolve every frontend-supplied customer, product, order, inventory, finance, export-task, or download ID through the current tenant and applicable data scope before reading or mutating it.
- TenantPackagePermissionService limits merchant permissions by the active package. Package permissions are an upper bound on role permissions, not a replacement for tenant isolation or data scope.

## Authentication and Runtime

- Platform tokens and merchant tokens are separate contracts. Keep PlatformCurrentContext and CurrentUserContext request-scoped and reject the opposite token at the middleware boundary.
- Platform impersonation tokens carry platform-admin context. Preserve audit logging and clear the merchant context when returning to the platform.
- The backend runs as long-lived Webman workers. Do not store mutable request, user, tenant, or permission state in static properties; use the existing support Context pattern.
- backend/start.php and backend/config/process.php are the runtime entrypoints. Redis sessions, locks, export tasks, notifications, and retries must have intentional TTL, ownership, and idempotency behavior.
- Never log Bearer tokens, passwords, payment credentials, or full sensitive contact data.

## Task Documents and Goal

- For complex or cross-module code work, read .agentdocs/index.md and the current workflow document it points to before editing.
- Create or update a workflow document only when the work needs a durable execution or verification record. Keep it factual: current call chain, decisions, changed files, evidence, blockers, and next action.
- Do not use a task document as a substitute for current source inspection, Goal state, or real validation.

## Validation

- Backend syntax: from backend/, run php -l on every changed PHP file.
- Frontend changes: from web/art-design-pro/, run the narrowest applicable pnpm lint or pnpm build; the build includes vue-tsc --noEmit.
- Route, auth, permission, or tenant changes must verify the real route, middleware, identity, tenant context, failure status, and representative API behavior.
- User-visible changes should be checked through the actual frontend flow when possible. Browser UI evidence is required for business acceptance; read-only API, SQL, or static checks are supporting evidence only.
- Run git diff --check and report exact blockers when full validation is unavailable. Never claim a check that was not run.

<!-- SPECKIT START -->
For additional context about technologies, project structure, shell commands, and other constraints, read the current plan in .agentdocs/.
<!-- SPECKIT END -->
