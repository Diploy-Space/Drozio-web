<?php

namespace Modules\Wholesale\app\Http\Controllers\Admin;

use App\Http\Controllers\BaseController;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Wholesale\app\Http\Requests\Admin\Payment\ApproveRequest;
use Modules\Wholesale\app\Http\Requests\Admin\Payment\RejectRequest;
use Modules\Wholesale\app\Models\PaymentEvidence;
use Modules\Wholesale\app\Services\New\PaymentService;

class PaymentController extends BaseController
{
    public function __construct(private readonly PaymentService $paymentService) {}

    public function index(?Request $request, ?string $type = null): View
    {
        $status = in_array($request?->query('status'), [PaymentEvidence::STATUS_PENDING, PaymentEvidence::STATUS_APPROVED, PaymentEvidence::STATUS_REJECTED], true) ? $request->query('status') : null;

        return view('wholesale::admin.payments', [
            'payments' => $this->paymentService->getList(
                $request?->query('searchValue'),
                (int) (getWebConfig(name: 'pagination_limit') ?: 25),
                $request?->integer('page') ?: null,
                array_filter(['status' => $status]),
            ),
            'status' => $status,
            'searchValue' => $request?->query('searchValue'),
        ]);
    }

    public function approve(ApproveRequest $request, int $id): RedirectResponse
    {
        return $this->done($this->paymentService->approve($id, (float) $request->validated('approved_amount'), (int) auth('admin')->id(), $this->context($request)));
    }

    public function reject(RejectRequest $request, int $id): RedirectResponse
    {
        return $this->done($this->paymentService->reject($id, $request->validated('reason'), (int) auth('admin')->id(), $this->context($request)));
    }

    public function receipt(int $id)
    {
        $evidence = $this->paymentService->find($id);

        return ($evidence === null ? null : $this->paymentService->streamReceipt($evidence)) ?? abort(404);
    }

    private function context(Request $request): array
    {
        return ['ip' => $request->ip(), 'user_agent' => $request->userAgent()];
    }

    private function done(array $result): RedirectResponse
    {
        if ($result['status']) {
            ToastMagic::success(translate('Payment evidence reviewed successfully'));

            return back();
        }

        ToastMagic::error($result['reason'] === PaymentService::REASON_EXCEEDS_BALANCE
            ? translate('The approved amount is more than was submitted or still due')
            : translate('This payment evidence can no longer be reviewed'));

        return back();
    }
}
