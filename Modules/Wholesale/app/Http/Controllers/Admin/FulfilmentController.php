<?php

namespace Modules\Wholesale\app\Http\Controllers\Admin;

use App\Http\Controllers\BaseController;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Modules\Wholesale\app\Models\Fulfilment;
use Modules\Wholesale\app\Services\New\FulfilmentService;

class FulfilmentController extends BaseController
{
    public function __construct(private readonly FulfilmentService $fulfilmentService) {}

    public function index(?Request $request, ?string $type = null): View
    {
        $method = in_array($request?->query('method'), Fulfilment::METHODS, true) ? $request->query('method') : null;
        $filters = array_filter(['method' => $method]);

        return view('wholesale::admin.fulfilments', [
            'fulfilments' => $this->fulfilmentService->getList(
                $request?->query('searchValue'),
                (int) (getWebConfig(name: 'pagination_limit') ?: 25),
                $request?->integer('page') ?: null,
                $filters,
            ),
            'method' => $method,
            'searchValue' => $request?->query('searchValue'),
        ]);
    }
}
