<?php

namespace Tests\Feature\Modules\Ordering\Services;

use App\Modules\Ordering\Enums\Fulfilment;
use App\Modules\Ordering\Enums\OrderStatus;
use App\Modules\Ordering\Models\Customer;
use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Services\SalesReport;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vendor\Models\Vendor;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesReportTest extends TestCase
{
    use RefreshDatabase;

    private const TIMEZONE = 'Asia/Kolkata';

    private Vendor $vendor;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-23 14:00', self::TIMEZONE));
        $this->vendor = Vendor::factory()->create(['timezone' => self::TIMEZONE]);
        $this->customer = Customer::factory()->for($this->vendor)->create();
        app(TenantContext::class)->set($this->vendor);
    }

    /**
     * @param  array<string, int>  $items  name => quantity, priced at ₹100 each
     */
    private function order(string $placedAt, array $items = ['Thali' => 1], OrderStatus $status = OrderStatus::Completed, ?Customer $customer = null, Fulfilment $fulfilment = Fulfilment::Pickup): Order
    {
        $totalPaise = array_sum($items) * 10000;
        $order = Order::factory()->for($customer ?? $this->customer)->create([
            'placed_at' => CarbonImmutable::parse($placedAt, self::TIMEZONE)->utc(),
            'status' => $status,
            'fulfilment' => $fulfilment,
            'subtotal_paise' => $totalPaise,
            'total_paise' => $totalPaise,
        ]);

        foreach ($items as $name => $quantity) {
            $order->items()->create(['name' => $name, 'unit_price_paise' => 10000, 'quantity' => $quantity, 'line_total_paise' => $quantity * 10000]);
        }

        return $order;
    }

    /**
     * @return array<string, mixed>
     */
    private function report(string $period): array
    {
        $salesReport = app(SalesReport::class);

        return $salesReport->generate($this->vendor, $salesReport->period($this->vendor, $period));
    }

    public function test_todays_report_counts_orders_and_leaves_rejected_ones_out_of_sales(): void
    {
        $this->order('2026-12-23 09:10', ['Thali' => 2, 'Lassi' => 1]);
        $this->order('2026-12-23 13:05', ['Thali' => 1], OrderStatus::Accepted, fulfilment: Fulfilment::Delivery);
        $this->order('2026-12-23 13:40', ['Biryani' => 1]);
        $this->order('2026-12-23 11:00', ['Biryani' => 5], OrderStatus::Rejected);

        $report = $this->report('today');

        $this->assertSame('Today', $report['period']);
        $this->assertSame('23 Dec 2026', $report['dates']);
        $this->assertSame(['received' => 4, 'completed' => 2, 'in_progress' => 1, 'rejected' => 1, 'cancelled' => 0], $report['orders']);
        $this->assertSame('₹500', $report['sales']);
        $this->assertSame('₹400', $report['cash_collected']);
        $this->assertSame('₹100', $report['cash_pending']);
        $this->assertSame('₹167', $report['average_order']);
        $this->assertSame(2, $report['pickup_orders']);
        $this->assertSame(1, $report['delivery_orders']);
        $this->assertSame(['name' => 'Thali', 'quantity' => 3, 'sales' => '₹300'], $report['top_items'][0]);
        $this->assertCount(3, $report['top_items']);
        $this->assertSame('1 PM - 2 PM', $report['busiest_hour']);
        $this->assertNull($report['best_day']);
    }

    public function test_days_follow_the_shops_timezone(): void
    {
        $this->order('2026-12-22 23:30');
        $this->order('2026-12-23 00:30');

        $this->assertSame(1, $this->report('today')['orders']['received']);
        $this->assertSame(1, $this->report('yesterday')['orders']['received']);
    }

    public function test_today_is_compared_with_the_same_hours_yesterday(): void
    {
        $this->order('2026-12-23 10:00', ['Thali' => 3]);
        $this->order('2026-12-22 10:00', ['Thali' => 2]);
        $this->order('2026-12-22 20:00', ['Thali' => 4]);

        $this->assertSame(['sales' => '₹200', 'orders' => 1, 'sales_change_percent' => 50.0], $this->report('today')['previous_period']);
    }

    public function test_this_month_is_compared_with_last_month_up_to_the_same_day(): void
    {
        $this->order('2026-12-05 12:00', ['Thali' => 2]);
        $this->order('2026-11-20 12:00', ['Thali' => 4]);
        $this->order('2026-11-28 12:00', ['Thali' => 9]);

        $this->assertSame(['sales' => '₹400', 'orders' => 1, 'sales_change_percent' => -50.0], $this->report('this_month')['previous_period']);
    }

    public function test_separates_new_customers_from_returning_ones(): void
    {
        $this->order('2026-12-10 12:00');
        $this->order('2026-12-23 12:00');
        $newCustomer = Customer::factory()->for($this->vendor)->create();
        $this->order('2026-12-23 12:30', customer: $newCustomer);
        $rejectedBefore = Customer::factory()->for($this->vendor)->create();
        $this->order('2026-12-05 12:00', status: OrderStatus::Rejected, customer: $rejectedBefore);
        $this->order('2026-12-23 13:00', customer: $rejectedBefore);

        $this->assertSame(['total' => 3, 'new' => 2, 'returning' => 1], $this->report('today')['customers']);
    }

    public function test_last_week_runs_monday_to_sunday_and_names_the_best_day(): void
    {
        $this->order('2026-12-14 12:00', ['Thali' => 1]);
        $this->order('2026-12-19 12:00', ['Thali' => 3]);
        $this->order('2026-12-20 23:00', ['Thali' => 2]);
        $this->order('2026-12-21 09:00', ['Thali' => 9]);

        $report = $this->report('last_week');

        $this->assertSame('14 Dec - 20 Dec 2026', $report['dates']);
        $this->assertSame('₹600', $report['sales']);
        $this->assertSame('Sat, 19 Dec (₹300)', $report['best_day']);
    }

    public function test_an_empty_period_reports_zeroes(): void
    {
        $report = $this->report('this_month');

        $this->assertSame(0, $report['orders']['received']);
        $this->assertSame('₹0', $report['sales']);
        $this->assertNull($report['average_order']);
        $this->assertSame([], $report['top_items']);
        $this->assertNull($report['busiest_hour']);
        $this->assertNull($report['previous_period']['sales_change_percent']);
    }
}
