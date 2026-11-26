<?php

namespace Modules\Wholesale\app\Http\Controllers\Admin;

use App\Http\Controllers\BaseController;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Wholesale\app\Http\Requests\Admin\Grn\ResolveRequest;
use Modules\Wholesale\app\Http\Requests\Admin\Grn\VerifyRequest;
use Modules\Wholesale\app\Models\Grn;
use Modules\Wholesale\app\Services\New\GrnService;

class GrnController extends BaseController
{
    public function __construct(private readonly GrnService $grnService) {}

    public function index(?Request $request, ?string $type = null): View
    {
        $status = in_array($request?->query('status'), [Grn::STATUS_DRAFT, Grn::STATUS_SUBMITTED, Grn::STATUS_VERIFIED, Grn::STATUS_DISPUTED], true) ? $request->query('status') : null;

        return view('wholesale::admin.grns', [
            'grns' => $this->grnService->getList(
                $request?->query('searchValue'),
                (int) (getWebConfig(name: 'pagination_limit') ?: 25),
                $request?->integer('page') ?: null,
                array_filter(['status' => $status]),
            ),
            'status' => $status,
            'searchValue' => $request?->query('searchValue'),
        ]);
    }

    public function show(int $id): View
    {
        $grn = $this->grnService->find($id) ?? abort(404);

        return view('wholesale::admin.grn', ['grn' => $grn]);
    }

    public function verify(VerifyRequest $request, int $id): RedirectResponse
    {
        return $this->done($this->grnService->verify($id, (int) auth('admin')->id(), $request->validated(), $this->context($request)));
    }

    public function resolve(ResolveRequest $request, int $id): RedirectResponse
    {
        $data = $request->safe()->only(['note', 'adjustment_reference']);

        return $this->done($this->grnService->resolveDispute($id, (int) auth('admin')->id(), $request->validated('decision') === 'uphold', $data, $this->context($request)));
    }

    public function attachment(int $id, int $attachmentId)
    {
        $grn = $this->grnService->find($id);

        return ($grn === null ? null : $this->grnService->streamAttachment($grn, $attachmentId)) ?? abort(404);
    }

    private function context(Request $request): array
    {
        return ['ip' => $request->ip(), 'user_agent' => $request->userAgent()];
    }

    private function done(array $result): RedirectResponse
    {
        $result['status']
            ? ToastMagic::success(translate('Goods receipt updated successfully'))
            : ToastMagic::error(translate('This goods receipt cannot be changed that way'));

        return back();
    }
}
