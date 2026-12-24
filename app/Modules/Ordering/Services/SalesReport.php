<?php

namespace App\Modules\Ordering\Services;

use App\Modules\Ordering\Data\ReportPeriod;
use App\Modules\Ordering\Enums\Fulfilment;
use App\Modules\Ordering\Enums\OrderStatus;
use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Models\OrderItem;
use App\Modules\Shared\Support\Money;
use App\Modules\Vendor\Models\Vendor;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Summarises a shop's sales for a period in the shop's timezone. Rejected
 * and cancelled orders are counted but never included in sales.
 */
final class SalesReport
{
    public const PERIODS = ['today', 'yesterday', 'this_week', 'last_week', 'this_month', 'last_month', 'last_7_days', 'last_30_days'];

    public const MAX_DAYS = 366;

    private const TOP_ITEMS = 5;

    /**
     * Resolves a named period in the shop's timezone. Periods that are still
     * running are compared with the previous period up to the same point.
     */
    public function period(Vendor $vendor, string $period): ReportPeriod
    {
        $now = CarbonImmutable::now($this->timezone($vendor));
        $today = $now->startOfDay();
        $week = $now->startOfWeek(CarbonInterface::MONDAY);
        $month = $now->startOfMonth();

        return match ($period) {
            'today' => $this->runningPeriod('Today', $today, $now, $today->subDay()),
            'yesterday' => $this->closedPeriod('Yesterday', $today->subDay(), $today, $today->subDays(2)),
            'this_week' => $this->runningPeriod('This week', $week, $now, $week->subWeek()),
            'last_week' => $this->closedPeriod('Last week', $week->subWeek(), $week, $week->subWeeks(2)),
            'this_month' => $this->runningPeriod('This month', $month, $now, $month->subMonthNoOverflow()),
            'last_month' => $this->closedPeriod('Last month', $month->subMonthNoOverflow(), $month, $month->subMonthsNoOverflow(2)),
            'last_7_days' => $this->runningPeriod('Last 7 days', $today->subDays(6), $now, $today->subDays(13)),
            'last_30_days' => $this->runningPeriod('Last 30 days', $today->subDays(29), $now, $today->subDays(59)),
        };
    }

    /**
     * Resolves whole calendar days, from the start of the first to the end of
     * the last, compared with the same number of days just before.
     */
    public function days(Vendor $vendor, string $fromDate, string $toDate): ReportPeriod
    {
        $timezone = $this->timezone($vendor);
        $from = CarbonImmutable::parse($fromDate, $timezone)->startOfDay();
        $end = CarbonImmutable::parse($toDate, $timezone)->addDay()->startOfDay();

        return $this->runningPeriod('Selected dates', $from, min($end, CarbonImmutable::now($timezone)), $from->subDays((int) $from->diffInDays($end)));
    }

    /**
     * @return array{
     *     period: string,
     *     dates: string,
     *     orders: array{received: int, completed: int, in_progress: int, rejected: int, cancelled: int},
     *     sales: string,
     *     cash_collected: string,
     *     cash_pending: string,
     *     average_order: string|null,
     *     delivery_fees: string,
     *     pickup_orders: int,
     *     delivery_orders: int,
     *     top_items: list<array{name: string, quantity: int, sales: string}>,
     *     customers: array{total: int, new: int, returning: int},
     *     busiest_hour: string|null,
     *     best_day: string|null,
     *     previous_period: array{sales: string, orders: int, sales_change_percent: float|null}
     * }
     */
    public function generate(Vendor $vendor, ReportPeriod $period): array
    {
        $timezone = $this->timezone($vendor);
        $from = $period->from->setTimezone($timezone);
        $until = $period->until->setTimezone($timezone);

        $orders = $this->ordersBetween($vendor, $from, $until)
            ->get(['id', 'customer_id', 'status', 'fulfilment', 'total_paise', 'delivery_fee_paise', 'placed_at']);
        $sold = $orders->reject(fn (Order $order): bool => in_array($order->status, OrderStatus::unsold(), true));
        $salesPaise = (int) $sold->sum('total_paise');

        $previous = $this->ordersBetween($vendor, $period->previousFrom, $period->previousUntil)->whereNotIn('status', OrderStatus::unsold());
        $previousSalesPaise = (int) (clone $previous)->sum('total_paise');

        return [
            'period' => $period->label,
            'dates' => $this->dates($from, $until),
            'orders' => [
                'received' => $orders->count(),
                'completed' => $orders->where('status', OrderStatus::Completed)->count(),
                'in_progress' => $orders->whereIn('status', OrderStatus::open())->count(),
                'rejected' => $orders->where('status', OrderStatus::Rejected)->count(),
                'cancelled' => $orders->where('status', OrderStatus::Cancelled)->count(),
            ],
            'sales' => Money::format($salesPaise),
            'cash_collected' => Money::format((int) $sold->where('status', OrderStatus::Completed)->sum('total_paise')),
            'cash_pending' => Money::format((int) $sold->whereIn('status', OrderStatus::open())->sum('total_paise')),
            'average_order' => $sold->isEmpty() ? null : Money::format((int) round($salesPaise / $sold->count() / 100) * 100),
            'delivery_fees' => Money::format((int) $sold->sum('delivery_fee_paise')),
            'pickup_orders' => $sold->where('fulfilment', Fulfilment::Pickup)->count(),
            'delivery_orders' => $sold->where('fulfilment', Fulfilment::Delivery)->count(),
            'top_items' => $this->topItems($sold),
            'customers' => $this->customers($vendor, $sold, $from),
            'busiest_hour' => $this->busiestHour($sold, $timezone),
            'best_day' => $from->diffInDays($until) > 1 ? $this->bestDay($sold, $timezone) : null,
            'previous_period' => [
                'sales' => Money::format($previousSalesPaise),
                'orders' => $previous->count(),
                'sales_change_percent' => $previousSalesPaise === 0 ? null : round(($salesPaise - $previousSalesPaise) / $previousSalesPaise * 100, 1),
            ],
        ];
    }

    private function runningPeriod(string $label, CarbonImmutable $from, CarbonImmutable $until, CarbonImmutable $previousFrom): ReportPeriod
    {
        $previousUntil = min($previousFrom->addSeconds((int) $from->diffInSeconds($until)), $from);

        return new ReportPeriod($label, $from, $until, $previousFrom, $previousUntil);
    }

    private function closedPeriod(string $label, CarbonImmutable $from, CarbonImmutable $until, CarbonImmutable $previousFrom): ReportPeriod
    {
        return new ReportPeriod($label, $from, $until, $previousFrom, $from);
    }

    /**
     * @return Builder<Order>
     */
    private function ordersBetween(Vendor $vendor, CarbonImmutable $from, CarbonImmutable $until): Builder
    {
        $appTimezone = (string) config('app.timezone');

        return Order::query()
            ->where('vendor_id', $vendor->id)
            ->where('placed_at', '>=', $from->setTimezone($appTimezone))
            ->where('placed_at', '<', $until->setTimezone($appTimezone));
    }

    /**
     * @param  Collection<int, Order>  $sold
     * @return list<array{name: string, quantity: int, sales: string}>
     */
    private function topItems(Collection $sold): array
    {
        if ($sold->isEmpty()) {
            return [];
        }

        return OrderItem::query()
            ->whereIn('order_id', $sold->modelKeys())
            ->selectRaw('name, sum(quantity) as total_quantity, sum(line_total_paise) as total_paise')
            ->groupBy('name')
            ->orderByDesc('total_quantity')
            ->orderByDesc('total_paise')
            ->limit(self::TOP_ITEMS)
            ->get()
            ->map(fn (OrderItem $item): array => [
                'name' => $item->name,
                'quantity' => (int) $item->getAttribute('total_quantity'),
                'sales' => Money::format((int) $item->getAttribute('total_paise')),
            ])
            ->all();
    }

    /**
     * A customer is new when this period holds their first sale with the shop.
     *
     * @param  Collection<int, Order>  $sold
     * @return array{total: int, new: int, returning: int}
     */
    private function customers(Vendor $vendor, Collection $sold, CarbonImmutable $from): array
    {
        $customerIds = $sold->pluck('customer_id')->unique()->values();

        $returning = $customerIds->isEmpty() ? 0 : Order::query()
            ->where('vendor_id', $vendor->id)
            ->whereIn('customer_id', $customerIds)
            ->whereNotIn('status', OrderStatus::unsold())
            ->where('placed_at', '<', $from->setTimezone((string) config('app.timezone')))
            ->distinct()
            ->count('customer_id');

        return ['total' => $customerIds->count(), 'new' => $customerIds->count() - $returning, 'returning' => $returning];
    }

    /**
     * @param  Collection<int, Order>  $sold
     */
    private function busiestHour(Collection $sold, string $timezone): ?string
    {
        if ($sold->isEmpty()) {
            return null;
        }

        $hour = (int) $sold->countBy(fn (Order $order): int => (int) $order->placed_at->setTimezone($timezone)->format('G'))
            ->sortDesc()
            ->keys()
            ->first();
        $start = CarbonImmutable::today($timezone)->setHour($hour);

        return $start->format('g A').' - '.$start->addHour()->format('g A');
    }

    /**
     * @param  Collection<int, Order>  $sold
     */
    private function bestDay(Collection $sold, string $timezone): ?string
    {
        if ($sold->isEmpty()) {
            return null;
        }

        $days = $sold->groupBy(fn (Order $order): string => $order->placed_at->setTimezone($timezone)->toDateString())
            ->map(fn (Collection $orders): int => (int) $orders->sum('total_paise'))
            ->sortDesc();

        return CarbonImmutable::parse((string) $days->keys()->first(), $timezone)->format('D, d M').' ('.Money::format((int) $days->first()).')';
    }

    private function dates(CarbonImmutable $from, CarbonImmutable $until): string
    {
        $lastDay = $until->subSecond();

        return $from->isSameDay($lastDay)
            ? $from->format('d M Y')
            : $from->format('d M').' - '.$lastDay->format('d M Y');
    }

    private function timezone(Vendor $vendor): string
    {
        return $vendor->timezone ?: (string) config('smartbiz.default_timezone');
    }
}
