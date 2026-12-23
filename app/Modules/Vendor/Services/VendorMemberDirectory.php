<?php

namespace App\Modules\Vendor\Services;

use App\Modules\Shared\Support\PhoneNumber;
use App\Modules\Tenancy\VendorScope;
use App\Modules\Vendor\Models\VendorMember;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Finds which shops a WhatsApp sender may manage. Only verified, active
 * members of active vendors qualify; one phone may belong to several shops.
 */
class VendorMemberDirectory
{
    /**
     * @return Collection<int, VendorMember>
     */
    public function activeMembershipsForPhone(string $phoneNumber): Collection
    {
        return VendorMember::withoutGlobalScope(VendorScope::class)
            ->with('vendor')
            ->where('phone_number', PhoneNumber::normalize($phoneNumber))
            ->where('is_active', true)
            ->whereNotNull('verified_at')
            ->whereHas('vendor', fn (Builder $query) => $query->active())
            ->orderBy('vendor_id')
            ->get();
    }
}
