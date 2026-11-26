<?php

namespace Modules\AI\app\Services\New\Job;

use App\Services\BaseService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\AI\app\Models\AiUsageEntry;

class AiUsageLedgerService extends BaseService
{
    private const LOCK_SECONDS = 10;

    public function __construct(AiUsageEntry $aiUsageEntry, private readonly AiJobSettingsService $settings)
    {
        parent::__construct($aiUsageEntry);
    }

    public function getBalance(int $sellerId): array
    {
        $from = now()->startOfMonth();
        $rows = $this->query()
            ->where('seller_id', $sellerId)
            ->where('created_at', '>=', $from)
            ->selectRaw('entry_type, sum(credits) as credits, sum(cost_amount) as cost')
            ->groupBy('entry_type')
            ->get()
            ->keyBy('entry_type');

        $allowance = (int) $this->settings->value('monthly_credits') + (int) ($rows[AiUsageEntry::ENTRY_GRANT]->credits ?? 0);
        $used = (int) ($rows[AiUsageEntry::ENTRY_DEBIT]->credits ?? 0) - (int) ($rows[AiUsageEntry::ENTRY_REFUND]->credits ?? 0);

        return [
            'period_start' => $from->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'allowance' => $allowance,
            'used' => max(0, $used),
            'remaining' => max(0, $allowance - max(0, $used)),
            'cost_this_period' => round((float) ($rows[AiUsageEntry::ENTRY_DEBIT]->cost ?? 0), 4),
        ];
    }

    public function getListForSeller(int $sellerId, int $dataLimit = 20, ?int $page = null): LengthAwarePaginator
    {
        return $this->query()->where('seller_id', $sellerId)->latest('id')->paginate(perPage: $dataLimit, page: $page);
    }

    public function getList(?int $sellerId = null, int $dataLimit = 25, ?int $page = null): LengthAwarePaginator
    {
        return $this->query()
            ->when($sellerId !== null, fn ($query) => $query->where('seller_id', $sellerId))
            ->latest('id')
            ->paginate(perPage: $dataLimit, page: $page);
    }

    public function hold(int $sellerId, int $jobId, string $kind, int $credits, float $cost, string $currency, ?string $provider): ?Model
    {
        return Cache::lock('ai-credits:'.$sellerId, self::LOCK_SECONDS)->block(self::LOCK_SECONDS, function () use ($sellerId, $jobId, $kind, $credits, $cost, $currency, $provider): ?Model {
            return DB::transaction(function () use ($sellerId, $jobId, $kind, $credits, $cost, $currency, $provider): ?Model {
                if ($this->getBalance($sellerId)['remaining'] < $credits) {
                    return null;
                }

                return $this->query()->create([
                    'seller_id' => $sellerId,
                    'job_id' => $jobId,
                    'kind' => $kind,
                    'entry_type' => AiUsageEntry::ENTRY_DEBIT,
                    'credits' => $credits,
                    'cost_amount' => $cost,
                    'currency' => $currency,
                    'provider' => $provider,
                    'note' => 'job_created',
                ]);
            });
        });
    }

    public function canAfford(int $sellerId, int $credits): bool
    {
        return $this->getBalance($sellerId)['remaining'] >= $credits;
    }

    public function refund(int $sellerId, int $jobId, string $kind, int $credits, string $currency, string $note): Model
    {
        return $this->query()->create([
            'seller_id' => $sellerId,
            'job_id' => $jobId,
            'kind' => $kind,
            'entry_type' => AiUsageEntry::ENTRY_REFUND,
            'credits' => $credits,
            'cost_amount' => 0,
            'currency' => $currency,
            'note' => $note,
        ]);
    }

    public function grant(int $sellerId, int $credits, ?string $note = null): Model
    {
        return $this->query()->create([
            'seller_id' => $sellerId,
            'kind' => 'grant',
            'entry_type' => AiUsageEntry::ENTRY_GRANT,
            'credits' => $credits,
            'cost_amount' => 0,
            'currency' => 'USD',
            'note' => $note !== null ? mb_substr($note, 0, 255) : null,
        ]);
    }
}
