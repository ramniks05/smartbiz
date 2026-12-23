<?php

namespace Tests\Feature\Modules\Tenancy;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Tenancy\TenantViolationException;
use App\Modules\Vendor\Models\Vendor;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BelongsToVendorTest extends TestCase
{
    use RefreshDatabase;

    private TenantContext $tenantContext;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantContext = app(TenantContext::class);
    }

    protected function tearDown(): void
    {
        $this->tenantContext->forget();

        parent::tearDown();
    }

    public function test_queries_only_return_records_of_the_active_vendor(): void
    {
        [$vendorA, $vendorB] = Vendor::factory()->count(2)->create();
        $productOfA = Product::factory()->for($vendorA)->create();
        $productOfB = Product::factory()->for($vendorB)->create();

        $this->tenantContext->set($vendorA);

        $this->assertEquals([$productOfA->id], Product::pluck('id')->all());
        $this->assertNull(Product::find($productOfB->id));
    }

    public function test_queries_are_not_filtered_without_an_active_tenant(): void
    {
        Product::factory()->count(2)->create();

        $this->assertSame(2, Product::count());
    }

    public function test_creating_assigns_the_active_vendor(): void
    {
        $vendor = Vendor::factory()->create();

        $product = $this->tenantContext->run($vendor, fn () => Product::factory()->create(['vendor_id' => null]));

        $this->assertSame($vendor->id, $product->vendor_id);
    }

    public function test_creating_for_another_vendor_inside_a_tenant_throws(): void
    {
        [$vendorA, $vendorB] = Vendor::factory()->count(2)->create();
        $this->tenantContext->set($vendorA);

        $this->expectException(TenantViolationException::class);

        Product::factory()->for($vendorB)->create();
    }

    public function test_creating_without_vendor_or_tenant_throws(): void
    {
        $this->expectException(TenantViolationException::class);

        Product::factory()->create(['vendor_id' => null]);
    }

    public function test_changing_the_vendor_of_an_existing_record_throws(): void
    {
        $product = Product::factory()->create();
        $otherVendor = Vendor::factory()->create();

        $this->expectException(TenantViolationException::class);

        $product->update(['vendor_id' => $otherVendor->id]);
    }

    public function test_run_restores_the_previous_tenant(): void
    {
        [$vendorA, $vendorB] = Vendor::factory()->count(2)->create();
        $this->tenantContext->set($vendorA);

        $insideVendorId = $this->tenantContext->run($vendorB, fn () => $this->tenantContext->id());

        $this->assertSame($vendorB->id, $insideVendorId);
        $this->assertSame($vendorA->id, $this->tenantContext->id());
    }

    public function test_database_rejects_a_variant_linked_to_another_vendors_product(): void
    {
        [$vendorA, $vendorB] = Vendor::factory()->count(2)->create();
        $productOfB = Product::factory()->for($vendorB)->create();

        $this->expectException(QueryException::class);

        ProductVariant::create([
            'vendor_id' => $vendorA->id,
            'product_id' => $productOfB->id,
            'name' => 'Large',
            'price_paise' => 15000,
        ]);
    }
}
