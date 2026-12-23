<?php

namespace App\Modules\Ordering\Services;

use App\Modules\Ordering\Models\Customer;
use App\Modules\Ordering\Models\Order;
use Illuminate\Support\Facades\URL;

/**
 * Signed links that let a customer open their shop's order page without an
 * account. The signature ties the page to the WhatsApp number the link was
 * sent to, so orders are always placed for that number.
 */
class StorefrontLink
{
    public const VALID_HOURS = 24;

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
