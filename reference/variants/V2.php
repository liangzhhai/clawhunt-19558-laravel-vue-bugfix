<?php
declare(strict_types=1);
namespace App\Services;

/** V2: second correct implementation using event sourcing (different architecture). */
final class ClaimService
{
    private string $seedPath;

    public function __construct(private string $dbPath)
    {
        $this->seedPath = __DIR__ . '/../../database/seed/tasks.json';
    }

    private function withLock(callable $fn): mixed
    {
        $h = fopen($this->dbPath . '.lock', 'c');
        if (!$h) throw new \RuntimeException('lock unavailable');
        if (!flock($h, LOCK_EX)) { fclose($h); throw new \RuntimeException('lock failed'); }
        try { return $fn(); } finally { flock($h, LOCK_UN); fclose($h); }
    }

    private function state(): array
    {
        $s = json_decode((string) @file_get_contents($this->seedPath), true);
        if (!is_array($s)) $s = ['tasks' => [], 'claims' => []];
        $ev = $this->dbPath . '.events';
        if (!is_file($ev)) return $s;
        foreach (file($ev, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $e = json_decode($line, true);
            if (!is_array($e)) continue;
            if (($e['kind'] ?? '') === 'claim') {
                foreach ($s['tasks'] as $i => $t) {
                    if ((int) $t['id'] === (int) $e['task_id']) {
                        $s['tasks'][$i]['status'] = 'assigned';
                        $s['tasks'][$i]['assigned_to'] = $e['agent_id'];
                    }
                }
                $s['claims'][] = ['task_id' => $e['task_id'], 'agent_id' => $e['agent_id'],
                                  'request_id' => $e['request_id']];
            } elseif (($e['kind'] ?? '') === 'complete') {
                foreach ($s['tasks'] as $i => $t) {
                    if ((int) $t['id'] === (int) $e['task_id']) $s['tasks'][$i]['status'] = 'completed';
                }
            }
        }
        return $s;
    }

    private function append(array $e): void
    {
        file_put_contents($this->dbPath . '.events', json_encode($e, JSON_UNESCAPED_SLASHES) . "\n",
                          FILE_APPEND | LOCK_EX);
        file_put_contents($this->dbPath, json_encode($this->state(), JSON_UNESCAPED_SLASHES), LOCK_EX);
    }

    public function tasks(): array { return $this->state()['tasks'] ?? []; }
    public function claims(): array { return $this->state()['claims'] ?? []; }
    public function get(int $id): ?array
    {
        foreach ($this->tasks() as $t) { if ((int) $t['id'] === $id) return $t; }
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
            $s = $this->state();
            $found = false; $pending = false;
            foreach ($s['tasks'] as $t) {
                if ((int) $t['id'] !== $taskId) continue;
                $found = true; $pending = (($t['status'] ?? '') === 'pending');
            }
            if (!$found) return $this->result(false, $taskId, $agentId, $requestId, 'rejected', 'unknown_task');
            foreach ($s['claims'] as $c) {
                if (($c['request_id'] ?? null) === $requestId) {
                    return $this->result(true, (int) $c['task_id'], (string) $c['agent_id'],
                                        $requestId, 'assigned', null, ['replayed' => true]);
                }
            }
            if (!$pending) return $this->result(false, $taskId, $agentId, $requestId, 'rejected', 'task_not_available');
            $this->append(['kind' => 'claim', 'task_id' => $taskId, 'agent_id' => $agentId,
                           'request_id' => $requestId]);
            return $this->result(true, $taskId, $agentId, $requestId, 'assigned');
        });
    }

    public function complete(int $taskId, string $agentId): array
    {
        return $this->withLock(function () use ($taskId, $agentId) {
            $s = $this->state();
            foreach ($s['tasks'] as $t) {
                if ((int) $t['id'] !== $taskId) continue;
                if (($t['status'] ?? '') !== 'assigned') {
                    return $this->result(false, $taskId, $agentId, '', 'rejected', 'task_not_available');
                }
                if (($t['assigned_to'] ?? null) !== $agentId) {
                    return $this->result(false, $taskId, $agentId, '', 'rejected', 'not_owner');
                }
                $this->append(['kind' => 'complete', 'task_id' => $taskId, 'agent_id' => $agentId]);
                return $this->result(true, $taskId, $agentId, '', 'completed');
            }
            return $this->result(false, $taskId, $agentId, '', 'rejected', 'unknown_task');
        });
    }
}
