<?php

namespace App\Http\Controllers\Admin\Creator;

use App\Http\Controllers\BaseController;
use App\Http\Requests\Admin\Creator\CampaignRequest;
use App\Http\Requests\Admin\Creator\SettingsRequest;
use App\Services\New\Creator\CampaignService;
use App\Services\New\Creator\CreatorSettingsService;
use App\Services\New\Platform\AuditLogService;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CreatorSettingsController extends BaseController
{
    public function __construct(
        private readonly CreatorSettingsService $settings,
        private readonly CampaignService $campaignService,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function index(?Request $request, ?string $type = null): View
    {
        return view('admin-views.creator.settings', [
            'settings' => $this->settings->get(),
            'campaigns' => $this->campaignService->getList(),
            'editing' => $request?->integer('edit') ? $this->campaignService->find($request->integer('edit')) : null,
        ]);
    }

    public function save(SettingsRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['auto_approve_creators'] = $request->boolean('auto_approve_creators');
        $data['auto_approve_reels'] = $request->boolean('auto_approve_reels');
        $this->settings->save($data);
        $this->record($request, 'creator_settings.updated', $data);

        ToastMagic::success(translate('Creator settings saved successfully'));

        return back();
    }

    public function saveCampaign(CampaignRequest $request, ?int $id = null): RedirectResponse
    {
        $data = $request->validated();
        $data['is_active'] = $request->boolean('is_active');

        $campaign = $id === null ? $this->campaignService->create($data) : $this->campaignService->update($id, $data);

        if ($campaign === null) {
            ToastMagic::error(translate('Campaign not found'));

            return back();
        }

        $this->record($request, $id === null ? 'creator_campaign.created' : 'creator_campaign.updated', $campaign->only(['name', 'bonus_rate_percent', 'starts_at', 'ends_at', 'is_active']));

        ToastMagic::success(translate('Campaign saved successfully'));

        return redirect()->route('admin.settings.creator.settings.index');
    }

    public function deleteCampaign(Request $request, int $id): RedirectResponse
    {
        $this->campaignService->delete($id);
        $this->record($request, 'creator_campaign.deleted', ['campaign_id' => $id]);

        ToastMagic::success(translate('Campaign deleted successfully'));

        return back();
    }

    private function record(Request $request, string $action, array $values): void
    {
        $this->auditLogService->record(
            action: $action,
            actorType: AuditLogService::ACTOR_ADMIN,
            actorId: (int) auth('admin')->id(),
            newValues: $values,
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );
    }
}
