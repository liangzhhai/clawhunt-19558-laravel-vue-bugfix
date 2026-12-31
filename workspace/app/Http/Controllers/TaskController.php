<?php
declare(strict_types=1);
namespace App\Http\Controllers;

use App\Services\ClaimService;

/** Thin controller: the front controller delegates the same contract. */
final class TaskController
{
    public function __construct(private ClaimService $service) {}

    public function index(?string $status = null): array
    {
        $tasks = $this->service->tasks();
        if ($status !== null) {
            $tasks = array_values(array_filter($tasks, fn($t) => ($t['status'] ?? '') === $status));
        }
        return ['tasks' => $tasks, 'claims' => $this->service->claims(), 'count' => count($tasks)];
    }

    public function claim(int $id, string $agentId, string $requestId): array
    {
        return $this->service->claim($id, $agentId, $requestId);
    }

    public function complete(int $id, string $agentId): array
    {
        return $this->service->complete($id, $agentId);
    }
}
