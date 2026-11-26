<?php

namespace App\Http\Middleware\Platform;

use App\Services\New\Platform\FeatureFlagService;
use App\Traits\ApiResponseTrait;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class FeatureEnabledMiddleware
{
    use ApiResponseTrait;

    public function __construct(private readonly FeatureFlagService $featureFlagService) {}

    public function handle(Request $request, Closure $next, string ...$flagKeys): Response
    {
        foreach ($flagKeys as $flagKey) {
            if (! $this->featureFlagService->isEnabled($flagKey)) {
                if ($request->expectsJson() || $request->is('api/*')) {
                    return $this->responseFormatter(
                        config: config('response.forbidden_403'),
                        errors: [['error_code' => 'feature_disabled', 'message' => translate('This feature is currently unavailable')]],
                    );
                }

                abort(404);
            }
        }

        return $next($request);
    }
}
