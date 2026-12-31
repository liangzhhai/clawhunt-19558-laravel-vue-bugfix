<?php
declare(strict_types=1);
namespace App\Services;

/** Defective claim service: no lock, no idempotency key, no state machine. */
final class ClaimService
{
    public function __construct(private string $dbPath) {}

    private function read(): array
    {
        $raw = @file_get_contents($this->dbPath);
        $s = json_decode($raw === false ? '{}' : $raw, true);
        return is_array($s) ? $s : ['tasks' => [], 'claims' => []];
    }

    private function write(array $s): void
    {
        file_put_contents($this->dbPath, json_encode($s, JSON_UNESCAPED_SLASHES));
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
                            string $status, ?string $error = null): array
    {
        return ['ok' => $ok, 'task_id' => $taskId, 'agent_id' => $agentId,
                'request_id' => $requestId, 'status' => $status, 'error' => $error];
    }

    public function claim(int $taskId, string $agentId, string $requestId): array
    {
        $s = $this->read();
        $idx = -1;
        foreach ($s['tasks'] as $i => $t) {
            if ((int) $t['id'] === $taskId) { $idx = $i; break; }
        }
        if ($idx < 0) return $this->result(false, $taskId, $agentId, $requestId, 'rejected', 'unknown_task');
        // B1: read-modify-write without a cross-process lock; no idempotency; no state machine.
        $s['tasks'][$idx]['status'] = 'assigned';
        $s['tasks'][$idx]['assigned_to'] = $agentId;
        $s['claims'][] = ['task_id' => $taskId, 'agent_id' => $agentId, 'request_id' => $requestId];
        $this->write($s);
        return $this->result(true, $taskId, $agentId, $requestId, 'assigned');
    }

    public function complete(int $taskId, string $agentId): array
    {
        $s = $this->read();
        foreach ($s['tasks'] as $i => $t) {
            if ((int) $t['id'] === $taskId) {
                // B4: no ownership / state check.
                $s['tasks'][$i]['status'] = 'completed';
                $this->write($s);
                return $this->result(true, $taskId, $agentId, '', 'completed');
            }
        }
        return $this->result(false, $taskId, $agentId, '', 'rejected', 'unknown_task');
    }
}
