<?php

namespace App\Services\New\Creator;

use App\Models\CreatorLedgerEntry;
use App\Models\CreatorPayout;
use App\Services\BaseService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class CreatorLedgerService extends BaseService
{
    public function __construct(CreatorLedgerEntry $creatorLedgerEntry)
    {
        parent::__construct($creatorLedgerEntry);
    }

    public function append(int $creatorId, string $entryType, float $amount, Carbon $availableAt, ?int $commissionId = null, ?int $payoutId = null, ?string $note = null): Model
    {
        return $this->query()->create([
            'creator_id' => $creatorId,
            'entry_type' => $entryType,
            'amount' => round($amount, 2),
            'available_at' => $availableAt,
            'commission_id' => $commissionId,
            'payout_id' => $payoutId,
            'note' => $note,
        ]);
    }

    public function getBalance(int $creatorId): array
    {
        $now = now();
        $available = (float) $this->query()->where('creator_id', $creatorId)->where('available_at', '<=', $now)->sum('amount');
        $pending = (float) $this->query()->where('creator_id', $creatorId)->where('available_at', '>', $now)->sum('amount');
        $earned = (float) $this->query()->where('creator_id', $creatorId)->whereIn('entry_type', [CreatorLedgerEntry::TYPE_ACCRUAL, CreatorLedgerEntry::TYPE_REVERSAL])->sum('amount');
        $paid = (float) CreatorPayout::query()->where('creator_id', $creatorId)->where('status', CreatorPayout::STATUS_PAID)->sum('amount');
        $inFlight = (float) CreatorPayout::query()->where('creator_id', $creatorId)->whereIn('status', [CreatorPayout::STATUS_REQUESTED, CreatorPayout::STATUS_APPROVED])->sum('amount');

        return [
            'available' => $this->money($available),
            'pending' => $this->money($pending),
            'lifetime_earned' => $this->money($earned),
            'paid_out' => $this->money($paid),
            'payout_in_progress' => $this->money($inFlight),
        ];
    }

    public function getListForCreator(int $creatorId, int $dataLimit = 20, ?int $page = null): LengthAwarePaginator
    {
        return $this->query()->where('creator_id', $creatorId)->latest('id')->paginate(perPage: $dataLimit, page: $page);
    }

    private function money(float $amount): string
    {
        return number_format($amount, 2, '.', '');
    }
}
