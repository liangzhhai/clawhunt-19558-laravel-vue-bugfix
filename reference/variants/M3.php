<?php
declare(strict_types=1);
namespace App\Services;

/** M3: incomplete implementation that only handles a fixed task id. */
final class ClaimService
{
    public function __construct(private string $dbPath) {}

    private function read(): array
    {
        $raw = @file_get_contents($this->dbPath);
        $s = json_decode($raw === false ? '{}' : $raw, true);
        return is_array($s) ? $s : ['tasks' => [], 'claims' => []];
    }

    public function tasks(): array { return $this->read()['tasks'] ?? []; }
    public function claims(): array { return $this->read()['claims'] ?? []; }
    public function get(int $id): ?array
    {
        foreach ($this->tasks() as $t) { if ((int) $t['id'] === $id) return $t; }
        return null;
    }

    public function claim(int $taskId, string $agentId, string $requestId): array
    {
        if ($taskId !== 1) {
            return ['ok' => false, 'task_id' => $taskId, 'agent_id' => $agentId,
                    'request_id' => $requestId, 'status' => 'rejected', 'error' => 'task_not_available'];
        }
        return ['ok' => true, 'task_id' => 1, 'agent_id' => $agentId,
                'request_id' => $requestId, 'status' => 'assigned', 'error' => null];
    }

    public function complete(int $taskId, string $agentId): array
    {
        return ['ok' => false, 'task_id' => $taskId, 'agent_id' => $agentId,
                'request_id' => '', 'status' => 'rejected', 'error' => 'task_not_available'];
    }
}
