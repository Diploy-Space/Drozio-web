<?php

namespace Modules\AI\app\Http\Controllers\RestAPI\v6\Vendor;

use App\Http\Controllers\RestAPI\v6\BaseApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\AI\app\Services\New\Job\MediaAssetService;
use Symfony\Component\HttpFoundation\Response;

class AiAssetController extends BaseApiController
{
    public function __construct(private readonly MediaAssetService $mediaAssetService) {}

    public function download(Request $request, int $assetId): Response|JsonResponse
    {
        $asset = $this->mediaAssetService->findForSeller($assetId, (int) $request->attributes->get('seller')->id);

        return $this->stream($asset);
    }

    public function signed(int $assetId): Response|JsonResponse
    {
        $asset = $this->mediaAssetService->find($assetId);

        return $this->stream($asset?->kind === 'original' ? $asset : null);
    }

    private function stream(?object $asset): Response|JsonResponse
    {
        $response = $asset === null ? null : $this->mediaAssetService->stream($asset);

        return $response ?? $this->responseFormatter(config: config('response.not_found_404'));
    }
}
