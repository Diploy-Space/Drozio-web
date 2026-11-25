<?php

namespace App\Services\New\Creator;

use App\Models\CreatorLedgerEntry;
use App\Models\CreatorPayout;
use App\Models\CreatorProfile;
use App\Services\BaseService;
use App\Services\New\CustomerService;
use App\Services\New\WalletTransactionService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class PayoutService extends BaseService
{
    public const REASON_BELOW_MINIMUM = 'below_minimum_payout';

    public const REASON_INSUFFICIENT_BALANCE = 'insufficient_available_balance';

    public const REASON_WALLET_DISABLED = 'wallet_payouts_unavailable';

    public const REASON_NOT_FOUND = 'payout_not_found';

    public const REASON_WRONG_STATE = 'payout_in_wrong_state';

    public const WALLET_REFERENCE = 'creator payout';

    private const LOCK_SECONDS = 10;

    public function __construct(
        CreatorPayout $creatorPayout,
        private readonly CreatorLedgerService $ledgerService,
        private readonly CreatorSettingsService $settings,
        private readonly CustomerService $customerService,
        private readonly WalletTransactionService $walletTransactionService,
    ) {
        parent::__construct($creatorPayout);
    }

    public function getListForCreator(int $creatorId, int $dataLimit = 20, ?int $page = null): LengthAwarePaginator
    {
        return $this->query()->where('creator_id', $creatorId)->latest('id')->paginate(perPage: $dataLimit, page: $page);
    }

    public function getList(?string $status, ?string $searchValue = null, int $dataLimit = 25, ?int $page = null): LengthAwarePaginator
    {
        return $this->query()
            ->with('creator')
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->when($searchValue, fn (Builder $query) => $query->whereHas('creator', fn (Builder $creator) => $creator->where('handle', 'like', "%{$searchValue}%")))
            ->latest('id')
            ->paginate(perPage: $dataLimit, page: $page);
    }

    public function find(mixed $id, array $relations = ['creator']): ?Model
    {
        return $this->query()->with($relations)->find($id);
    }

    public function request(CreatorProfile $creator, float $amount, string $method, array $details): array
    {
        if ($amount < (float) $this->settings->value('min_payout_amount')) {
            return ['status' => false, 'reason' => self::REASON_BELOW_MINIMUM];
        }

        if ($method === CreatorPayout::METHOD_WALLET && (int) getWebConfig(name: 'wallet_status') !== 1) {
            return ['status' => false, 'reason' => self::REASON_WALLET_DISABLED];
        }

        return Cache::lock('creator-payout:'.$creator->id, self::LOCK_SECONDS)->block(self::LOCK_SECONDS, fn () => DB::transaction(function () use ($creator, $amount, $method, $details): array {
            if ((float) $this->ledgerService->getBalance($creator->id)['available'] < $amount) {
                return ['status' => false, 'reason' => self::REASON_INSUFFICIENT_BALANCE];
            }

            $payout = $this->query()->create([
                'creator_id' => $creator->id,
                'amount' => round($amount, 2),
                'method' => $method,
                'details' => $details === [] ? null : $details,
                'status' => CreatorPayout::STATUS_REQUESTED,
            ]);

            $this->ledgerService->append($creator->id, CreatorLedgerEntry::TYPE_PAYOUT_REQUEST, -1 * $amount, now(), null, $payout->id, 'payout #'.$payout->id);

            return ['status' => true, 'payout' => $payout];
        }));
    }

    public function approve(int $id, int $adminId): array
    {
        return DB::transaction(function () use ($id, $adminId): array {
            $payout = $this->query()->where('id', $id)->lockForUpdate()->first();

            if ($payout === null) {
                return ['status' => false, 'reason' => self::REASON_NOT_FOUND];
            }

            if ($payout->status !== CreatorPayout::STATUS_REQUESTED) {
                return ['status' => false, 'reason' => self::REASON_WRONG_STATE];
            }

            if ($payout->method === CreatorPayout::METHOD_WALLET) {
                $transactionId = $this->creditWallet($payout);

                if ($transactionId === null) {
                    return ['status' => false, 'reason' => self::REASON_WALLET_DISABLED];
                }

                $payout->update(['status' => CreatorPayout::STATUS_PAID, 'reviewed_by' => $adminId, 'reviewed_at' => now(), 'paid_at' => now(), 'reference' => 'wallet:'.$transactionId]);
            } else {
                $payout->update(['status' => CreatorPayout::STATUS_APPROVED, 'reviewed_by' => $adminId, 'reviewed_at' => now()]);
            }

            return ['status' => true, 'payout' => $payout->refresh()];
        });
    }

    public function markPaid(int $id, string $reference, int $adminId): array
    {
        $updated = $this->query()
            ->where('id', $id)
            ->where('status', CreatorPayout::STATUS_APPROVED)
            ->where('method', CreatorPayout::METHOD_BANK)
            ->update(['status' => CreatorPayout::STATUS_PAID, 'reference' => mb_substr($reference, 0, 120), 'paid_at' => now(), 'reviewed_by' => $adminId, 'updated_at' => now()]);

        return $updated === 1 ? ['status' => true, 'payout' => $this->find($id)] : ['status' => false, 'reason' => self::REASON_WRONG_STATE];
    }

    public function reject(int $id, string $reason, int $adminId): array
    {
        return DB::transaction(function () use ($id, $reason, $adminId): array {
            $payout = $this->query()->where('id', $id)->lockForUpdate()->first();

            if ($payout === null) {
                return ['status' => false, 'reason' => self::REASON_NOT_FOUND];
            }

            if (! in_array($payout->status, [CreatorPayout::STATUS_REQUESTED, CreatorPayout::STATUS_APPROVED], true)) {
                return ['status' => false, 'reason' => self::REASON_WRONG_STATE];
            }

            $payout->update(['status' => CreatorPayout::STATUS_REJECTED, 'rejection_reason' => mb_substr($reason, 0, 255), 'reviewed_by' => $adminId, 'reviewed_at' => now()]);
            $this->ledgerService->append($payout->creator_id, CreatorLedgerEntry::TYPE_PAYOUT_REVERSAL, (float) $payout->amount, now(), null, $payout->id, 'payout #'.$payout->id.' rejected');

            return ['status' => true, 'payout' => $payout->refresh()];
        });
    }

    private function creditWallet(CreatorPayout $payout): ?string
    {
        $creator = CreatorProfile::query()->find($payout->creator_id);
        $customer = $creator === null ? null : $this->customerService->findForWalletUpdate(id: $creator->user_id);

        if ($customer === null) {
            return null;
        }

        $entry = $this->walletTransactionService->createWalletEntry(
            customerId: $customer->id,
            currentBalance: (float) $customer->wallet_balance,
            amount: (float) $payout->amount,
            transactionType: WalletTransactionService::TRANSACTION_TYPE_ADD_FUND_BY_ADMIN,
            reference: self::WALLET_REFERENCE,
        );

        if ($entry === null) {
            return null;
        }

        $this->customerService->updateWalletBalance(id: $customer->id, walletBalance: $entry->balance + $entry->admin_bonus);

        return (string) $entry->transaction_id;
    }
}
