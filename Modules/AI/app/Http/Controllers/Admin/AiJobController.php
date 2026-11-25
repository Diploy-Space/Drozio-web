<?php

namespace Modules\AI\app\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\New\Platform\AuditLogService;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\AI\app\Http\Requests\Admin\AiJob\GrantRequest;
use Modules\AI\app\Http\Requests\Admin\AiJob\ProviderRequest;
use Modules\AI\app\Http\Requests\Admin\AiJob\SettingsRequest;
use Modules\AI\app\Models\AiProviderConfig;
use Modules\AI\app\Services\New\Job\AiJobSettingsService;
use Modules\AI\app\Services\New\Job\AiProviderConfigService;
use Modules\AI\app\Services\New\Job\AiUsageLedgerService;

class AiJobController extends Controller
{
    public function __construct(
        private readonly AiJobSettingsService $settings,
        private readonly AiProviderConfigService $providerConfigService,
        private readonly AiUsageLedgerService $ledgerService,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function settings(): View
    {
        return view('ai::admin-views.ai-jobs.settings', [
            'settings' => $this->settings->get(),
            'sizes' => AiJobSettingsService::OUTPUT_SIZES,
        ]);
    }

    public function saveSettings(SettingsRequest $request): RedirectResponse
    {
        $this->settings->save($request->validated());
        $this->record($request, 'ai_jobs.settings_updated', $request->validated());

        ToastMagic::success(translate('AI job settings saved successfully'));

        return back();
    }

    public function provider(): View
    {
        $config = $this->providerConfigService->findBy(['capability' => AiProviderConfig::CAPABILITY_IMAGE_ENHANCEMENT, 'driver' => AiProviderConfigService::DRIVER_OPENAI_IMAGES]);

        return view('ai::admin-views.ai-jobs.provider', [
            'config' => $config,
            'hasKey' => $config !== null && filled($config->api_key),
            'drivers' => AiProviderConfigService::DRIVERS,
        ]);
    }

    public function saveProvider(ProviderRequest $request): RedirectResponse
    {
        $this->providerConfigService->save(AiProviderConfig::CAPABILITY_IMAGE_ENHANCEMENT, $request->input('driver'), [
            'model' => $request->input('model'),
            'api_key' => $request->input('api_key'),
            'is_active' => $request->boolean('is_active'),
            'cost_per_job' => $request->input('cost_per_job'),
            'currency' => $request->input('currency'),
            'settings' => ['quality' => $request->input('quality', 'high')],
        ]);

        $this->record($request, 'ai_jobs.provider_updated', ['driver' => $request->input('driver'), 'is_active' => $request->boolean('is_active')]);

        ToastMagic::success(translate('Provider saved successfully'));

        return back();
    }

    public function usage(Request $request): View
    {
        $sellerId = $request->integer('seller_id') ?: null;

        return view('ai::admin-views.ai-jobs.usage', [
            'entries' => $this->ledgerService->getList($sellerId, (int) (getWebConfig(name: 'pagination_limit') ?: 25), $request->integer('page') ?: null),
            'sellerId' => $sellerId,
            'balance' => $sellerId === null ? null : $this->ledgerService->getBalance($sellerId),
        ]);
    }

    public function grant(GrantRequest $request): RedirectResponse
    {
        $this->ledgerService->grant($request->integer('seller_id'), $request->integer('credits'), $request->input('note'));
        $this->record($request, 'ai_jobs.credits_granted', $request->only(['seller_id', 'credits', 'note']));

        ToastMagic::success(translate('Credits granted successfully'));

        return redirect()->route('admin.settings.third-party.ai-setting.ai-jobs.usage', ['seller_id' => $request->integer('seller_id')]);
    }

    private function record(Request $request, string $action, array $values): AuditLog
    {
        return $this->auditLogService->record(
            action: $action,
            actorType: AuditLogService::ACTOR_ADMIN,
            actorId: (int) auth('admin')->id(),
            newValues: $values,
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );
    }
}
