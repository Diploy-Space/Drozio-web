<?php

namespace App\Console\Commands;

use App\Services\New\Platform\IdempotencyService;
use Illuminate\Console\Command;

class PruneIdempotencyKeys extends Command
{
    protected $signature = 'drojio:prune-idempotency-keys';

    protected $description = 'Delete expired idempotency keys';

    public function handle(IdempotencyService $idempotencyService): int
    {
        $this->info('Deleted '.$idempotencyService->deleteExpired().' expired idempotency key(s).');

        return self::SUCCESS;
    }
}
