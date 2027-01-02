<?php

namespace App\Modules\BusinessTemplate\Templates\Boutique;

use App\Modules\BusinessTemplate\Contracts\BusinessTemplate;
use App\Modules\BusinessTemplate\Data\TemplateField;
use App\Modules\BusinessTemplate\Enums\FieldType;

class BoutiqueTemplate implements BusinessTemplate
{
    public const CODE = 'boutique';

    public function code(): string
    {
        return self::CODE;
    }

    public function name(): string
    {
        return 'Boutique';
    }

    public function version(): int
    {
        return 1;
    }

    public function terminology(): array
    {
        return [
            'catalog' => 'Catalogue',
            'category' => 'Collection',
            'product' => 'Item',
            'products' => 'Items',
        ];
    }

    public function productFields(): array
    {
        return [
            new TemplateField('kind', 'Kind', FieldType::Select, options: ['product', 'service'], default: 'product'),
            new TemplateField('fabric', 'Fabric', FieldType::Text, max: 100),
            new TemplateField('color', 'Colour', FieldType::Text, max: 50),
            new TemplateField('occasion', 'Occasion', FieldType::Select, options: ['casual', 'festive', 'wedding', 'party', 'office']),
            new TemplateField('care_notes', 'Care Notes', FieldType::Text),
        ];
    }

    public function vendorSettingFields(): array
    {
        return [
            new TemplateField('order_acceptance_mode', 'Order Acceptance', FieldType::Select, required: true, options: ['manual', 'auto'], default: 'manual'),
            new TemplateField('minimum_order_paise', 'Minimum Order Amount (paise)', FieldType::Money),
            new TemplateField('delivery_fee_paise', 'Delivery Fee (paise)', FieldType::Money),
            new TemplateField('delivery_radius_km', 'Delivery Radius (km)', FieldType::Integer, min: 1, max: 100),
            new TemplateField('pickup_enabled', 'Pickup Available', FieldType::Boolean, default: true),
            new TemplateField('delivery_enabled', 'Delivery Available', FieldType::Boolean, default: false),
            new TemplateField('pickup_instructions', 'Pickup Instructions', FieldType::Text, max: 500),
        ];
    }

    public function aiTools(): array
    {
        return [
            'get_shop_profile',
            'get_live_menu',
            'search_menu_items',
            'create_menu_draft',
            'publish_menu',
            'update_item_price',
            'set_item_availability',
            'get_orders',
            'get_order_details',
            'create_order',
            'accept_or_reject_order',
            'update_order_status',
            'assign_delivery',
            'get_sales_summary',
            'get_pending_payments',
            'create_payment_link',
            'get_customer_history',
            'send_customer_notification',
            'pause_or_resume_orders',
        ];
    }
}
