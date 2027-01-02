<?php

namespace Tests\Feature\Modules\Ordering\Jobs;

use App\Modules\Ordering\Enums\OrderStatus;
use App\Modules\Ordering\Jobs\NotifyOrderStatusChanged;
use App\Modules\Ordering\Models\Customer;
use App\Modules\Ordering\Models\Order;
use App\Modules\Vendor\Models\Vendor;
use App\Modules\Vendor\Models\VendorChannel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NotifyOrderStatusChangedTest extends TestCase
{
    use RefreshDatabase;

    public function test_tells_the_customer_in_english_when_they_prefer_english(): void
    {
        config([
            'smartbiz.portal.base_url' => 'https://portal.test/api',
            'smartbiz.portal.vendor_uid' => 'central-uid',
            'smartbiz.portal.api_token' => 'central-token',
        ]);
        Http::preventStrayRequests();
        Http::fake(['portal.test/*' => fn () => Http::response(['result' => 'success', 'data' => ['wamid' => 'wamid.'.fake()->uuid(), 'status' => 'accepted']])]);

        $vendor = Vendor::factory()->create(['business_name' => 'Neekita Cloud Kitchen']);
        VendorChannel::factory()->for($vendor)->create();
        $customer = Customer::factory()->for($vendor)->create(['phone_number' => '917903152429', 'preferred_language' => 'en']);
        $order = Order::factory()->for($customer)->create(['order_number' => 4, 'status' => OrderStatus::Accepted]);

        NotifyOrderStatusChanged::dispatchSync($order);

        Http::assertSent(fn (Request $request): bool => $request['phone_number'] === '917903152429'
            && str_contains($request['body_text'], 'Your order #4 is confirmed')
            && $request['buttons'] === ['1' => '📦 Order status']);
    }

    public function test_tells_the_customer_in_hindi_by_default(): void
    {
        config([
            'smartbiz.portal.base_url' => 'https://portal.test/api',
            'smartbiz.portal.vendor_uid' => 'central-uid',
            'smartbiz.portal.api_token' => 'central-token',
        ]);
        Http::preventStrayRequests();
        Http::fake(['portal.test/*' => fn () => Http::response(['result' => 'success', 'data' => ['wamid' => 'wamid.'.fake()->uuid(), 'status' => 'accepted']])]);

        $vendor = Vendor::factory()->create(['business_name' => 'Neekita Cloud Kitchen']);
        VendorChannel::factory()->for($vendor)->create();
        $customer = Customer::factory()->for($vendor)->create(['phone_number' => '917903152429']);
        $order = Order::factory()->for($customer)->create(['order_number' => 4, 'status' => OrderStatus::Accepted]);

        NotifyOrderStatusChanged::dispatchSync($order);

        Http::assertSent(fn (Request $request): bool => $request['phone_number'] === '917903152429'
            && str_contains($request['body_text'], 'order #4 confirm ho gaya'));
    }
}
