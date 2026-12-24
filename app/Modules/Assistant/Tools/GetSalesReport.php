<?php

namespace App\Modules\Assistant\Tools;

use App\Modules\Ordering\Services\SalesReport;
use App\Modules\Vendor\Models\Vendor;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetSalesReport implements Tool
{
    public function __construct(private Vendor $vendor, private SalesReport $salesReport) {}

    public function description(): Stringable|string
    {
        return "Get the shop's sales report: sales, orders by status, cash collected and pending, average order, top items, new and returning customers, busiest hour, best day and the change against the previous period of the same length. Use a named period, or 'custom' with from_date and to_date (YYYY-MM-DD, both included).";
    }

    public function handle(Request $request): Stringable|string
    {
        try {
            $input = $request->validate([
                'period' => ['required', Rule::in([...SalesReport::PERIODS, 'custom'])],
                'from_date' => ['required_if:period,custom', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
                'to_date' => ['required_if:period,custom', 'nullable', 'date_format:Y-m-d', 'after_or_equal:from_date'],
            ]);
        } catch (ValidationException $exception) {
            return 'The report could not be made: '.implode(' ', $exception->validator->errors()->all());
        }

        if ($input['period'] === 'custom') {
            if (CarbonImmutable::parse($input['from_date'])->diffInDays(CarbonImmutable::parse($input['to_date'])) >= SalesReport::MAX_DAYS) {
                return 'The report could not be made: choose at most '.SalesReport::MAX_DAYS.' days.';
            }

            $period = $this->salesReport->days($this->vendor, $input['from_date'], $input['to_date']);
        } else {
            $period = $this->salesReport->period($this->vendor, $input['period']);
        }

        return json_encode($this->salesReport->generate($this->vendor, $period), JSON_UNESCAPED_UNICODE);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'period' => $schema->string()->enum([...SalesReport::PERIODS, 'custom'])->required(),
            'from_date' => $schema->string()->description('First day for a custom period, YYYY-MM-DD.'),
            'to_date' => $schema->string()->description('Last day for a custom period, YYYY-MM-DD.'),
        ];
    }
}
