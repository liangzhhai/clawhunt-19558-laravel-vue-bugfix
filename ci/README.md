# 复现驱动

`verify_all.sh` 在 ubuntu-latest 上以 PHP 内置服务器（4 worker）+ Node 22 运行，
依次产出 `reports/` 下的原始日志。所有日志均为真实进程 stdout 转存，不含预期输出文本。

工作流 `.github/workflows/verify.yml` 在 push 时触发同一脚本并上传
`p19558-verifier-logs` artifact。
