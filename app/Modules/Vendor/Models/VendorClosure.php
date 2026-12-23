<?php

namespace App\Modules\Vendor\Models;

use App\Modules\Tenancy\BelongsToVendor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['vendor_id', 'closed_on', 'reason'])]
class VendorClosure extends Model
{
    use BelongsToVendor;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'closed_on' => 'date',
        ];
    }
}
