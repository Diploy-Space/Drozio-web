<?php

namespace App\Http\Controllers\Admin\Creator;

use App\Http\Controllers\BaseController;
use App\Http\Requests\Admin\Creator\ReasonRequest;
use App\Models\Reel;
use App\Services\New\Creator\ReelService;
use App\Services\New\Platform\AuditLogService;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ReelModerationController extends BaseController
{
    public function __construct(
        private readonly ReelService $reelService,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function index(?Request $request, ?string $type = null): View
    {
        $status = in_array($request?->query('status'), [Reel::STATUS_PENDING, Reel::STATUS_APPROVED, Reel::STATUS_REJECTED, Reel::STATUS_REMOVED], true) ? $request->query('status') : Reel::STATUS_PENDING;

        return view('admin-views.creator.reels', [
            'reels' => $this->reelService->getList(
                searchValue: $request?->query('searchValue'),
                dataLimit: (int) (getWebConfig(name: 'pagination_limit') ?: 25),
                page: $request?->integer('page') ?: null,
                filters: ['status' => $status],
            ),
            'status' => $status,
            'searchValue' => $request?->query('searchValue'),
        ]);
    }

    public function preview(int $id, string $asset): Response
    {
        $reel = $this->reelService->find($id, []);
        $stream = $reel === null || ! in_array($asset, ['video', 'thumbnail'], true) ? null : $this->reelService->streamPrivate($reel, $asset);

        abort_if($stream === null, 404);

        return $stream;
    }

    public function approve(Request $request, int $id): RedirectResponse
    {
        $reel = $this->reelService->approve($id, (int) auth('admin')->id());

        return $this->done($request, $reel, 'creator_reel.approved', translate('Reel approved and published'));
    }

    public function reject(ReasonRequest $request, int $id): RedirectResponse
    {
        return $this->done($request, $this->reelService->reject($id, $request->input('reason'), (int) auth('admin')->id()), 'creator_reel.rejected', translate('Reel rejected'));
    }

    public function remove(ReasonRequest $request, int $id): RedirectResponse
    {
        return $this->done($request, $this->reelService->remove($id, $request->input('reason'), (int) auth('admin')->id()), 'creator_reel.removed', translate('Reel removed'));
    }

    private function done(Request $request, ?object $reel, string $action, string $message): RedirectResponse
    {
        if ($reel === null) {
            ToastMagic::error(translate('Reel not found or its video file is missing'));

            return back();
        }

        $this->auditLogService->record(
            action: $action,
            actorType: AuditLogService::ACTOR_ADMIN,
            actorId: (int) auth('admin')->id(),
            subject: $reel,
            newValues: ['status' => $reel->status, 'reason' => $reel->rejection_reason],
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        ToastMagic::success($message);

        return back();
    }
}
