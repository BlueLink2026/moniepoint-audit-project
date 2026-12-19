<?php

namespace Tests\Feature;

use App\Http\Controllers\StorefrontActivityController;
use App\Services\BigQueryService;
use Tests\TestCase;

class StorefrontActivityTest extends TestCase
{
    public function test_anonymous_requests_cannot_read_activity(): void
    {
        $this->getJson('/storefront/activity')->assertUnauthorized();
    }

    public function test_inbox_and_totals_are_separate(): void
    {
        $warehouse = $this->mock(BigQueryService::class);
        $warehouse->shouldReceive('query')->once()->andReturn(['rows' => [
            ['reference' => 'order-1', 'test_usd' => 710, 'live_usd' => 0, 'reviews' => 2],
        ]]);

        $response = (new StorefrontActivityController)($warehouse);
        $this->assertSame([
            'metrics' => ['test_usd' => 710, 'live_usd' => 0, 'reviews' => 2],
            'items' => [['reference' => 'order-1']],
        ], $response->getData(true));
    }

    public function test_missing_warehouse_does_not_produce_fake_activity(): void
    {
        $warehouse = $this->mock(BigQueryService::class);
        $warehouse->shouldReceive('query')->once()->andThrow(new \RuntimeException('offline'));
        $response = (new StorefrontActivityController)($warehouse);
        $this->assertSame(503, $response->getStatusCode());
        $this->assertStringNotContainsString('offline', $response->getContent());
    }
}
