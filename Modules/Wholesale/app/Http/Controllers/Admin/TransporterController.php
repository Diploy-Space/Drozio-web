<?php

namespace Modules\Wholesale\app\Http\Controllers\Admin;

use App\Http\Controllers\BaseController;
use App\Services\New\Platform\AuditLogService;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Wholesale\app\Http\Requests\Admin\Transporter\SaveRequest;
use Modules\Wholesale\app\Services\New\TransporterService;

class TransporterController extends BaseController
{
    use AuditsAdminActions;

    public function __construct(
        private readonly TransporterService $transporterService,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function index(?Request $request, ?string $type = null): View
    {
        return view('wholesale::admin.transporters', [
            'transporters' => $this->transporterService->getList(
                $request?->query('searchValue'),
                (int) (getWebConfig(name: 'pagination_limit') ?: 25),
                $request?->integer('page') ?: null,
                ['seller_id' => null],
            ),
            'editing' => $request?->integer('edit') ? $this->transporterService->find($request->integer('edit')) : null,
            'searchValue' => $request?->query('searchValue'),
        ]);
    }

    public function save(SaveRequest $request, ?int $id = null): RedirectResponse
    {
        $data = $request->validated();

        $transporter = $id === null ? $this->transporterService->create($data) : $this->transporterService->update($id, $data);

        if ($transporter === null) {
            ToastMagic::error(translate('Transporter not found'));

            return back();
        }

        $this->record($request, $id === null ? 'wholesale_transporter.created' : 'wholesale_transporter.updated', $data);

        ToastMagic::success(translate('Transporter saved successfully'));

        return redirect()->route('admin.wholesale.fulfilment.transporters.index');
    }

    public function toggle(Request $request, int $id): RedirectResponse
    {
        $transporter = $this->transporterService->find($id);

        if ($transporter !== null) {
            $this->transporterService->update($id, ['is_active' => ! $transporter->is_active]);
            $this->record($request, 'wholesale_transporter.toggled', ['transporter_id' => $id, 'is_active' => ! $transporter->is_active]);
        }

        ToastMagic::success(translate('Transporter updated successfully'));

        return back();
    }

    public function delete(Request $request, int $id): RedirectResponse
    {
        $this->transporterService->delete($id);
        $this->record($request, 'wholesale_transporter.deleted', ['transporter_id' => $id]);

        ToastMagic::success(translate('Transporter deleted successfully'));

        return back();
    }
}
