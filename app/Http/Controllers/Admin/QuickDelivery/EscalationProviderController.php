<?php

namespace App\Http\Controllers\Admin\QuickDelivery;

use App\Http\Controllers\BaseController;
use App\Http\Requests\Admin\EscalationProvider\SaveRequest;
use App\Services\New\Platform\AuditLogService;
use App\Services\New\QuickDelivery\Escalation\ProviderSettingsService;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EscalationProviderController extends BaseController
{
    public function __construct(
        private readonly ProviderSettingsService $settings,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function index(?Request $request, ?string $type = null): View
    {
        return view('admin-views.quick-delivery.escalation-providers', [
            'whatsapp' => $this->settings->getMasked(ProviderSettingsService::PROVIDER_WHATSAPP),
            'voice' => $this->settings->getMasked(ProviderSettingsService::PROVIDER_VOICE),
        ]);
    }

    public function save(SaveRequest $request, string $provider): RedirectResponse
    {
        abort_unless(in_array($provider, ProviderSettingsService::PROVIDERS, true), 404);

        $this->settings->save($provider, $request->validated() + ['status' => $request->boolean('status') ? 1 : 0]);

        $this->auditLogService->record(
            action: 'quick_escalation_provider.updated',
            actorType: AuditLogService::ACTOR_ADMIN,
            actorId: (int) auth('admin')->id(),
            newValues: ['provider' => $provider, 'status' => $request->boolean('status')],
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        ToastMagic::success(translate('Provider settings saved successfully'));

        return back();
    }
}
