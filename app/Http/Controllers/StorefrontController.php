<?php

namespace App\Http\Controllers;

use App\Http\Requests\PlaceOrderRequest;
use App\Modules\Catalog\Enums\ProductStatus;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Services\ProductShare;
use App\Modules\Ordering\Actions\PlaceOrder;
use App\Modules\Ordering\Enums\Fulfilment;
use App\Modules\Ordering\Enums\OrderStatus;
use App\Modules\Ordering\Models\Customer;
use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Models\OrderItem;
use App\Modules\Ordering\Services\ShopOrderSettings;
use App\Modules\Ordering\Services\StorefrontLink;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vendor\Services\ShopCopy;
use App\Modules\Vendor\Services\ShopProfile;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * The order page a customer opens from the shop's WhatsApp link.
 */
class StorefrontController extends Controller
{
    public function __construct(private TenantContext $tenantContext) {}

    public function show(Customer $customer, StorefrontLink $storefrontLink, ShopCopy $shopCopy, ShopProfile $shopProfile, ProductShare $productShare): View
    {
        $vendor = $customer->vendor;
        $vendor->loadMissing('businessType');

        $products = $this->tenantContext->run($vendor, fn () => Product::query()
            ->with(['category:id,name', 'variants' => fn ($query) => $query->where('is_active', true)->orderBy('sort_order')->orderBy('id')])
            ->where('status', ProductStatus::Active)
            ->inMenuOrder()
            ->get());

        $settings = new ShopOrderSettings($vendor);

        return view('storefront.show', [
            'vendor' => $vendor,
            'customer' => $customer,
            'products' => $products,
            'repeatQuantities' => $this->repeatQuantities($customer, $products),
            'fulfilmentOptions' => $settings->fulfilmentOptions(),
            'deliveryFeePaise' => $settings->deliveryFeePaise(),
            'minimumOrderPaise' => $settings->minimumOrderPaise(),
            'pickupInstructions' => $settings->pickupInstructions(),
            'placeOrderUrl' => $storefrontLink->placeOrder($customer),
            'askForPhone' => false,
            'copy' => $shopCopy->forVendor($vendor),
            'facebookUrl' => $shopProfile->facebookUrl($vendor),
            'instagramUrl' => $shopProfile->instagramUrl($vendor),
            'productShare' => $productShare,
        ]);
    }

    public function store(PlaceOrderRequest $request, Customer $customer, PlaceOrder $placeOrder, StorefrontLink $storefrontLink): RedirectResponse
    {
        $order = $placeOrder->handle($customer, [
            'lines' => $request->selectedLines(),
            'fulfilment' => Fulfilment::from($request->validated('fulfilment')),
            'customer_name' => $request->validated('customer_name'),
            'delivery_address' => $request->validated('delivery_address'),
            'notes' => $request->validated('notes'),
        ]);

        return redirect()->to($storefrontLink->confirmation($order));
    }

    public function confirmation(Order $order): View
    {
        return view('storefront.confirmation', [
            'order' => $order->load('items'),
            'vendor' => $order->vendor,
        ]);
    }

    /**
     * Quantities of the customer's last order for dishes still on the menu,
     * so it can be picked again with one tap.
     *
     * @param  Collection<int, Product>  $products
     * @return array<int, int> product ID => quantity
     */
    private function repeatQuantities(Customer $customer, Collection $products): array
    {
        $lastOrder = $this->tenantContext->run($customer->vendor, fn () => Order::query()
            ->with('items')
            ->where('customer_id', $customer->id)
            ->whereNotIn('status', OrderStatus::unsold())
            ->latest('placed_at')
            ->first());

        if ($lastOrder === null) {
            return [];
        }

        $menuProductIds = $products->modelKeys();

        return $lastOrder->items
            ->filter(fn (OrderItem $item): bool => in_array((int) $item->product_id, $menuProductIds, true))
            ->mapWithKeys(fn (OrderItem $item): array => [(int) $item->product_id => min($item->quantity, ShopOrderSettings::MAX_QUANTITY_PER_ITEM)])
            ->all();
    }
}
