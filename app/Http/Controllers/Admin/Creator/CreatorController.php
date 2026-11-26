<?php

namespace App\Http\Controllers\Admin\Creator;

use App\Http\Controllers\BaseController;
use App\Http\Requests\Admin\Creator\ReviewRequest;
use App\Models\CreatorProfile;
use App\Services\New\Creator\CreatorLedgerService;
use App\Services\New\Creator\CreatorProfileService;
use App\Services\New\Platform\AuditLogService;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CreatorController extends BaseController
{
    public function __construct(
        private readonly CreatorProfileService $profileService,
        private readonly CreatorLedgerService $ledgerService,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function index(?Request $request, ?string $type = null): View
    {
        $status = in_array($request?->query('status'), [CreatorProfile::STATUS_PENDING, CreatorProfile::STATUS_APPROVED, CreatorProfile::STATUS_REJECTED, CreatorProfile::STATUS_SUSPENDED], true) ? $request->query('status') : null;

        $creators = $this->profileService->getList(
            searchValue: $request?->query('searchValue'),
            dataLimit: (int) (getWebConfig(name: 'pagination_limit') ?: 25),
            page: $request?->integer('page') ?: null,
            filters: $status === null ? [] : ['status' => $status],
        );

        return view('admin-views.creator.creators', [
            'creators' => $creators,
            'balances' => collect($creators->items())->mapWithKeys(fn ($creator) => [$creator->id => $this->ledgerService->getBalance($creator->id)]),
            'status' => $status,
            'searchValue' => $request?->query('searchValue'),
        ]);
    }

    public function review(ReviewRequest $request, int $id): RedirectResponse
    {
        $profile = $this->profileService->review($id, $request->input('action'), $request->input('reason'), (int) auth('admin')->id());

        if ($profile === null) {
            ToastMagic::error(translate('Creator not found'));

            return back();
        }

        $this->auditLogService->record(
            action: 'creator.'.$request->input('action'),
            actorType: AuditLogService::ACTOR_ADMIN,
            actorId: (int) auth('admin')->id(),
            subject: $profile,
            newValues: ['status' => $profile->status, 'reason' => $request->input('reason')],
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        ToastMagic::success(translate('Creator updated successfully'));

        return back();
    }
}
