<?php

namespace Tests\Feature\Modules\Assistant\Services;

use App\Modules\Assistant\Services\OwnerMenu;
use App\Modules\Vendor\Enums\VendorMemberRole;
use App\Modules\Vendor\Models\Vendor;
use App\Modules\Vendor\Models\VendorMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OwnerMenuTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return list<string>
     */
    private function rowTitles(Vendor $vendor, VendorMember $member): array
    {
        $sections = app(OwnerMenu::class)->message($vendor, $member)->toPayload()['list_data']['sections'];

        return collect($sections)->flatMap(fn (array $section): array => array_column($section['rows'], 'title'))->values()->all();
    }

    public function test_owner_sees_reports_and_the_option_to_pause_orders(): void
    {
        $vendor = Vendor::factory()->create(['is_accepting_orders' => true]);
        $owner = VendorMember::factory()->for($vendor)->owner()->create();

        $titles = $this->rowTitles($vendor, $owner);

        $this->assertContains('📊 Aaj ki sale', $titles);
        $this->assertContains('🍽️ Menu / Item khatam', $titles);
        $this->assertContains('⏸️ Orders band karein', $titles);
        $this->assertNotContains('▶️ Orders chalu karein', $titles);
        $this->assertSame('📋 Options', app(OwnerMenu::class)->message($vendor, $owner)->toPayload()['list_data']['button_text']);
    }

    public function test_boutique_options_use_product_for_managing_items(): void
    {
        $vendor = Vendor::factory()->boutique()->create(['is_accepting_orders' => true]);
        $owner = VendorMember::factory()->for($vendor)->owner()->create();

        $titles = $this->rowTitles($vendor, $owner);
        $addItem = collect(app(OwnerMenu::class)->message($vendor, $owner)->toPayload()['list_data']['sections'])
            ->flatMap(fn (array $section): array => $section['rows'])
            ->firstWhere('id', 'owner:add_item');

        $this->assertContains('👗 Product / Item khatam', $titles);
        $this->assertNotContains('👗 Catalogue / Item khatam', $titles);
        $this->assertNotContains('🍽️ Menu / Item khatam', $titles);
        $this->assertSame('Product mein naya item jodiye', $addItem['description']);
        $this->assertSame('Main product mein naya item add karna chahta hoon. Mujhse zaroori details poochho.', app(OwnerMenu::class)->promptFor('owner:add_item', null, $vendor));
    }

    public function test_staff_do_not_see_reports_and_a_paused_shop_offers_resuming(): void
    {
        $vendor = Vendor::factory()->create(['is_accepting_orders' => false]);
        $staff = VendorMember::factory()->for($vendor)->create(['role' => VendorMemberRole::Staff, 'verified_at' => now()]);

        $titles = $this->rowTitles($vendor, $staff);

        $this->assertNotContains('📊 Aaj ki sale', $titles);
        $this->assertContains('▶️ Orders chalu karein', $titles);
    }

    public function test_finds_the_request_behind_a_tapped_row_by_id_or_title(): void
    {
        $menu = app(OwnerMenu::class);

        $this->assertSame('Aaj ki sales report do.', $menu->promptFor('owner:sales_today', null));
        $this->assertSame('Aaj ki sales report do.', $menu->promptFor(null, '📊 Aaj ki sale'));
        $this->assertNull($menu->promptFor(null, 'Paneer ka daam 200 karo'));
        $this->assertSame(OwnerMenu::PENDING, $menu->rowFor(null, 'Orders dikhao'));
    }

    public function test_recognises_greetings(): void
    {
        $menu = app(OwnerMenu::class);

        $this->assertTrue($menu->isGreeting('Hi'));
        $this->assertTrue($menu->isGreeting('namaste 🙏'));
        $this->assertFalse($menu->isGreeting('hi paneer ka daam badhao'));
    }
}
