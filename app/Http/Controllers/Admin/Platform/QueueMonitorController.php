<?php

namespace App\Http\Controllers\Admin\Platform;

use App\Http\Controllers\BaseController;
use App\Http\Requests\Admin\QueueMonitor\JobRequest;
use App\Services\New\Platform\AuditLogService;
use App\Services\New\Platform\ProviderHealthService;
use App\Services\New\Platform\QueueMonitorService;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class QueueMonitorController extends BaseController
{
    public function __construct(
        private readonly QueueMonitorService $queueMonitorService,
        private readonly ProviderHealthService $providerHealthService,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function index(?Request $request, ?string $type = null): View
    {
        return view('admin-views.platform.queue-monitor', [
            'queues' => $this->queueMonitorService->getPendingByQueue(),
            'failedCount' => $this->queueMonitorService->getFailedCount(),
            'failedJobs' => $this->queueMonitorService->getFailedList(
                dataLimit: (int) (getWebConfig(name: 'pagination_limit') ?: 25),
                page: $request?->integer('page') ?: null,
            ),
            'providers' => $this->providerHealthService->getList(),
            'queueMonitor' => $this->queueMonitorService,
        ]);
    }

    public function retry(JobRequest $request): RedirectResponse
    {
        $retried = $this->queueMonitorService->retry($request->string('uuid')->toString());
        $this->record($request, 'queue.job_retried', ['uuid' => $request->string('uuid')->toString()]);

        $retried
            ? ToastMagic::success(translate('Job queued for retry'))
            : ToastMagic::error(translate('Unable to retry the job'));

        return back();
    }

    public function retryAll(Request $request): RedirectResponse
    {
        $this->queueMonitorService->retryAll();
        $this->record($request, 'queue.all_jobs_retried');

        ToastMagic::success(translate('All failed jobs queued for retry'));

        return back();
    }

    public function delete(JobRequest $request): RedirectResponse
    {
        $this->queueMonitorService->delete($request->string('uuid')->toString());
        $this->record($request, 'queue.job_deleted', ['uuid' => $request->string('uuid')->toString()]);

        ToastMagic::success(translate('Failed job deleted'));

        return back();
    }

    private function record(Request $request, string $action, array $context = []): void
    {
        $this->auditLogService->record(
            action: $action,
            actorType: AuditLogService::ACTOR_ADMIN,
            actorId: (int) auth('admin')->id(),
            context: $context,
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );
    }
}
