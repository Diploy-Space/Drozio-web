<?php

namespace Tests\Feature\Platform;

use App\Services\New\Platform\ApiDocsGenerator;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ApiDocsGeneratorTest extends TestCase
{
    private function endpoint(string $method, string $uri): ?array
    {
        return collect(app(ApiDocsGenerator::class)->endpoints())->first(fn (array $endpoint) => $endpoint['method'] === $method && $endpoint['uri'] === $uri);
    }

    public function test_every_documented_family_is_present(): void
    {
        $families = collect(app(ApiDocsGenerator::class)->endpoints())->pluck('family')->unique()->all();

        foreach (array_keys(ApiDocsGenerator::FAMILIES) as $family) {
            $this->assertContains($family, $families);
        }
    }

    public function test_the_spec_kyc_routes_are_documented_with_vendor_auth(): void
    {
        foreach ([['GET', 'profile'], ['PUT', 'profile'], ['POST', 'documents'], ['GET', 'status'], ['POST', 'resubmit'], ['GET', 'requirements']] as [$method, $path]) {
            $endpoint = $this->endpoint($method, 'api/v6/drojio/vendor/verification/'.$path);

            $this->assertNotNull($endpoint, "$method $path is missing");
            $this->assertSame('seller_token', $endpoint['auth']['variable']);
        }
    }

    public function test_placing_an_order_needs_a_customer_token_and_an_idempotency_key(): void
    {
        $endpoint = $this->endpoint('POST', 'api/v6/quick/orders');

        $this->assertSame('customer_token', $endpoint['auth']['variable']);
        $this->assertSame('required', $endpoint['idempotency']);
        $this->assertSame('quick_delivery', $endpoint['feature']);
        $this->assertContains('address_id', array_column($endpoint['fields'], 'name'));
    }

    public function test_rider_routes_use_the_rider_token(): void
    {
        $this->assertSame('rider_token', $this->endpoint('POST', 'api/v6/delivery/tasks/{taskId}/location')['auth']['variable']);
        $this->assertSame('rider_token', $this->endpoint('GET', 'api/v6/delivery/availability')['auth']['variable']);
    }

    public function test_image_upload_is_documented_as_multipart(): void
    {
        $endpoint = $this->endpoint('POST', 'api/v6/drojio/vendor/ai/image-jobs');

        $this->assertTrue($endpoint['multipart']);
        $this->assertSame('ai_image_enhancement', $endpoint['feature']);
    }

    public function test_public_browse_endpoints_need_no_token(): void
    {
        $this->assertSame('None', $this->endpoint('POST', 'api/v6/quick/serviceability')['auth']['label']);
        $this->assertNull($this->endpoint('POST', 'api/v6/quick/serviceability')['auth']['variable']);
    }

    public function test_the_collection_is_valid_postman_v21_with_variables_and_folders(): void
    {
        $generator = app(ApiDocsGenerator::class);
        $collection = json_decode(json_encode($generator->postmanCollection($generator->endpoints())), true);

        $this->assertStringContainsString('v2.1.0', $collection['info']['schema']);
        $this->assertEqualsCanonicalizing(['base_url', 'customer_token', 'seller_token', 'rider_token'], array_column($collection['variable'], 'key'));
        $this->assertCount(count(ApiDocsGenerator::FAMILIES), $collection['item']);

        $placeOrder = collect($collection['item'])->flatMap(fn ($folder) => $folder['item'])->firstWhere('name', 'POST /api/v6/quick/orders');
        $headers = array_column($placeOrder['request']['header'], 'value', 'key');

        $this->assertSame('Bearer {{customer_token}}', $headers['Authorization']);
        $this->assertArrayHasKey('Idempotency-Key', $headers);
        $this->assertSame('raw', $placeOrder['request']['body']['mode']);
        $this->assertSame('{{base_url}}/api/v6/quick/orders', $placeOrder['request']['url']['raw']);
    }

    public function test_path_parameters_become_postman_variables(): void
    {
        $generator = app(ApiDocsGenerator::class);
        $collection = $generator->postmanCollection($generator->endpoints());
        $item = collect($collection['item'])->flatMap(fn ($folder) => $folder['item'])->firstWhere('name', 'GET /api/v6/quick/orders/{orderId}');

        $this->assertContains(':orderId', $item['request']['url']['path']);
        $this->assertSame('orderId', $item['request']['url']['variable'][0]['key']);
    }

    public function test_the_command_writes_the_collection_and_the_reference(): void
    {
        $path = 'storage/framework/testing/api-docs';
        File::deleteDirectory(base_path($path));

        $this->artisan('drojio:api-docs', ['--path' => $path])->assertSuccessful();

        $this->assertNotNull(json_decode(File::get(base_path($path.'/drojio-v6.postman_collection.json')), true));
        $markdown = File::get(base_path($path.'/DROJIO-API.md'));
        $this->assertStringContainsString('### `POST /api/v6/quick/orders`', $markdown);
        $this->assertStringContainsString('Idempotency-Key', $markdown);
        $this->assertStringContainsString('### `POST /api/v6/drojio/vendor/ai/image-jobs`', $markdown);

        File::deleteDirectory(base_path($path));
    }
}
