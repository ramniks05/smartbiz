<?php

namespace App\Modules\BusinessTemplate\Templates\CloudKitchen;

use App\Modules\BusinessTemplate\Contracts\BusinessTemplate;
use App\Modules\BusinessTemplate\Data\TemplateField;
use App\Modules\BusinessTemplate\Enums\FieldType;

class CloudKitchenTemplate implements BusinessTemplate
{
    public const CODE = 'cloud_kitchen';

    public function code(): string
    {
        return self::CODE;
    }

    public function name(): string
    {
        return 'Cloud Kitchen';
    }

    public function version(): int
    {
        return 1;
    }

    public function terminology(): array
    {
        return [
            'catalog' => 'Menu',
            'category' => 'Menu Section',
            'product' => 'Dish',
            'products' => 'Dishes',
        ];
    }

    public function productFields(): array
    {
        return [
            new TemplateField('food_preference', 'Food Preference', FieldType::Select, required: true, options: ['veg', 'non_veg', 'egg', 'vegan']),
            new TemplateField('spice_level', 'Spice Level', FieldType::Select, options: ['mild', 'medium', 'hot']),
            new TemplateField('preparation_minutes', 'Preparation Time (minutes)', FieldType::Integer, min: 1, max: 600),
            new TemplateField('serves', 'Serves (persons)', FieldType::Integer, min: 1, max: 50),
            new TemplateField('allergens', 'Allergen Notes', FieldType::Text),
        ];
    }

    public function vendorSettingFields(): array
    {
        return [
            new TemplateField('order_acceptance_mode', 'Order Acceptance', FieldType::Select, required: true, options: ['manual', 'auto'], default: 'manual'),
            new TemplateField('default_preparation_minutes', 'Default Preparation Time (minutes)', FieldType::Integer, default: 30, min: 1, max: 600),
            new TemplateField('order_cutoff_time', 'Daily Order Cut-off Time', FieldType::Time),
            new TemplateField('max_daily_orders', 'Maximum Orders per Day', FieldType::Integer, min: 1),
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
            'set_kitchen_hours',
            'pause_or_resume_orders',
        ];
    }
}
