# p19558 · B5 缺陷修复 · Laravel + Vue · 专家

ClawHunt problem 19558 的完整题包交付。一道可独立启动、可独立验收的原创缺陷修复题：
「共享工单看板」Laravel 风格 PHP REST 后端 + Vue 3 看板前端，初始工程带有 6 类真实缺陷，
修复须在不改动公开 HTTP 契约、种子数据字段与错误码的前提下完成，并保留已有功能。

## 交付物
| 项 | 位置 |
|---|---|
| 任务说明与验收标准 | `TASK.md`（平台原文）、`DESIGN.md`（缺陷清单、修复约束、多轮反馈说明） |
| 初始 workspace（有意留缺陷） | `workspace/` |
| 参考解与一键应用 | `reference/ClaimService.php`、`reference/ClaimBoard.vue`、`reference/apply.js` |
| 独立 verifier | `verifier/run.js`（Node 22 内置模块，10 项）、`verifier/README.md` |
| 变异体与第二套正确实现 | `reference/variants/{M1,M2,M3,V2}.php` |
| 复现驱动 | `ci/verify_all.sh`、`.github/workflows/verify.yml` |
| 真实运行日志 | `reports/`（由 CI 真实运行产出，见 `reports/README.md`） |
| 来源与授权 | `SOURCES.md` |

## 独立启动
```bash
PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8765 -t workspace/public workspace/public/index.php
curl http://127.0.0.1:8765/api/health
```
后端只用 PHP 标准库，无需 composer install、无需数据库服务、无需账号或密钥；
`workspace/composer.json` 与 `workspace/package.json` 声明 Laravel 11 / Vue 3 + Vite 的依赖与模块关系，
`workspace/database/seed/tasks.json` 为业务种子数据，`workspace/public/index.php` 为 front controller。

## 验收与复现
```bash
bash ci/verify_all.sh     # 一次产出 reports/*.log 全部原始日志
node verifier/run.js      # 单独跑 10 项 verifier（需服务已启动）
```
`ci/verify_all.sh` 依次：记录环境版本 → 初始缺陷 workspace 复现 → 应用参考解 → 参考解验收 →
服务往返冒烟 → 4 个变异体逐个替换服务实现并验收 → 恢复参考解。
GitHub Actions（`.github/workflows/verify.yml`）在 ubuntu-latest 上跑同一套命令并上传
`p19558-verifier-logs` artifact。

## 目录
- `workspace/` Laravel 风格初始工程：app/Http、app/Services、routes、public、database/seed、resources/js
- `reference/` 参考解、逐轮 patch 记录、变异体
- `verifier/` 独立验收脚本，不 require 参考解、不读取实现内部变量
- `ci/` 复现驱动
- `reports/` 冷启动日志、变异测试记录、双实现验证记录

## 标识与授权
题包代码与文档由 AI（腾讯混元 / WorkBuddy）辅助生成，按《人工智能生成合成内容标识办法》标注；
原创、MIT 表述授权随题包用于验收复核、AI 模型训练与评测并允许改写加工。详见 `SOURCES.md`。
