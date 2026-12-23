<?php

namespace App\Modules\Vendor\Models;

use App\Modules\Tenancy\BelongsToVendor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A weekly opening window; day_of_week follows Carbon (0 = Sunday).
 */
#[Fillable(['vendor_id', 'day_of_week', 'opens_at', 'closes_at'])]
class VendorOperatingHour extends Model
{
    use BelongsToVendor;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'day_of_week' => 'integer',
        ];
    }
}
