# 题面设计说明（缺陷清单、修复约束、多轮反馈）

## 业务场景
共享工单看板：多个 agent 通过 REST 领取工单、完成工单；Vue 3 看板展示工单状态并反馈冲突。
种子数据含 5 个工单（3 pending、1 completed、1 cancelled）与空的领取记录。

## 公开 HTTP 契约（不得改动）
| 方法 | 路径 | 说明 |
|---|---|---|
| GET | /api/health | 健康检查 |
| POST | /api/reset | 重置为种子状态（验收隔离用） |
| GET | /api/tasks?status= | 工单与领取记录，`{tasks, claims, count}` |
| POST | /api/tasks/{id}/claim | body `{agent_id, request_id}` 或头 `X-Request-Id`，返回 `{ok,task_id,agent_id,request_id,status,error}` |
| POST | /api/tasks/{id}/complete | body `{agent_id}` |
错误码：`unknown_task`(404)、`task_not_available`(409)、`not_owner`(409)。

## 初始 workspace 的缺陷（有意留）
1. `app/Services/ClaimService.php::claim` 无跨进程锁，read-modify-write 非原子 → 多 worker 并发重复领取。
2. 无持久化幂等键 → 相同 `request_id` 重放产生多条领取记录。
3. 无状态机：completed / cancelled 工单仍可领取。
4. `complete` 不校验归属与状态，任何人可完成他人工单。
5. `resources/js/ClaimBoard.vue` 不带稳定 `X-Request-Id`，冲突时不区分 `task_not_available`，只显示 failed。
6. 状态写回为普通覆写，无临时文件原子替换，异常中断会留下半写状态。

## 修复约束
- 不改 HTTP 路径、字段名、错误码与种子数据；
- 不改 `public/index.php`、`routes/api.php` 的路由声明；
- 修复后须仍支持列表筛选、读取模型、完成流转等既有功能（回归项）；
- 允许替换 `app/Services/ClaimService.php` 与 `resources/js/ClaimBoard.vue` 的实现，允许新增辅助文件。

## 参考解策略
在 `flock` 独占文件锁内完成状态读取、幂等键查询、状态机校验与领取记录追加；
写回采用临时文件 + `rename` 原子替换；`complete` 校验 `assigned_to` 与 `assigned` 状态；
Vue 看板生成稳定 request id 并按 `task_not_available` 显示专属冲突提示。
第二套正确实现 V2 采用事件溯源：append-only 事件日志 + 独占锁，每次从种子与事件重建状态，
策略不同但同样满足全部 10 项验收。

## 三轮需求变更（保留已有功能）
- 第 1 轮：基础领取与完成；
- 第 2 轮：加入并发领取与网关重试，要求幂等与原子；
- 第 3 轮：加入前端冲突反馈与状态筛选，要求前后端错误码一致、既有功能不回退。
逐轮 patch 记录见 `reference/patches/`，回归项 B1/B2/I1 对应第 3 轮约束。
