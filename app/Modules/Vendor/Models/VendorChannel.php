<?php

namespace App\Modules\Vendor\Models;

use App\Modules\Tenancy\BelongsToVendor;
use App\Modules\Vendor\Enums\ChannelType;
use Database\Factories\VendorChannelFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * How customers reach a vendor on WhatsApp: through the shared central
 * number, or through the vendor's own number managed by the existing portal.
 * For dedicated channels, `portal_vendor_reference` is the vendor UID in the portal.
 */
#[Fillable(['vendor_id', 'type', 'whatsapp_phone_number_id', 'display_phone_number', 'portal_vendor_reference', 'portal_api_token', 'is_active'])]
#[Hidden(['portal_api_token'])]
#[UseFactory(VendorChannelFactory::class)]
class VendorChannel extends Model
{
    /** @use HasFactory<VendorChannelFactory> */
    use BelongsToVendor, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ChannelType::class,
            'portal_api_token' => 'encrypted',
            'is_active' => 'boolean',
        ];
    }
}
