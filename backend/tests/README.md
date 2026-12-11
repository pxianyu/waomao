# Backend automated tests

默认测试不会连接数据库或启动服务：

```powershell
composer test
composer test:all
```

数据库集成测试必须使用独立测试库，库名以 `_test` 或 `_testing` 结尾：

```powershell
$env:RUN_DB_TESTS = '1'
$env:TEST_DB_DATABASE = 'waimao_testing'
composer test:integration
```

HTTP 测试只允许本机地址。服务应以 `APP_ENV=testing`、单 worker 和独立端口运行：

```powershell
$env:RUN_HTTP_TESTS = '1'
$env:TEST_BACKEND_URL = 'http://127.0.0.1:18787'
composer test:http
```

独立 `test:http` 会枚举全部路由，但正确身份只真实分发 GET；非 GET 的正确身份探测会跳过，避免对现有本机开发服务执行维护或写操作。缺 token 和错误身份检查仍覆盖全部路由。要执行包括所有非 GET 正确身份探测在内的完整 HTTP 矩阵，使用下述隔离 `test:complete`。数据库维护和菜单维护由 `HttpMaintenance` 在完整 HTTP 套件末尾各执行一次，不在普通路由探测中重复触发。

GET 路由另有业务成功门禁：全部 270 条 GET 都必须真实返回成功，其中 237 条 JSON 响应必须为 `code=0`，33 条文件响应必须为 HTTP 200 且响应体非空。客户、产品、产品目录、报价、寄样、销售、采购、出运、盘点、出库、平台租户、组织、角色、用户、客户跟踪、订单跟踪、入库单、库存流水、模板、导出任务和利润接口使用当前租户及数据范围内的真实夹具；测试临时创建的记录、任务和文件会在类级清理。`RouteAuthenticationTest::GET_ROUTES_REQUIRING_FIXTURE` 必须保持为空，新增加但无法成功执行的 GET 会直接导致门禁失败，不能降级成“只完成分发”。

POST 的业务成功覆盖由专项生命周期测试承担，不以普通路由探测的 `2xx/非鉴权错误` 代替。目前认证、平台租户、角色/用户、客户、产品、报价、销售订单、导出任务、工作台和字典配置已有真实写入与读回场景；工作台日程、任务和便签覆盖创建、更新、分配、校验、删除、重复删除及测试数据清理。客户 4 个字典场景和基础资料 12 个字典场景的 32 条保存/删除路由均覆盖创建、列表回读、更新、场景字段、空值校验、删除后不可见和重复删除；另覆盖客户 4 类、基础资料 8 类业务引用阻止删除，以及跨租户 ID 不能用于更新。尚未进入专项生命周期的 POST 仍只能计为路由/鉴权覆盖。

完整 runner 会在显式确认后重建测试库、清理专用 Redis、运行迁移，在 Windows 启动 `windows.php`、其他系统执行 `start.php start` 并轮询 `/health`，然后执行 HTTP 测试并回收 Webman 进程。它不会修改默认 `composer test:all` 的安全快速行为：

```powershell
$env:APP_ENV = 'testing'
$env:TEST_DB_DATABASE = 'waimao_testing'
$env:TEST_DB_USERNAME = 'root'
$env:TEST_DB_PASSWORD = '<test-only-password>'
$env:TEST_DB_DUMP = '../waimao_crm.sql'
$env:TEST_DB_RESET_CONFIRM = '1'
$env:TEST_REDIS_RESET_CONFIRM = '1'
$env:TEST_REDIS_DATABASE = '15'
$env:TEST_HTTP_PORT = '18787'
composer test:complete
```

`TEST_DB_RESET_CONFIRM=1` 和 `TEST_REDIS_RESET_CONFIRM=1` 是有意的破坏性确认；数据库名仍必须以 `_test` 或 `_testing` 结尾，Redis DB 必须 >=10。完整 runner 只从 `TEST_HTTP_PORT` 派生 `http://127.0.0.1:<port>`，避免启动端口和测试地址分叉。测试环境会在加载 Webman 配置前覆盖数据库和 Redis 配置，并拒绝生产式库名或 Redis 0-9。

本机以外的测试资源还必须精确确认目标主机：`TEST_DB_RESET_HOST_CONFIRM` 必须等于 `TEST_DB_HOST`，`TEST_REDIS_RESET_HOST_CONFIRM` 必须等于 `TEST_REDIS_HOST`。这保留远程 CI 服务的能力，同时避免通用 `=1` 确认误删共享 MySQL 或清空共享 Redis。
