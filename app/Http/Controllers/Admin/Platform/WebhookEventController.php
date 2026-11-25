<?php

namespace App\Http\Controllers\Admin\Platform;

use App\Http\Controllers\BaseController;
use App\Services\New\Platform\WebhookEventService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class WebhookEventController extends BaseController
{
    public function __construct(private readonly WebhookEventService $webhookEventService) {}

    public function index(?Request $request, ?string $type = null): View
    {
        $filters = array_filter([
            'provider' => $request?->query('provider'),
            'status' => $request?->query('status'),
        ]);

        return view('admin-views.platform.webhook-events', [
            'events' => $this->webhookEventService->getList(
                searchValue: $request?->query('searchValue'),
                dataLimit: (int) (getWebConfig(name: 'pagination_limit') ?: 25),
                page: $request?->integer('page') ?: null,
                filters: $filters,
            ),
            'filters' => $filters,
            'searchValue' => $request?->query('searchValue'),
        ]);
    }

    public function show(int $id): View
    {
        $event = $this->webhookEventService->find($id);
        abort_if($event === null, 404);

        return view('admin-views.platform.webhook-event-detail', ['event' => $event]);
    }
}
