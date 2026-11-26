<?php

namespace App\Services\New\Platform;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class QueueMonitorService
{
    public function getPendingByQueue(): array
    {
        if (! Schema::hasTable('jobs')) {
            return [];
        }

        return DB::table('jobs')
            ->selectRaw('queue, count(*) as pending, min(created_at) as oldest_created_at, sum(attempts > 0) as retried')
            ->groupBy('queue')
            ->orderBy('queue')
            ->get()
            ->map(fn (object $row) => [
                'queue' => $row->queue,
                'pending' => (int) $row->pending,
                'retried' => (int) $row->retried,
                'oldest_age_seconds' => max(0, now()->timestamp - (int) $row->oldest_created_at),
            ])
            ->all();
    }

    public function getFailedCount(): int
    {
        return Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;
    }

    public function getFailedList(int $dataLimit = 25, ?int $page = null): LengthAwarePaginator
    {
        if (! Schema::hasTable('failed_jobs')) {
            return new LengthAwarePaginator([], 0, $dataLimit);
        }

        return DB::table('failed_jobs')
            ->select(['id', 'uuid', 'connection', 'queue', 'payload', 'exception', 'failed_at'])
            ->latest('id')
            ->paginate(perPage: $dataLimit, page: $page);
    }

    public function retry(string $uuid): bool
    {
        return Artisan::call('queue:retry', ['id' => [$uuid]]) === 0;
    }

    public function retryAll(): bool
    {
        return Artisan::call('queue:retry', ['id' => ['all']]) === 0;
    }

    public function delete(string $uuid): bool
    {
        return Artisan::call('queue:forget', ['id' => $uuid]) === 0;
    }

    public function displayName(string $payload): string
    {
        return (string) (json_decode($payload, true)['displayName'] ?? 'Unknown');
    }
}
