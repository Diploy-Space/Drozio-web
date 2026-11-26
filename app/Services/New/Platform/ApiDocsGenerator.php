<?php

namespace App\Services\New\Platform;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Routing\Router;
use Illuminate\Support\Str;
use ReflectionMethod;
use ReflectionNamedType;
use Throwable;

class ApiDocsGenerator
{
    public const FAMILIES = [
        'Vendor KYC' => ['api/v6/drojio/vendor/verification'],
        'Quick Delivery - Customer' => ['api/v6/quick'],
        'Quick Delivery - Vendor' => ['api/v6/drojio/vendor/quick'],
        'Rider (Delivery Partner)' => ['api/v6/delivery'],
        'AI Image and Catalogue Jobs' => ['api/v6/drojio/vendor/ai'],
        'Rewards' => ['api/v6/rewards'],
        'Order Events' => ['api/v6/orders/{orderId}/events'],
        'Creator Commerce' => ['api/v6/creator', 'api/v6/drojio/vendor/products'],
        'Wholesale Fulfilment' => ['api/v6/wholesale/orders', 'api/v6/wholesale/transporters', 'api/v6/wholesale/grns'],
    ];

    private const AUTH = [
        'v6_seller_auth' => ['label' => 'Vendor app token', 'variable' => 'seller_token'],
        'v6_delivery_man_auth' => ['label' => 'Rider app token', 'variable' => 'rider_token'],
        'auth:api' => ['label' => 'Customer access token', 'variable' => 'customer_token'],
    ];

    public function __construct(private readonly Router $router) {}

    public function endpoints(): array
    {
        $endpoints = [];

        foreach ($this->router->getRoutes()->getRoutes() as $route) {
            $family = $this->familyOf($route->uri());

            if ($family === null) {
                continue;
            }

            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $endpoints[] = $this->describe($family, $method, $route);
            }
        }

        usort($endpoints, fn (array $a, array $b) => [array_search($a['family'], array_keys(self::FAMILIES)), $a['uri'], $a['method']] <=> [array_search($b['family'], array_keys(self::FAMILIES)), $b['uri'], $b['method']]);

        return $endpoints;
    }

    public function postmanCollection(array $endpoints): array
    {
        $folders = [];

        foreach ($endpoints as $endpoint) {
            $folders[$endpoint['family']][] = $this->postmanItem($endpoint);
        }

        return [
            'info' => [
                'name' => 'DROJIO API v6 - Quick Delivery, KYC, Riders, AI Jobs, Rewards',
                'description' => 'Generated from the live route table and request classes. Set base_url and the three token variables, then run.',
                'schema' => 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
            ],
            'variable' => [
                ['key' => 'base_url', 'value' => 'http://localhost:8080'],
                ['key' => 'customer_token', 'value' => ''],
                ['key' => 'seller_token', 'value' => ''],
                ['key' => 'rider_token', 'value' => ''],
            ],
            'item' => collect($folders)->map(fn (array $items, string $name) => ['name' => $name, 'item' => $items])->values()->all(),
        ];
    }

    public function markdown(array $endpoints): string
    {
        $lines = [
            '# DROJIO API v6',
            '',
            'Generated from the live route table and request classes by `php artisan drojio:api-docs`. Do not edit by hand.',
            '',
            '## Conventions',
            '',
            '- Base path: `/api/v6`. Every response uses the envelope `{ identical_code, message, content, errors }`.',
            '- Authentication is a bearer token. Customer: Passport access token. Vendor and rider: the app token issued at login.',
            '- Endpoints marked **Idempotency-Key** accept (or require) the header. A repeated key with the same body replays the stored response with `Idempotent-Replayed: true`; the same key with a different body is rejected with 422.',
            '- Errors carry a stable `errors[0].error_code`; validation failures return 422.',
            '- Quick delivery, rider assignment, AI image enhancement and AI smart catalogue are each behind a feature flag and answer 403 `feature_disabled` while off.',
            '- Timestamps are UTC ISO 8601. Money is a decimal string with two places.',
            '',
        ];

        foreach (collect($endpoints)->groupBy('family') as $family => $items) {
            $lines[] = "## {$family}";
            $lines[] = '';

            foreach ($items as $endpoint) {
                $lines[] = "### `{$endpoint['method']} /{$endpoint['uri']}`";
                $lines[] = '';
                $lines[] = '- Auth: '.$endpoint['auth']['label'];

                if ($endpoint['idempotency'] !== null) {
                    $lines[] = '- Header: `Idempotency-Key` ('.$endpoint['idempotency'].')';
                }

                if ($endpoint['feature'] !== null) {
                    $lines[] = '- Feature flag: `'.$endpoint['feature'].'`';
                }

                if ($endpoint['fields'] !== []) {
                    $lines[] = '- '.($endpoint['method'] === 'GET' ? 'Query parameters' : ($endpoint['multipart'] ? 'Form fields (multipart)' : 'Body (JSON)')).':';

                    foreach ($endpoint['fields'] as $field) {
                        $lines[] = '  - `'.$field['name'].'` '.($field['required'] ? '(required)' : '(optional)').' - '.$field['type'].($field['constraints'] === '' ? '' : ', '.$field['constraints']);
                    }
                }

                $lines[] = '';
            }
        }

        return implode("\n", $lines)."\n";
    }

    private function familyOf(string $uri): ?string
    {
        foreach (self::FAMILIES as $family => $prefixes) {
            foreach ($prefixes as $prefix) {
                if ($uri === $prefix || str_starts_with($uri, $prefix.'/')) {
                    return $family;
                }
            }
        }

        return null;
    }

    private function describe(string $family, string $method, LaravelRoute $route): array
    {
        $middleware = $route->gatherMiddleware();
        $idempotency = collect($middleware)->first(fn ($item) => is_string($item) && str_starts_with($item, 'idempotent'));
        $feature = collect($middleware)->first(fn ($item) => is_string($item) && str_starts_with($item, 'feature:'));
        $fields = $this->fields($route);

        return [
            'family' => $family,
            'method' => $method,
            'uri' => $route->uri(),
            'auth' => $this->auth($middleware, $route->uri()),
            'idempotency' => $idempotency === null ? null : ($idempotency === 'idempotent:required' ? 'required' : 'optional'),
            'feature' => $feature === null ? null : substr($feature, strlen('feature:')),
            'fields' => $fields,
            'multipart' => collect($fields)->contains(fn (array $field) => $field['type'] === 'file'),
        ];
    }

    private function auth(array $middleware, string $uri): array
    {
        foreach (self::AUTH as $name => $auth) {
            if (in_array($name, $middleware, true)) {
                return $auth;
            }
        }

        if (str_ends_with($uri, '/events')) {
            return ['label' => 'Customer, vendor or rider token', 'variable' => 'customer_token'];
        }

        if (str_ends_with($uri, '/shipment') || str_contains($uri, '/grns')) {
            return ['label' => 'Customer or vendor token', 'variable' => 'customer_token'];
        }

        return ['label' => 'None', 'variable' => null];
    }

    private function fields(LaravelRoute $route): array
    {
        $action = $route->getActionName();

        if (! str_contains($action, '@')) {
            return [];
        }

        [$class, $method] = explode('@', $action);

        try {
            foreach ((new ReflectionMethod($class, $method))->getParameters() as $parameter) {
                $type = $parameter->getType();

                if ($type instanceof ReflectionNamedType && is_subclass_of($type->getName(), FormRequest::class)) {
                    return $this->fieldsFromRules((new ($type->getName()))->rules());
                }
            }
        } catch (Throwable) {
            return [];
        }

        return [];
    }

    private function fieldsFromRules(array $rules): array
    {
        $fields = [];

        foreach ($rules as $name => $rule) {
            if (str_contains($name, '.')) {
                continue;
            }

            $parts = collect(is_array($rule) ? $rule : explode('|', (string) $rule))->map(fn ($item) => is_object($item) ? (string) $item : (string) $item)->values();
            $constraints = $parts->reject(fn (string $part) => in_array($part, ['required', 'nullable', 'sometimes', 'string', 'integer', 'numeric', 'boolean', 'array', 'file', 'image', 'date'], true))->implode(', ');

            $fields[] = [
                'name' => $name,
                'required' => $parts->contains('required'),
                'type' => $this->typeOf($parts),
                'constraints' => str_replace('"', '', $constraints),
            ];
        }

        return $fields;
    }

    private function typeOf($parts): string
    {
        return match (true) {
            $parts->contains(fn ($part) => in_array($part, ['file', 'image'], true) || str_starts_with($part, 'mimes:')) => 'file',
            $parts->contains('integer') || $parts->contains(fn ($part) => str_starts_with($part, 'digits:')) => 'integer',
            $parts->contains('numeric') => 'number',
            $parts->contains('boolean') => 'boolean',
            $parts->contains('array') => 'array',
            $parts->contains('date') || $parts->contains(fn ($part) => str_starts_with($part, 'date_format:')) => 'date',
            default => 'string',
        };
    }

    private function exampleFor(array $field): mixed
    {
        if (preg_match('/in:([^,]+)/', $field['constraints'], $match)) {
            return trim($match[1]);
        }

        return match ($field['type']) {
            'integer' => 1,
            'number' => 1.5,
            'boolean' => true,
            'array' => [],
            'date' => '2026-01-31',
            'file' => '',
            default => Str::of($field['name'])->replace('_', ' ')->toString(),
        };
    }

    private function postmanItem(array $endpoint): array
    {
        $path = collect(explode('/', $endpoint['uri']))->map(fn (string $segment) => preg_match('/^\{(\w+)\??\}$/', $segment, $m) ? ':'.$m[1] : $segment)->all();
        $headers = [['key' => 'Accept', 'value' => 'application/json']];

        if ($endpoint['auth']['variable'] !== null) {
            $headers[] = ['key' => 'Authorization', 'value' => 'Bearer {{'.$endpoint['auth']['variable'].'}}'];
        }

        if ($endpoint['idempotency'] !== null) {
            $headers[] = ['key' => 'Idempotency-Key', 'value' => '{{$guid}}', 'description' => $endpoint['idempotency']];
        }

        $request = [
            'method' => $endpoint['method'],
            'header' => $headers,
            'url' => [
                'raw' => '{{base_url}}/'.implode('/', $path),
                'host' => ['{{base_url}}'],
                'path' => $path,
                'variable' => collect($path)->filter(fn ($segment) => str_starts_with($segment, ':'))->map(fn ($segment) => ['key' => substr($segment, 1), 'value' => '1'])->values()->all(),
            ],
        ];

        if ($endpoint['method'] === 'GET') {
            $request['url']['query'] = collect($endpoint['fields'])->map(fn (array $field) => $field['type'] === 'array'
                ? ['key' => $field['name'].'[]', 'value' => '1', 'disabled' => ! $field['required']]
                : ['key' => $field['name'], 'value' => (string) $this->exampleFor($field), 'disabled' => ! $field['required']])->all();
        } elseif ($endpoint['fields'] !== []) {
            $request['body'] = $endpoint['multipart']
                ? ['mode' => 'formdata', 'formdata' => collect($endpoint['fields'])->map(fn (array $field) => $field['type'] === 'file'
                    ? ['key' => $field['name'], 'type' => 'file', 'disabled' => ! $field['required']]
                    : ($field['type'] === 'array'
                        ? ['key' => $field['name'].'[]', 'value' => '1', 'type' => 'text', 'disabled' => ! $field['required']]
                        : ['key' => $field['name'], 'value' => (string) $this->exampleFor($field), 'type' => 'text', 'disabled' => ! $field['required']]))->all()]
                : ['mode' => 'raw', 'raw' => json_encode(collect($endpoint['fields'])->mapWithKeys(fn (array $field) => [$field['name'] => $this->exampleFor($field)])->all(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), 'options' => ['raw' => ['language' => 'json']]];
        }

        return ['name' => $endpoint['method'].' /'.$endpoint['uri'], 'request' => $request];
    }
}
