# 经销商余量取消与付款凭证更正

- #49。商户和经销商取消均在订单锁内调用 DealerOrderService::cancelRemaining。SalesOrder 记录已发、取消数量与状态，DealerCompensationService 根据同一规则下的已受理退货核算固定提成差额。DealerCreditService 仅汇总待发订单，独立累计应收。
- #50。经销商付款登记沿用渠道校验和客户锁。退回凭证的更正必须指向同流水、同账套、同渠道最新拒绝记录。原记录留存，新凭证独立审核。部署前执行 php webman waimao:migrate，新增 replaces_id，先建版本唯一索引再移除旧索引。旧数据默认为首次登记。
- #48。webman/database 通过 illuminate/http 引入 Guzzle。PHP 测试入口、浏览器转发和探针采用 Workerman 客户端，CLI 使用 Revolt 调度，安装依赖后重启进程。
- 隔离库 audit-4850 复现待履约金额 -200、按单固定提成缺少 -12、拒绝后重交误报成功。修复后两个定向用例通过 207 断言，证据在 .harness-artifacts/before49.log、before49fixed.log、after49.log。回归覆盖取消与退款两种顺序、部分退货、更正重放及旧审核拒绝。
