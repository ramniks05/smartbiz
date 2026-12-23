<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\BusinessTemplate\Actions\SyncBusinessTemplates;
use App\Modules\Catalog\Actions\CreateProduct;
use App\Modules\Identity\Enums\PlatformRole;
use App\Modules\Vendor\Actions\RegisterVendor;
use Illuminate\Database\Seeder;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database with a platform admin and a demo cloud kitchen.
     */
    public function run(SyncBusinessTemplates $syncBusinessTemplates, RegisterVendor $registerVendor, CreateProduct $createProduct): void
    {
        $syncBusinessTemplates->handle();

        $adminPassword = config('smartbiz.admin.password');

        if (blank($adminPassword)) {
            throw_if(app()->isProduction(), RuntimeException::class, 'Set SMARTBIZ_ADMIN_PASSWORD in .env before seeding production.');

            $adminPassword = 'password';
        }

        User::query()->forceCreate([
            'name' => 'Platform Admin',
            'email' => config('smartbiz.admin.email'),
            'email_verified_at' => now(),
            'password' => $adminPassword,
            'platform_role' => PlatformRole::SuperAdmin,
        ]);

        $vendor = $registerVendor->handle([
            'business_name' => 'Tasty Box Cloud Kitchen',
            'business_type_code' => 'cloud_kitchen',
            'owner_name' => 'Demo Owner',
            'owner_phone' => '7903152429',
            'city' => 'Pune',
            'settings' => ['delivery_enabled' => true, 'delivery_fee_paise' => 3000],
        ]);

        $dishes = [
            ['name' => 'Veg Thali', 'price_paise' => 10000, 'properties' => ['food_preference' => 'veg', 'serves' => 1]],
            ['name' => 'Rajma Chawal', 'price_paise' => 8000, 'properties' => ['food_preference' => 'veg', 'spice_level' => 'medium']],
            ['name' => 'Paneer Thali', 'price_paise' => 13000, 'properties' => ['food_preference' => 'veg']],
            ['name' => 'Egg Curry Rice', 'price_paise' => 11000, 'properties' => ['food_preference' => 'egg', 'spice_level' => 'hot']],
        ];

        foreach ($dishes as $dish) {
            $createProduct->handle($vendor, $dish);
        }
    }
}
