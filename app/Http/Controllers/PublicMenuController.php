<?php

namespace App\Http\Controllers;

use App\Http\Requests\PlacePublicOrderRequest;
use App\Modules\Catalog\Enums\ProductStatus;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Services\ProductShare;
use App\Modules\Ordering\Actions\PlaceOrder;
use App\Modules\Ordering\Enums\Fulfilment;
use App\Modules\Ordering\Models\Customer;
use App\Modules\Ordering\Services\ShopOrderSettings;
use App\Modules\Ordering\Services\StorefrontLink;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vendor\Models\Vendor;
use App\Modules\Vendor\Services\ShopCopy;
use App\Modules\Vendor\Services\ShopProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * A shareable menu page. Anyone with the shop link can browse and order;
 * the WhatsApp number on the form becomes the customer for that order.
 */
class PublicMenuController extends Controller
{
    public function __construct(private TenantContext $tenantContext) {}

    public function show(string $shopCode, ShopCopy $shopCopy, ShopProfile $shopProfile, ProductShare $productShare): View
    {
        $vendor = $this->shop($shopCode);
        $settings = new ShopOrderSettings($vendor);

        $products = $this->tenantContext->run($vendor, fn () => Product::query()
            ->with(['category:id,name', 'variants' => fn ($query) => $query->where('is_active', true)->orderBy('sort_order')->orderBy('id')])
            ->where('status', ProductStatus::Active)
            ->inMenuOrder()
            ->get());

        return view('storefront.show', [
            'vendor' => $vendor,
            'customer' => null,
            'products' => $products,
            'repeatQuantities' => [],
            'fulfilmentOptions' => $settings->fulfilmentOptions(),
            'deliveryFeePaise' => $settings->deliveryFeePaise(),
            'minimumOrderPaise' => $settings->minimumOrderPaise(),
            'pickupInstructions' => $settings->pickupInstructions(),
            'placeOrderUrl' => route('menu.store', $vendor->shop_code),
            'askForPhone' => true,
            'copy' => $shopCopy->forVendor($vendor),
            'facebookUrl' => $shopProfile->facebookUrl($vendor),
            'instagramUrl' => $shopProfile->instagramUrl($vendor),
            'productShare' => $productShare,
        ]);
    }

    public function showProduct(string $shopCode, int $product, ShopCopy $shopCopy, ShopProfile $shopProfile, ProductShare $productShare): View
    {
        $vendor = $this->shop($shopCode);
        $item = $this->tenantContext->run($vendor, fn (): Product => Product::query()
            ->with(['category:id,name', 'variants' => fn ($query) => $query->where('is_active', true)->orderBy('sort_order')->orderBy('id')])
            ->where('status', ProductStatus::Active)
            ->findOrFail($product));

        return view('storefront.product', [
            'vendor' => $vendor,
            'product' => $item,
            'copy' => $shopCopy->forVendor($vendor),
            'facebookUrl' => $shopProfile->facebookUrl($vendor),
            'instagramUrl' => $shopProfile->instagramUrl($vendor),
            'shareUrl' => $productShare->url($vendor, $item),
            'shareText' => $productShare->text($vendor, $item),
            'catalogueUrl' => route('menu.show', $vendor->shop_code),
        ]);
    }

    public function store(PlacePublicOrderRequest $request, string $shopCode, PlaceOrder $placeOrder, StorefrontLink $storefrontLink): RedirectResponse
    {
        $vendor = $this->shop($shopCode);

        $customer = $this->tenantContext->run($vendor, fn (): Customer => Customer::query()->firstOrCreate(
            ['phone_number' => $request->phoneNumber()],
            ['name' => $request->validated('customer_name')],
        ));

        $order = $placeOrder->handle($customer, [
            'lines' => $request->selectedLines(),
            'fulfilment' => Fulfilment::from($request->validated('fulfilment')),
            'customer_name' => $request->validated('customer_name'),
            'delivery_address' => $request->validated('delivery_address'),
            'notes' => $request->validated('notes'),
        ]);

        return redirect()->to($storefrontLink->confirmation($order));
    }

    private function shop(string $shopCode): Vendor
    {
        return Vendor::query()
            ->with('businessType')
            ->active()
            ->where('shop_code', mb_strtoupper($shopCode))
            ->firstOrFail();
    }
}
