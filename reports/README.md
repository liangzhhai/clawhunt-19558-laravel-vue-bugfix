# 真实运行日志

`ci/verify_all.sh` 在 GitHub Actions ubuntu-latest（PHP 8.3 / Node 22）上由
`.github/workflows/verify.yml` 触发运行，stdout 原样转存为下列文件，未修改、未写「预期输出」：

- `ci_environment.log`：运行环境与版本
- `repro_before.log`：初始缺陷 workspace 的复现结果
- `apply.log`：应用参考解的输出
- `verify_after.log`：参考解验收结果
- `server_smoke.log`：真实启动服务后的 GET/POST 往返
- `mutant_check.log`：变异体与第二套正确实现、恢复参考解的逐次验收结果

日志由 CI artifact `p19558-verifier-logs` 归档后回填，交付 commit 内即为原始日志文本。
