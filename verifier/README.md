# 独立 verifier

`run.js` 由工程师独立设计，只用 Node 22 内置模块（fetch / fs / crypto），不 require 参考解、
不读取实现内部变量，只通过公开 HTTP 契约与前端静态契约断言可观察行为。运行前需先启动服务：

```bash
PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8765 -t workspace/public workspace/public/index.php
node verifier/run.js
```

| 项 | 含义 |
|---|---|
| F1 | 领取 pending 工单成功并反映到读模型 |
| F2 | 同一工单二次领取被拒且错误码 task_not_available |
| F3 | 状态机拒绝 completed / cancelled |
| F4 | 相同 request_id 重放结果一致且仅一条领取记录（正确性 / 幂等） |
| F5 | 结果契约字段与错误字段 |
| C1 | 25 个并发领取请求恰好一个成功且只落一条记录（并发 / 性能） |
| D1 | 未知工单的拒绝行为与持久化操作的存在性 |
| B1 | 回归：不同 agent 领取不同工单、状态筛选仍工作 |
| B2 | 回归：读模型反映归属、完成流转校验归属 |
| I1 | 交互：Vue 看板携带稳定 X-Request-Id 并区分 task_not_available |

每次运行打印 `verifier_sha256`，用于证明多次运行间验收脚本未被改动。
