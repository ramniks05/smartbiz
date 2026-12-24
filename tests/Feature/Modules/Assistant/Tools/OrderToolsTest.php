<?php

namespace Tests\Feature\Modules\Assistant\Tools;

use App\Modules\Assistant\Agents\OwnerAssistant;
use App\Modules\Assistant\Tools\GetSalesReport;
use App\Modules\Assistant\Tools\ListOrders;
use App\Modules\Assistant\Tools\UpdateOrderStatus;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Ordering\Enums\Fulfilment;
use App\Modules\Ordering\Enums\OrderStatus;
use App\Modules\Ordering\Jobs\NotifyOrderStatusChanged;
use App\Modules\Ordering\Models\Customer;
use App\Modules\Ordering\Models\Order;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vendor\Enums\VendorMemberRole;
use App\Modules\Vendor\Models\Vendor;
use App\Modules\Vendor\Models\VendorMember;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Ai\Tools\Request;
use Tests\TestCase;

class OrderToolsTest extends TestCase
{
    use RefreshDatabase;

    private Vendor $vendor;

    private VendorMember $owner;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake([NotifyOrderStatusChanged::class]);

        $this->vendor = Vendor::factory()->create();
        $this->owner = VendorMember::factory()->for($this->vendor)->owner()->create();
        $this->customer = Customer::factory()->for($this->vendor)->create();
        app(TenantContext::class)->set($this->vendor);
    }

    private function order(array $attributes = []): Order
    {
        return Order::factory()->for($this->customer)->create($attributes);
    }

    private function updateOrderStatus(array $arguments): string
    {
        return (string) app()->make(UpdateOrderStatus::class, ['vendor' => $this->vendor, 'member' => $this->owner])->handle(new Request($arguments));
    }

    public function test_accepting_an_order_updates_it_audits_and_notifies_the_customer(): void
    {
        $order = $this->order(['order_number' => 5]);

        $result = $this->updateOrderStatus(['order_number' => 5, 'status' => 'accepted']);

        $this->assertSame('Order #5 is now accepted. The customer has been informed.', $result);
        $this->assertSame(OrderStatus::Accepted, $order->fresh()->status);
        $audit = AuditLog::where('action', 'order.status_changed')->sole();
        $this->assertTrue($audit->actor->is($this->owner));
        Queue::assertPushed(NotifyOrderStatusChanged::class, fn (NotifyOrderStatusChanged $job): bool => $job->order->is($order));
    }

    public function test_refuses_an_impossible_status_change(): void
    {
        $order = $this->order(['order_number' => 5, 'status' => OrderStatus::Completed]);

        $result = $this->updateOrderStatus(['order_number' => 5, 'status' => 'accepted']);

        $this->assertSame('Order #5 is completed and cannot become accepted.', $result);
        $this->assertSame(OrderStatus::Completed, $order->fresh()->status);
        Queue::assertNothingPushed();
    }

    public function test_a_pickup_order_cannot_go_out_for_delivery(): void
    {
        $this->order(['order_number' => 5, 'status' => OrderStatus::Accepted, 'fulfilment' => Fulfilment::Pickup]);

        $result = $this->updateOrderStatus(['order_number' => 5, 'status' => 'out_for_delivery']);

        $this->assertStringContainsString('pickup order', $result);
    }

    public function test_cannot_change_another_shops_order(): void
    {
        $otherVendor = Vendor::factory()->create();
        app(TenantContext::class)->run($otherVendor, fn () => Order::factory()->for(Customer::factory()->for($otherVendor))->create(['order_number' => 9]));

        $result = $this->updateOrderStatus(['order_number' => 9, 'status' => 'accepted']);

        $this->assertSame('No order #9 exists in this shop.', $result);
    }

    public function test_sales_report_covers_a_custom_range_of_whole_days(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-23 14:00', 'Asia/Kolkata'));
        $this->vendor->update(['timezone' => 'Asia/Kolkata']);
        $this->order(['placed_at' => CarbonImmutable::parse('2026-12-01 09:00', 'Asia/Kolkata')->utc(), 'status' => OrderStatus::Completed]);
        $this->order(['placed_at' => CarbonImmutable::parse('2026-12-15 22:00', 'Asia/Kolkata')->utc(), 'status' => OrderStatus::Completed]);
        $this->order(['placed_at' => CarbonImmutable::parse('2026-12-16 08:00', 'Asia/Kolkata')->utc(), 'status' => OrderStatus::Completed]);

        $report = json_decode((string) app()->make(GetSalesReport::class, ['vendor' => $this->vendor])
            ->handle(new Request(['period' => 'custom', 'from_date' => '2026-12-01', 'to_date' => '2026-12-15'])), true);

        $this->assertSame('01 Dec - 15 Dec 2026', $report['dates']);
        $this->assertSame(2, $report['orders']['received']);
        $this->assertSame('₹400', $report['sales']);
    }

    public function test_sales_report_explains_invalid_dates(): void
    {
        $result = (string) app()->make(GetSalesReport::class, ['vendor' => $this->vendor])
            ->handle(new Request(['period' => 'custom', 'from_date' => '2026-12-15', 'to_date' => '2026-12-01']));

        $this->assertStringStartsWith('The report could not be made:', $result);
    }

    public function test_only_the_owner_gets_the_sales_report_tool(): void
    {
        $staff = VendorMember::factory()->for($this->vendor)->create(['role' => VendorMemberRole::Staff]);
        $hasSalesTool = fn (VendorMember $member): bool => collect((new OwnerAssistant($this->vendor, $member))->tools())
            ->contains(fn (object $tool): bool => $tool instanceof GetSalesReport);

        $this->assertTrue($hasSalesTool($this->owner));
        $this->assertFalse($hasSalesTool($staff));
    }

    public function test_list_orders_returns_open_orders_by_default(): void
    {
        $this->order(['order_number' => 1, 'status' => OrderStatus::Completed]);
        $this->order(['order_number' => 2, 'customer_name' => 'Ramnik', 'total_paise' => 24000]);

        $orders = json_decode((string) app()->make(ListOrders::class, ['vendor' => $this->vendor])->handle(new Request), true);

        $this->assertCount(1, $orders);
        $this->assertSame(2, $orders[0]['order_number']);
        $this->assertSame('Ramnik', $orders[0]['customer']);
        $this->assertEquals(240, $orders[0]['total_rupees']);
    }
}
