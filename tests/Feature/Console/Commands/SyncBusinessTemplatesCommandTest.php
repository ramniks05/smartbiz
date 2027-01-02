<?php

namespace Tests\Feature\Console\Commands;

use App\Modules\BusinessTemplate\Models\BusinessTemplateVersion;
use App\Modules\BusinessTemplate\Models\BusinessType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SyncBusinessTemplatesCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_registers_the_cloud_kitchen_type_with_a_version_snapshot(): void
    {
        $this->artisan('business-templates:sync')->assertSuccessful();

        $businessType = BusinessType::where('code', 'cloud_kitchen')->sole();
        $snapshot = $businessType->templateVersions()->sole();

        $this->assertSame(1, $businessType->current_version);
        $this->assertSame('Menu', $snapshot->configuration['terminology']['catalog']);
        $this->assertContains('food_preference', array_column($snapshot->configuration['product_fields'], 'key'));

        $boutique = BusinessType::where('code', 'boutique')->sole();
        $this->assertSame('Catalogue', $boutique->templateVersions()->sole()->configuration['terminology']['catalog']);
    }

    public function test_running_twice_does_not_duplicate_versions(): void
    {
        $this->artisan('business-templates:sync')->assertSuccessful();
        $this->artisan('business-templates:sync')->assertSuccessful();

        $this->assertSame(2, BusinessType::count());
        $this->assertSame(2, BusinessTemplateVersion::count());
    }
}
