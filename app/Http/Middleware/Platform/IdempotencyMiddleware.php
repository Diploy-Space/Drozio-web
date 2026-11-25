<?php

namespace App\Http\Middleware\Platform;

use App\Services\New\Platform\IdempotencyService;
use App\Traits\ApiResponseTrait;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

class IdempotencyMiddleware
{
    use ApiResponseTrait;

    public const HEADER = 'Idempotency-Key';

    public const REPLAY_HEADER = 'Idempotent-Replayed';

    private const WRITE_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    private const KEY_PATTERN = '/^[A-Za-z0-9_\-:.]{8,120}$/';

    public function __construct(private readonly IdempotencyService $idempotencyService) {}

    public function handle(Request $request, Closure $next, string $mode = 'optional'): Response
    {
        if (! in_array($request->method(), self::WRITE_METHODS, true)) {
            return $next($request);
        }

        $key = trim((string) $request->header(self::HEADER));

        if ($key === '') {
            return $mode === 'required'
                ? $this->invalidKey(translate('Idempotency-Key header is required'))
                : $next($request);
        }

        if (! preg_match(self::KEY_PATTERN, $key)) {
            return $this->invalidKey(translate('Idempotency-Key header is invalid'));
        }

        [$state, $record] = $this->idempotencyService->begin(
            scope: $this->scope($request),
            key: $key,
            method: $request->method(),
            path: $request->path(),
            requestHash: $this->idempotencyService->hashRequest($request->method(), $request->path(), $this->fingerprint($request)),
        );

        if ($state === IdempotencyService::STATE_MISMATCH) {
            return $this->responseFormatter(
                config: config('response.unprocessable_entity_422'),
                errors: [['error_code' => 'idempotency_key_reused', 'message' => translate('Idempotency-Key was already used with a different request')]],
            );
        }

        if ($state === IdempotencyService::STATE_IN_PROGRESS) {
            return $this->responseFormatter(
                config: config('response.already_exist'),
                errors: [['error_code' => 'idempotency_in_progress', 'message' => translate('A request with this Idempotency-Key is still being processed')]],
            );
        }

        if ($state === IdempotencyService::STATE_REPLAY) {
            return response((string) $record->response_body, (int) $record->response_status, [
                'Content-Type' => 'application/json',
                self::REPLAY_HEADER => 'true',
            ]);
        }

        try {
            $response = $next($request);
        } catch (\Throwable $exception) {
            $this->idempotencyService->release($record);

            throw $exception;
        }

        if ($response->getStatusCode() >= 500) {
            $this->idempotencyService->release($record);

            return $response;
        }

        $this->idempotencyService->complete($record, $response->getStatusCode(), (string) $response->getContent());

        return $response;
    }

    private function scope(Request $request): string
    {
        foreach (['seller' => 'seller', 'delivery_man' => 'delivery_man', 'customer' => 'customer'] as $attribute => $prefix) {
            $actor = $request->attributes->get($attribute);

            if ($actor !== null && method_exists($actor, 'getKey')) {
                return $prefix.':'.$actor->getKey();
            }
        }

        $user = $request->user();

        return $user !== null ? class_basename($user).':'.$user->getAuthIdentifier() : 'ip:'.$request->ip();
    }

    private function fingerprint(Request $request): string
    {
        $files = collect($request->allFiles())->flatten()->map(
            fn (UploadedFile $file) => $file->getClientOriginalName().':'.$file->getSize()
        )->sort()->values()->all();

        return json_encode(['input' => $request->except(array_keys($request->allFiles())), 'files' => $files]);
    }

    private function invalidKey(string $message): Response
    {
        return $this->responseFormatter(
            config: config('response.unprocessable_entity_422'),
            errors: [['error_code' => 'idempotency_key_invalid', 'message' => $message]],
        );
    }
}
