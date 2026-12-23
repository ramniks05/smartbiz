<?php

namespace Tests\Feature\Modules\Vendor\Services;

use App\Modules\Vendor\Models\Vendor;
use App\Modules\Vendor\Models\VendorMember;
use App\Modules\Vendor\Services\VendorMemberDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VendorMemberDirectoryTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '919876543210';

    public function test_returns_memberships_of_one_phone_across_several_shops(): void
    {
        [$vendorA, $vendorB] = Vendor::factory()->count(2)->create();
        VendorMember::factory()->for($vendorA)->owner()->create(['phone_number' => self::PHONE]);
        VendorMember::factory()->for($vendorB)->create(['phone_number' => self::PHONE]);

        $memberships = app(VendorMemberDirectory::class)->activeMembershipsForPhone(self::PHONE);

        $this->assertEquals([$vendorA->id, $vendorB->id], $memberships->pluck('vendor_id')->all());
    }

    public function test_matches_a_phone_number_given_in_local_format(): void
    {
        VendorMember::factory()->create(['phone_number' => self::PHONE]);

        $memberships = app(VendorMemberDirectory::class)->activeMembershipsForPhone('098765 43210');

        $this->assertCount(1, $memberships);
    }

    public function test_excludes_unverified_inactive_and_suspended_vendor_memberships(): void
    {
        VendorMember::factory()->unverified()->create(['phone_number' => self::PHONE]);
        VendorMember::factory()->create(['phone_number' => self::PHONE, 'is_active' => false]);
        VendorMember::factory()->for(Vendor::factory()->suspended())->create(['phone_number' => self::PHONE]);

        $this->assertCount(0, app(VendorMemberDirectory::class)->activeMembershipsForPhone(self::PHONE));
    }
}
