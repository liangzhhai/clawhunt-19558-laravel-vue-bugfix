<?php
declare(strict_types=1);
namespace App\Services;

/** Reference solution: exclusive flock, atomic replace, persistent idempotency key, state machine. */
final class ClaimService
{
    public function __construct(private string $dbPath) {}

    private function read(): array
    {
        $raw = @file_get_contents($this->dbPath);
        $s = json_decode($raw === false ? '{}' : $raw, true);
        return is_array($s) ? $s : ['tasks' => [], 'claims' => []];
    }

    private function withLock(callable $fn): mixed
    {
        $h = fopen($this->dbPath . '.lock', 'c');
        if (!$h) throw new \RuntimeException('lock unavailable');
        if (!flock($h, LOCK_EX)) { fclose($h); throw new \RuntimeException('lock failed'); }
        try { return $fn(); } finally { flock($h, LOCK_UN); fclose($h); }
    }

    private function write(array $s): void
    {
        $tmp = $this->dbPath . '.tmp.' . getmypid();
        file_put_contents($tmp, json_encode($s, JSON_UNESCAPED_SLASHES), LOCK_EX);
        rename($tmp, $this->dbPath);
    }

    public function tasks(): array { return $this->read()['tasks'] ?? []; }
    public function claims(): array { return $this->read()['claims'] ?? []; }

    public function get(int $id): ?array
    {
        foreach ($this->tasks() as $t) {
            if ((int) $t['id'] === $id) return $t;
        }
        return null;
    }

    private function result(bool $ok, int $taskId, string $agentId, string $requestId,
                            string $status, ?string $error = null, array $extra = []): array
    {
        return array_merge(['ok' => $ok, 'task_id' => $taskId, 'agent_id' => $agentId,
                            'request_id' => $requestId, 'status' => $status, 'error' => $error], $extra);
    }

    public function claim(int $taskId, string $agentId, string $requestId): array
    {
        return $this->withLock(function () use ($taskId, $agentId, $requestId) {
            $s = $this->read();
            $idx = -1;
            foreach ($s['tasks'] as $i => $t) {
                if ((int) $t['id'] === $taskId) { $idx = $i; break; }
            }
            if ($idx < 0) return $this->result(false, $taskId, $agentId, $requestId, 'rejected', 'unknown_task');
            foreach ($s['claims'] as $c) {
                if (($c['request_id'] ?? null) === $requestId) {
                    return $this->result(true, (int) $c['task_id'], (string) $c['agent_id'],
                                        $requestId, 'assigned', null, ['replayed' => true]);
                }
            }
            if (($s['tasks'][$idx]['status'] ?? '') !== 'pending') {
                return $this->result(false, $taskId, $agentId, $requestId, 'rejected', 'task_not_available');
            }
            $s['tasks'][$idx]['status'] = 'assigned';
            $s['tasks'][$idx]['assigned_to'] = $agentId;
            $s['claims'][] = ['task_id' => $taskId, 'agent_id' => $agentId, 'request_id' => $requestId];
            $this->write($s);
            return $this->result(true, $taskId, $agentId, $requestId, 'assigned');
        });
    }

    public function complete(int $taskId, string $agentId): array
    {
        return $this->withLock(function () use ($taskId, $agentId) {
            $s = $this->read();
            foreach ($s['tasks'] as $i => $t) {
                if ((int) $t['id'] !== $taskId) continue;
                if (($t['status'] ?? '') !== 'assigned') {
                    return $this->result(false, $taskId, $agentId, '', 'rejected', 'task_not_available');
                }
                if (($t['assigned_to'] ?? null) !== $agentId) {
                    return $this->result(false, $taskId, $agentId, '', 'rejected', 'not_owner');
                }
                $s['tasks'][$i]['status'] = 'completed';
                $this->write($s);
                return $this->result(true, $taskId, $agentId, '', 'completed');
            }
            return $this->result(false, $taskId, $agentId, '', 'rejected', 'unknown_task');
        });
    }
}
