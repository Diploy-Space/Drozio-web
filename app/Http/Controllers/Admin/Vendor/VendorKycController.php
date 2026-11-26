<?php

namespace App\Http\Controllers\Admin\Vendor;

use App\Http\Controllers\BaseController;
use App\Services\New\VendorKycService;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Symfony\Component\HttpFoundation\Response;

class VendorKycController extends BaseController
{
    public function __construct(private readonly VendorKycService $vendorKycService) {}

    public function index(?Request $request, ?string $type = null): View|Collection|LengthAwarePaginator|null|callable|RedirectResponse|JsonResponse
    {
        $status = $request?->query('status');
        $search = $request?->query('searchValue');
        $profiles = $this->vendorKycService->adminList($status ?: null, $search ?: null, (int) (getWebConfig(name: 'pagination_limit') ?: 25));

        return view('admin-views.vendor.kyc.index', [
            'profiles' => $profiles,
            'status' => $status,
            'searchValue' => $search,
        ]);
    }

    public function show(Request $request, int $id): View
    {
        $profile = $this->vendorKycService->find($id, ['seller', 'shop', 'documents', 'reviews']);
        abort_if($profile === null, 404);
        return view('admin-views.vendor.kyc.show', [
            'profile' => $profile,
            'requirements' => $this->vendorKycService->requirements($profile),
        ]);
    }

    public function review(Request $request, int $id): RedirectResponse
    {
        $profile = $this->vendorKycService->find($id);
        abort_if($profile === null, 404);
        $action = (string) $request->input('action');
        $note = $request->input('note');
        $result = $this->vendorKycService->review($profile, $action, $note ? (string) $note : null, (int) auth('admin')->id(), $request->ip());

        if ($result['ok'] ?? false) {
            ToastMagic::success($result['message']);
        } else {
            ToastMagic::error($result['message'] ?? translate('Something went wrong'));
        }

        return back();
    }

    public function document(int $id): Response
    {
        $document = $this->vendorKycService->findDocumentById($id);
        $file = $document === null ? null : $this->vendorKycService->openDocument($document);

        abort_if($file === null, 404);

        return $file;
    }
}
