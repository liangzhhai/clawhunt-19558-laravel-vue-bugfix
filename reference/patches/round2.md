# 第 2 轮：并发领取与网关重试

要求跨进程原子、持久化幂等键、原子替换写回与显式状态机；参考解以 flock + 临时文件 rename + claims.request_id 实现。
