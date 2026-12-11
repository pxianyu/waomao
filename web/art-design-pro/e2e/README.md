# Browser E2E

E2E 使用真实 Vue 登录页，不在仓库中保存账号密码。运行前设置平台账号环境变量，并保证前端和后端已启动：

```powershell
$env:E2E_PLATFORM_USERNAME = '<platform username>'
$env:E2E_PLATFORM_PASSWORD = '<platform password>'
$env:E2E_TENANT_KEYWORD = '<tenant name or code>'
$env:E2E_BASE_URL = 'http://127.0.0.1:3006'
$env:E2E_BACKEND_URL = 'http://127.0.0.1:8787'
$env:E2E_HEADLESS = 'false'
$env:APP_ENV = 'testing'
$env:TEST_DB_DATABASE = 'waimao_testing'
$env:TEST_REDIS_DATABASE = '15'
pnpm test:e2e:headed
```

`E2E_TENANT_KEYWORD` 必须指向状态正常、套餐有效且具有报表导出权限的专用验收租户。导出任务用例会在当前测试库创建任务并在结束时清理，因此测试库名必须以 `_test` 或 `_testing` 结尾，Redis 库号必须不小于 10；非默认数据库账号时还需设置对应的 `TEST_DB_HOST`、`TEST_DB_PORT`、`TEST_DB_USERNAME` 和 `TEST_DB_PASSWORD`。`@full` 用例覆盖平台 token 不能访问商户 API、平台代理进入指定商户、商户 token 不能访问平台 API、运行时动态菜单全部叶子页面、390px 窄屏、返回平台以及旧 HTML 路由 404。报告和截图输出到仓库根目录 `test-results/`。
