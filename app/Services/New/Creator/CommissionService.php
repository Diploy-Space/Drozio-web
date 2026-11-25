<?php

namespace App\Services\New\Creator;

use App\Models\CreatorAttribution;
use App\Models\CreatorCommission;
use App\Models\CreatorLedgerEntry;
use App\Models\CreatorProfile;
use App\Services\BaseService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class CommissionService extends BaseService
{
    public const VOID_SELF_PURCHASE = 'self_purchase';

    public const VOID_CREATOR_INACTIVE = 'creator_inactive';

    public const VOID_NO_AMOUNT = 'no_commission_amount';

    public function __construct(
        CreatorCommission $creatorCommission,
        private readonly CreatorLedgerService $ledgerService,
        private readonly CreatorSettingsService $settings,
        private readonly AffiliateSettingService $affiliateSettingService,
    ) {
        parent::__construct($creatorCommission);
    }

    public function getListForCreator(int $creatorId, ?string $status, int $dataLimit = 20, ?int $page = null): LengthAwarePaginator
    {
        return $this->query()
            ->with('product')
            ->where('creator_id', $creatorId)
            ->where('status', '!=', CreatorCommission::STATUS_VOID)
            ->when($status !== null, fn ($query) => $query->where('status', $status))
            ->latest('id')
            ->paginate(perPage: $dataLimit, page: $page);
    }

    public function getMonthTotal(int $creatorId): string
    {
        $total = (float) $this->query()
            ->where('creator_id', $creatorId)
            ->where('status', CreatorCommission::STATUS_ACCRUED)
            ->where('created_at', '>=', now()->startOfMonth())
            ->sum('amount');

        return number_format($total, 2, '.', '');
    }

    public function accrueDelivered(int $limit = 200): int
    {
        $lines = DB::table('order_details as od')
            ->join('orders as o', 'o.id', '=', 'od.order_id')
            ->join('drojio_creator_attributions as a', function ($join): void {
                $join->on('a.user_id', '=', DB::raw('CAST(o.customer_id AS UNSIGNED)'))
                    ->on('a.product_id', '=', 'od.product_id')
                    ->whereColumn('a.clicked_at', '<=', 'o.created_at')
                    ->whereColumn('a.expires_at', '>=', 'o.created_at');
            })
            ->where('o.order_status', 'delivered')
            ->where('o.is_guest', 0)
            ->whereNotExists(fn ($query) => $query->select(DB::raw(1))->from('drojio_creator_commissions as c')->whereColumn('c.order_detail_id', 'od.id'))
            ->groupBy('od.id', 'od.order_id', 'od.product_id', 'od.qty', 'od.price', 'od.discount', 'o.customer_id', 'o.updated_at')
            ->select('od.id as order_detail_id', 'od.order_id', 'od.product_id', 'od.qty', 'od.price', 'od.discount', 'o.customer_id', 'o.updated_at as order_updated_at', DB::raw('max(a.id) as attribution_id'))
            ->limit($limit)
            ->get();

        $accrued = 0;

        foreach ($lines as $line) {
            $accrued += $this->accrueLine($line) ? 1 : 0;
        }

        return $accrued;
    }

    public function reverseCancelledOrRefunded(int $limit = 200): int
    {
        $reversible = $this->query()
            ->where('status', CreatorCommission::STATUS_ACCRUED)
            ->where(fn ($query) => $query
                ->whereExists(fn ($orders) => $orders->select(DB::raw(1))->from('orders as o')->whereColumn('o.id', 'drojio_creator_commissions.order_id')->whereIn('o.order_status', ['canceled', 'returned', 'failed']))
                ->orWhereExists(fn ($refunds) => $refunds->select(DB::raw(1))->from('refund_requests as r')->whereColumn('r.order_details_id', 'drojio_creator_commissions.order_detail_id')->whereIn('r.status', ['approved', 'refunded'])))
            ->limit($limit)
            ->get();

        $reversed = 0;

        foreach ($reversible as $commission) {
            $reason = DB::table('orders')->where('id', $commission->order_id)->whereIn('order_status', ['canceled', 'returned', 'failed'])->exists() ? 'order_not_completed' : 'refunded';
            $reversed += $this->reverse($commission, $reason) ? 1 : 0;
        }

        return $reversed;
    }

    public function reverse(CreatorCommission $commission, string $reason): bool
    {
        return DB::transaction(function () use ($commission, $reason): bool {
            $updated = $this->query()
                ->where('id', $commission->id)
                ->where('status', CreatorCommission::STATUS_ACCRUED)
                ->update(['status' => CreatorCommission::STATUS_REVERSED, 'reversal_reason' => $reason, 'reversed_at' => now(), 'updated_at' => now()]);

            if ($updated !== 1) {
                return false;
            }

            $this->ledgerService->append(
                $commission->creator_id,
                CreatorLedgerEntry::TYPE_REVERSAL,
                -1 * (float) $commission->amount,
                Carbon::parse($commission->available_at),
                $commission->id,
                null,
                $reason,
            );

            return true;
        });
    }

    private function accrueLine(object $line): bool
    {
        $attribution = CreatorAttribution::query()->find($line->attribution_id);
        $creator = $attribution === null ? null : CreatorProfile::query()->find($attribution->creator_id);

        if ($attribution === null || $creator === null) {
            return false;
        }

        $base = max(0, round(((float) $line->price * (int) $line->qty) - (float) $line->discount, 2));
        $rate = min((float) $attribution->rate_percent, $this->affiliateSettingService->maxRate());
        $amount = round($base * $rate / 100, 2);
        $deliveredAt = Carbon::parse(DB::table('order_status_histories')->where('order_id', $line->order_id)->where('status', 'delivered')->min('created_at') ?? $line->order_updated_at);
        $voidReason = match (true) {
            (int) $creator->user_id === (int) $line->customer_id => self::VOID_SELF_PURCHASE,
            ! $creator->isApproved() => self::VOID_CREATOR_INACTIVE,
            $amount <= 0 => self::VOID_NO_AMOUNT,
            default => null,
        };

        try {
            return DB::transaction(function () use ($line, $attribution, $creator, $base, $rate, $amount, $deliveredAt, $voidReason): bool {
                $commission = $this->query()->create([
                    'creator_id' => $creator->id,
                    'attribution_id' => $attribution->id,
                    'order_id' => $line->order_id,
                    'order_detail_id' => $line->order_detail_id,
                    'product_id' => $line->product_id,
                    'customer_id' => (string) $line->customer_id,
                    'base_amount' => $base,
                    'rate_percent' => $rate,
                    'amount' => $voidReason === null ? $amount : 0,
                    'status' => $voidReason === null ? CreatorCommission::STATUS_ACCRUED : CreatorCommission::STATUS_VOID,
                    'void_reason' => $voidReason,
                    'delivered_at' => $deliveredAt,
                    'available_at' => $deliveredAt->copy()->addDays((int) $this->settings->value('hold_days')),
                ]);

                if ($voidReason !== null) {
                    return false;
                }

                $this->ledgerService->append($creator->id, CreatorLedgerEntry::TYPE_ACCRUAL, $amount, $commission->available_at, $commission->id, null, 'order #'.$line->order_id);

                return true;
            });
        } catch (UniqueConstraintViolationException) {
            return false;
        }
    }
}
