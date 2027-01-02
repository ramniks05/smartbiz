<?php

use App\Modules\BusinessTemplate\Templates\Boutique\BoutiqueTemplate;
use App\Modules\BusinessTemplate\Templates\CloudKitchen\CloudKitchenTemplate;

return [

    /*
    |--------------------------------------------------------------------------
    | Shop Identity
    |--------------------------------------------------------------------------
    |
    | Every vendor receives a public shop code (e.g. DC1001) that customers use
    | on the shared central WhatsApp number to reach the correct business.
    |
    */

    'shop_code_prefix' => env('SMARTBIZ_SHOP_CODE_PREFIX', 'DC'),

    'currency' => env('SMARTBIZ_CURRENCY', 'INR'),

    'default_timezone' => 'Asia/Kolkata',

    'default_country_code' => env('SMARTBIZ_DEFAULT_COUNTRY_CODE', '91'),

    /*
    |--------------------------------------------------------------------------
    | Seeded Platform Admin
    |--------------------------------------------------------------------------
    |
    | Credentials for the admin account created by the database seeder. The
    | password is required in production; locally it falls back to "password".
    |
    */

    'admin' => [
        'email' => env('SMARTBIZ_ADMIN_EMAIL', 'admin@dcsmartbiz.test'),
        'password' => env('SMARTBIZ_ADMIN_PASSWORD'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Business Templates
    |--------------------------------------------------------------------------
    |
    | Each business category (cloud kitchen, bakery, salon...) is a template
    | class. Adding a new category means adding a class here; the core order,
    | tenant, messaging and AI engine stay unchanged.
    |
    */

    'business_templates' => [
        CloudKitchenTemplate::class,
        BoutiqueTemplate::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | WhatsApp Channels
    |--------------------------------------------------------------------------
    |
    | Vendors without their own WhatsApp Business account share the central
    | Digital Creatorss number and are identified by shop code. Vendors with a
    | dedicated number (onboarded through the existing portal) are identified
    | by the receiving phone number ID.
    |
    */

    'whatsapp' => [
        'central_phone_number_id' => env('WHATSAPP_CENTRAL_PHONE_NUMBER_ID'),
        'central_display_number' => env('WHATSAPP_CENTRAL_DISPLAY_NUMBER'),
        // Approved template that alerts a shop of a new order when it has not written in 24 hours.
        // Body: {{1}} shop name, {{2}} order number, {{3}} customer name, {{4}} total; quick reply button "Orders dikhao".
        'new_order_template' => env('WHATSAPP_NEW_ORDER_TEMPLATE'),
        'new_order_template_language' => env('WHATSAPP_NEW_ORDER_TEMPLATE_LANGUAGE', 'en'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Existing Digital Creatorss Portal
    |--------------------------------------------------------------------------
    |
    | The existing portal owns Meta onboarding, WABA tokens, webhooks and
    | message sending. This application talks to it over its API. The
    | vendor UID and token below belong to the portal account that owns the
    | central number; vendors with a dedicated number carry their own.
    |
    */

    'portal' => [
        'base_url' => env('PORTAL_BASE_URL', 'https://whatsapp.digitalcreatorss.com/api'),
        'vendor_uid' => env('PORTAL_VENDOR_UID'),
        'api_token' => env('PORTAL_API_TOKEN'),
        'webhook_secret' => env('PORTAL_WEBHOOK_SECRET'),
        // The portal forwards to one URL only; deliveries are passed on here unchanged so an existing consumer keeps working.
        'webhook_relay_url' => env('PORTAL_WEBHOOK_RELAY_URL'),
        'connect_timeout' => 5,
        'timeout' => 15,
    ],

];
