# 初始 workspace（有意留缺陷）

Laravel 风格工程。`public/index.php` 是无需 composer 依赖的 front controller，
`php -S` 可直接启动；`app/Services/ClaimService.php` 是业务核心（当前为缺陷版），
`resources/js/ClaimBoard.vue` 是 Vue 3 看板（当前为缺陷版）。

```bash
PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8765 -t public public/index.php
```

`routes/api.php` 记录路由声明（与 front controller 一一对应），
`database/seed/tasks.json` 是业务种子数据，模块关系与依赖见 `composer.json` / `package.json`。
缺陷清单与修复约束见根目录 `DESIGN.md`。
