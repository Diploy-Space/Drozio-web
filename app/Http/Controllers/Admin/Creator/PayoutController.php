<?php

namespace App\Http\Controllers\Admin\Creator;

use App\Http\Controllers\BaseController;
use App\Http\Requests\Admin\Creator\PaidRequest;
use App\Http\Requests\Admin\Creator\ReasonRequest;
use App\Models\CreatorPayout;
use App\Services\New\Creator\PayoutService;
use App\Services\New\Platform\AuditLogService;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PayoutController extends BaseController
{
    public function __construct(
        private readonly PayoutService $payoutService,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function index(?Request $request, ?string $type = null): View
    {
        $status = in_array($request?->query('status'), [CreatorPayout::STATUS_REQUESTED, CreatorPayout::STATUS_APPROVED, CreatorPayout::STATUS_PAID, CreatorPayout::STATUS_REJECTED], true) ? $request->query('status') : null;

        return view('admin-views.creator.payouts', [
            'payouts' => $this->payoutService->getList(
                $status,
                $request?->query('searchValue'),
                (int) (getWebConfig(name: 'pagination_limit') ?: 25),
                $request?->integer('page') ?: null,
            ),
            'status' => $status,
            'searchValue' => $request?->query('searchValue'),
        ]);
    }

    public function approve(Request $request, int $id): RedirectResponse
    {
        return $this->done($request, $this->payoutService->approve($id, (int) auth('admin')->id()), 'creator_payout.approved');
    }

    public function reject(ReasonRequest $request, int $id): RedirectResponse
    {
        return $this->done($request, $this->payoutService->reject($id, $request->input('reason'), (int) auth('admin')->id()), 'creator_payout.rejected');
    }

    public function markPaid(PaidRequest $request, int $id): RedirectResponse
    {
        return $this->done($request, $this->payoutService->markPaid($id, $request->input('reference'), (int) auth('admin')->id()), 'creator_payout.paid');
    }

    private function done(Request $request, array $result, string $action): RedirectResponse
    {
        if (! $result['status']) {
            ToastMagic::error($result['reason'] === PayoutService::REASON_WALLET_DISABLED
                ? translate('The wallet is not available, so this payout could not be credited')
                : translate('This payout can no longer be changed that way'));

            return back();
        }

        $this->auditLogService->record(
            action: $action,
            actorType: AuditLogService::ACTOR_ADMIN,
            actorId: (int) auth('admin')->id(),
            subject: $result['payout'],
            newValues: ['status' => $result['payout']->status, 'amount' => $result['payout']->amount, 'reference' => $result['payout']->reference],
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        ToastMagic::success(translate('Payout updated successfully'));

        return back();
    }
}
