<?php

namespace Tests\Feature\Modules\Ordering\Jobs;

use App\Modules\Ordering\Jobs\NotifyOrderPlaced;
use App\Modules\Ordering\Models\Customer;
use App\Modules\Ordering\Models\Order;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vendor\Enums\VendorMemberRole;
use App\Modules\Vendor\Models\Vendor;
use App\Modules\Vendor\Models\VendorChannel;
use App\Modules\Vendor\Models\VendorMember;
use App\Modules\WhatsApp\Enums\InboundEventType;
use App\Modules\WhatsApp\Models\InboundEvent;
use App\Modules\WhatsApp\Models\OutboundMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NotifyOrderPlacedTest extends TestCase
{
    use RefreshDatabase;

    public function test_confirms_to_the_customer_and_alerts_owner_and_staff_but_not_delivery(): void
    {
        config([
            'smartbiz.portal.base_url' => 'https://portal.test/api',
            'smartbiz.portal.vendor_uid' => 'central-uid',
            'smartbiz.portal.api_token' => 'central-token',
            'smartbiz.whatsapp.new_order_template' => null,
        ]);
        Http::preventStrayRequests();
        Http::fake(['portal.test/*' => fn () => Http::response(['result' => 'success', 'data' => ['wamid' => 'wamid.'.fake()->uuid(), 'status' => 'accepted']])]);

        $vendor = Vendor::factory()->create(['business_name' => 'Neekita Cloud Kitchen']);
        VendorChannel::factory()->for($vendor)->create();
        VendorMember::factory()->for($vendor)->owner()->create(['phone_number' => '918851613806']);
        VendorMember::factory()->for($vendor)->create(['phone_number' => '919000000001', 'role' => VendorMemberRole::Staff, 'verified_at' => now()]);
        VendorMember::factory()->for($vendor)->create(['phone_number' => '919000000002', 'role' => VendorMemberRole::Delivery, 'verified_at' => now()]);

        $customer = Customer::factory()->for($vendor)->create(['phone_number' => '917903152429']);
        $order = Order::factory()->for($customer)->create(['order_number' => 3, 'customer_name' => 'Ramnik', 'subtotal_paise' => 24000, 'total_paise' => 24000]);
        app(TenantContext::class)->run($vendor, fn () => $order->items()->create([
            'name' => 'Veg Thali', 'unit_price_paise' => 12000, 'quantity' => 2, 'line_total_paise' => 24000,
        ]));

        NotifyOrderPlaced::dispatchSync($order);

        Http::assertSent(fn (Request $request): bool => $request['phone_number'] === '917903152429'
            && str_contains($request['body_text'], 'Order #3 mil gaya')
            && str_contains($request['body_text'], '2 x Veg Thali = ₹240')
            && $request['buttons'] === ['1' => '📦 Order status', '2' => '❌ Order cancel #3']);
        Http::assertSent(fn (Request $request): bool => $request['phone_number'] === '918851613806'
            && str_contains($request['body_text'], 'Naya order #3')
            && $request['buttons'] === ['1' => '✅ Accept #3', '2' => '❌ Reject #3']);
        Http::assertSent(fn (Request $request): bool => $request['phone_number'] === '919000000001');
        Http::assertNotSent(fn (Request $request): bool => $request['phone_number'] === '919000000002');
        $this->assertSame([$order->id], OutboundMessage::pluck('order_id')->unique()->values()->all());
    }

    public function test_confirms_a_new_order_in_english_when_the_customer_prefers_english(): void
    {
        config([
            'smartbiz.portal.base_url' => 'https://portal.test/api',
            'smartbiz.portal.vendor_uid' => 'central-uid',
            'smartbiz.portal.api_token' => 'central-token',
            'smartbiz.whatsapp.new_order_template' => null,
        ]);
        Http::preventStrayRequests();
        Http::fake(['portal.test/*' => fn () => Http::response(['result' => 'success', 'data' => ['wamid' => 'wamid.'.fake()->uuid(), 'status' => 'accepted']])]);

        $vendor = Vendor::factory()->create(['business_name' => 'Neekita Cloud Kitchen']);
        VendorChannel::factory()->for($vendor)->create();
        VendorMember::factory()->for($vendor)->owner()->create(['phone_number' => '918851613806']);
        $customer = Customer::factory()->for($vendor)->create(['phone_number' => '917903152429', 'preferred_language' => 'en']);
        $order = Order::factory()->for($customer)->create(['order_number' => 3, 'customer_name' => 'Ramnik', 'subtotal_paise' => 24000, 'total_paise' => 24000]);
        app(TenantContext::class)->run($vendor, fn () => $order->items()->create([
            'name' => 'Veg Thali', 'unit_price_paise' => 12000, 'quantity' => 2, 'line_total_paise' => 24000,
        ]));

        NotifyOrderPlaced::dispatchSync($order);

        Http::assertSent(fn (Request $request): bool => $request['phone_number'] === '917903152429'
            && str_contains($request['body_text'], 'Order #3 received')
            && str_contains($request['body_text'], 'will confirm your order shortly'));
        Http::assertSent(fn (Request $request): bool => $request['phone_number'] === '918851613806'
            && str_contains($request['body_text'], 'Naya order #3'));
    }

    public function test_uses_the_template_for_staff_who_have_not_written_in_24_hours(): void
    {
        config([
            'smartbiz.portal.base_url' => 'https://portal.test/api',
            'smartbiz.portal.vendor_uid' => 'central-uid',
            'smartbiz.portal.api_token' => 'central-token',
            'smartbiz.whatsapp.new_order_template' => 'smartbiz_new_order',
            'smartbiz.whatsapp.new_order_template_language' => 'en',
        ]);
        Http::preventStrayRequests();
        Http::fake(['portal.test/*' => fn () => Http::response(['result' => 'success', 'data' => ['wamid' => 'wamid.'.fake()->uuid(), 'status' => 'accepted']])]);

        $vendor = Vendor::factory()->create(['business_name' => 'Neekita Cloud Kitchen']);
        VendorChannel::factory()->for($vendor)->create();
        VendorMember::factory()->for($vendor)->owner()->create(['phone_number' => '918851613806']);
        VendorMember::factory()->for($vendor)->create(['phone_number' => '919000000001', 'role' => VendorMemberRole::Staff, 'verified_at' => now()]);
        InboundEvent::create([
            'event_type' => InboundEventType::Message,
            'whatsapp_message_id' => 'wamid.staff-wrote',
            'sender_phone_number' => '919000000001',
            'body' => 'Hi',
            'payload' => [],
            'vendor_id' => $vendor->id,
        ]);
        $order = Order::factory()->for(Customer::factory()->for($vendor))->create(['order_number' => 8, 'customer_name' => 'Ramnik', 'total_paise' => 24000]);

        NotifyOrderPlaced::dispatchSync($order);

        Http::assertSent(fn (Request $request): bool => $request['phone_number'] === '918851613806'
            && str_ends_with($request->url(), '/contact/send-template-message')
            && $request['template_name'] === 'smartbiz_new_order'
            && [$request['field_1'], $request['field_2'], $request['field_3'], $request['field_4']] === ['Neekita Cloud Kitchen', '8', 'Ramnik', '₹240']);
        Http::assertSent(fn (Request $request): bool => $request['phone_number'] === '919000000001'
            && str_ends_with($request->url(), '/contact/send-interactive-message'));
    }
}
