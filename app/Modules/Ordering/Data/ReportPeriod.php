<?php

namespace App\Modules\Ordering\Data;

use Carbon\CarbonImmutable;

/**
 * A reporting window with an exclusive end, and the earlier window it is
 * compared with (e.g. today so far against yesterday up to the same time).
 */
final readonly class ReportPeriod
{
    public function __construct(
        public string $label,
        public CarbonImmutable $from,
        public CarbonImmutable $until,
        public CarbonImmutable $previousFrom,
        public CarbonImmutable $previousUntil,
    ) {}
}
