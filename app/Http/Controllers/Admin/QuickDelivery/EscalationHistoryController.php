<?php

namespace App\Http\Controllers\Admin\QuickDelivery;

use App\Http\Controllers\BaseController;
use App\Models\EscalationStep;
use App\Models\OrderEscalation;
use App\Services\New\QuickDelivery\Escalation\OrderEscalationService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class EscalationHistoryController extends BaseController
{
    public function __construct(private readonly OrderEscalationService $escalationService) {}

    public function index(?Request $request, ?string $type = null): View
    {
        $filters = array_filter([
            'channel' => in_array($request?->query('channel'), EscalationStep::CHANNELS, true) ? $request->query('channel') : null,
            'status' => in_array($request?->query('status'), [OrderEscalation::STATUS_QUEUED, OrderEscalation::STATUS_SENT, OrderEscalation::STATUS_FAILED, OrderEscalation::STATUS_SKIPPED], true) ? $request->query('status') : null,
        ]);

        return view('admin-views.quick-delivery.escalation-history', [
            'escalations' => $this->escalationService->getList(
                searchValue: $request?->query('searchValue'),
                dataLimit: (int) (getWebConfig(name: 'pagination_limit') ?: 25),
                page: $request?->integer('page') ?: null,
                filters: $filters,
            ),
            'filters' => $filters,
            'searchValue' => $request?->query('searchValue'),
            'channels' => EscalationStep::CHANNELS,
        ]);
    }
}
