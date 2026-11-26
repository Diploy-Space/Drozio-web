<?php

namespace App\Http\Controllers\Admin\QuickDelivery;

use App\Http\Controllers\BaseController;
use App\Http\Requests\Admin\EscalationStep\SaveRequest;
use App\Models\EscalationStep;
use App\Services\New\Platform\AuditLogService;
use App\Services\New\QuickDelivery\Escalation\EscalationStepService;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EscalationStepController extends BaseController
{
    public function __construct(
        private readonly EscalationStepService $stepService,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function index(?Request $request, ?string $type = null): View
    {
        return view('admin-views.quick-delivery.escalation-steps', [
            'steps' => $this->stepService->getList(),
            'editing' => $request?->integer('edit') ? $this->stepService->find($request->integer('edit')) : null,
            'channels' => EscalationStep::CHANNELS,
        ]);
    }

    public function save(SaveRequest $request, ?int $id = null): RedirectResponse
    {
        $data = $request->validated();
        $data['is_active'] = $request->boolean('is_active');

        $step = $id === null ? $this->stepService->create($data) : $this->stepService->update($id, $data);

        if ($step === null) {
            ToastMagic::error(translate('Escalation step not found'));

            return back();
        }

        $this->record($request, $id === null ? 'quick_escalation_step.created' : 'quick_escalation_step.updated', $step);

        ToastMagic::success(translate('Escalation step saved successfully'));

        return redirect()->route('admin.settings.quick-delivery.escalation-steps.index');
    }

    public function delete(Request $request, int $id): RedirectResponse
    {
        $step = $this->stepService->find($id);

        if ($step !== null) {
            $this->stepService->delete($id);
            $this->record($request, 'quick_escalation_step.deleted', $step);
        }

        ToastMagic::success(translate('Escalation step deleted successfully'));

        return back();
    }

    private function record(Request $request, string $action, EscalationStep $step): void
    {
        $this->auditLogService->record(
            action: $action,
            actorType: AuditLogService::ACTOR_ADMIN,
            actorId: (int) auth('admin')->id(),
            subject: $step,
            newValues: $step->only(['channel', 'delay_seconds', 'max_attempts', 'retry_interval_seconds', 'is_active']),
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );
    }
}
