<?php

namespace App\Modules\Ordering\Services;

use App\Modules\Catalog\Models\Product;
use App\Modules\Ordering\Models\Customer;
use App\Modules\Ordering\Models\Order;
use App\Modules\Vendor\Models\Vendor;
use Illuminate\Support\Facades\URL;

/**
 * Links that let a customer open a shop's order page without an account.
 * The public menu is shareable. Signed links expire and stay tied to the
 * WhatsApp number they were sent to.
 */
class StorefrontLink
{
    public const VALID_HOURS = 24;

    public function publicMenu(Vendor $vendor): string
    {
        return route('menu.show', $vendor->shop_code);
    }

    public function publicProduct(Vendor $vendor, Product $product): string
    {
        return route('menu.product', [$vendor->shop_code, $product->id]);
    }

    public function menu(Customer $customer): string
    {
        return URL::temporarySignedRoute('storefront.show', now()->addHours(self::VALID_HOURS), ['customer' => $customer->id]);
    }

    public function placeOrder(Customer $customer): string
    {
        return URL::temporarySignedRoute('storefront.store', now()->addHours(self::VALID_HOURS), ['customer' => $customer->id]);
    }

    public function confirmation(Order $order): string
    {
        return URL::temporarySignedRoute('storefront.confirmation', now()->addHours(self::VALID_HOURS), ['order' => $order->id]);
    }
}
