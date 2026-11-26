<?php

namespace Modules\Wholesale\app\Http\Controllers\Admin;

use App\Http\Controllers\BaseController;
use App\Services\New\Platform\AuditLogService;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Wholesale\app\Http\Requests\Admin\Settings\SaveRequest;
use Modules\Wholesale\app\Services\New\SettingsService;

class SettingsController extends BaseController
{
    use AuditsAdminActions;

    public function __construct(
        private readonly SettingsService $settings,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function index(?Request $request, ?string $type = null): View
    {
        return view('wholesale::admin.settings', ['settings' => $this->settings->get()]);
    }

    public function save(SaveRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['enabled_methods'] = array_values($data['enabled_methods'] ?? []);
        $this->settings->save($data);
        $this->record($request, 'wholesale_settings.updated', $data);

        ToastMagic::success(translate('Wholesale settings saved successfully'));

        return back();
    }
}
