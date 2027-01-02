<?php

namespace App\Console\Commands;

use App\Modules\BusinessTemplate\Actions\SyncBusinessTemplates;
use App\Modules\Catalog\Actions\CreateProduct;
use App\Modules\Catalog\Actions\FindOrCreateCategory;
use App\Modules\Catalog\Actions\StoreProductImage;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vendor\Actions\RegisterVendor;
use App\Modules\Vendor\Models\Vendor;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

#[Signature('demo:boutique')]
#[Description('Create or refresh the Meera Boutique demo shop with catalogue, sizes and photos')]
class SeedBoutiqueDemoCommand extends Command
{
    public const BUSINESS_NAME = 'Meera Boutique';

    public function handle(
        SyncBusinessTemplates $syncBusinessTemplates,
        RegisterVendor $registerVendor,
        CreateProduct $createProduct,
        FindOrCreateCategory $findOrCreateCategory,
        StoreProductImage $storeProductImage,
        TenantContext $tenantContext,
    ): int {
        $syncBusinessTemplates->handle();

        $vendor = Vendor::query()->where('business_name', self::BUSINESS_NAME)->first();

        if ($vendor === null) {
            $vendor = $registerVendor->handle([
                'business_name' => self::BUSINESS_NAME,
                'business_type_code' => 'boutique',
                'owner_name' => 'Demo Owner',
                'owner_phone' => '7903152429',
                'city' => 'Pune',
                'address' => 'Shop 4, FC Road',
                'settings' => [
                    'delivery_enabled' => true,
                    'pickup_enabled' => true,
                    'delivery_fee_paise' => 5000,
                    'minimum_order_paise' => 49900,
                    'pickup_instructions' => 'FC Road shop, 11am–8pm',
                ],
            ]);
        }

        $created = 0;

        foreach ($this->catalogue() as $sectionName => $items) {
            $category = $findOrCreateCategory->handle($vendor, $sectionName);

            foreach ($items as $index => $item) {
                $product = $tenantContext->run($vendor, fn (): ?Product => Product::query()
                    ->where('vendor_id', $vendor->id)
                    ->whereRaw('LOWER(name) = ?', [mb_strtolower($item['name'])])
                    ->first());

                if ($product === null) {
                    $product = $createProduct->handle($vendor, [
                        'name' => $item['name'],
                        'price_paise' => $item['price_paise'],
                        'description' => $item['description'],
                        'catalog_category_id' => $category->id,
                        'properties' => $item['properties'],
                        'sort_order' => $index + 1,
                    ]);
                    $created++;
                }

                $this->syncSizes($vendor, $product, $item['sizes'] ?? [], $tenantContext);

                $product = $product->fresh();
                $demoPhoto = $this->demoPhotoBytes($item['name']);

                if ($demoPhoto !== null) {
                    $storeProductImage->handle($product, $demoPhoto);
                } elseif (blank($product->image_path)) {
                    $storeProductImage->handle($product, $this->photoBytes($item['name'], $item['swatch']));
                }
            }
        }

        $this->info(self::BUSINESS_NAME.' is ready.');
        $this->line('Shop code: '.$vendor->shop_code);
        $this->line('Public catalogue: '.route('menu.show', $vendor->shop_code));
        $this->line('New items added: '.$created);

        return self::SUCCESS;
    }

    /**
     * @param  array<string, int>  $sizes
     */
    private function syncSizes(Vendor $vendor, Product $product, array $sizes, TenantContext $tenantContext): void
    {
        if ($sizes === []) {
            return;
        }

        $tenantContext->run($vendor, function () use ($product, $sizes): void {
            $sort = 0;

            foreach ($sizes as $name => $pricePaise) {
                ProductVariant::query()->updateOrCreate(
                    ['product_id' => $product->id, 'name' => $name],
                    [
                        'price_paise' => $pricePaise,
                        'is_default' => $sort === 0,
                        'sort_order' => $sort,
                        'is_active' => true,
                    ],
                );
                $sort++;
            }
        });
    }

    /**
     * @return array<string, list<array{name: string, price_paise: int, description: string, properties: array<string, string>, swatch: array{0: int, 1: int, 2: int}, sizes?: array<string, int>}>>
     */
    private function catalogue(): array
    {
        return [
            'Kurtis' => [
                ['name' => 'Cotton Anarkali Kurti', 'price_paise' => 129900, 'description' => 'Soft cotton, flared hem, daily wear.', 'properties' => ['fabric' => 'Cotton', 'color' => 'Maroon', 'occasion' => 'casual'], 'swatch' => [157, 23, 77], 'sizes' => ['S' => 129900, 'M' => 129900, 'L' => 129900, 'XL' => 139900]],
                ['name' => 'Chikankari Straight Kurti', 'price_paise' => 159900, 'description' => 'Hand-feel embroidery, office and casual.', 'properties' => ['fabric' => 'Cotton', 'color' => 'Ivory', 'occasion' => 'office'], 'swatch' => [245, 240, 230], 'sizes' => ['S' => 159900, 'M' => 159900, 'L' => 159900, 'XL' => 169900]],
                ['name' => 'Festive Silk Kurti', 'price_paise' => 219900, 'description' => 'Light silk blend with gold trim.', 'properties' => ['fabric' => 'Silk blend', 'color' => 'Emerald', 'occasion' => 'festive'], 'swatch' => [6, 95, 70], 'sizes' => ['S' => 219900, 'M' => 219900, 'L' => 219900, 'XL' => 229900]],
            ],
            'Sarees' => [
                ['name' => 'Banarasi Silk Saree', 'price_paise' => 449900, 'description' => 'Traditional zari border, unstitched blouse piece.', 'properties' => ['fabric' => 'Silk', 'color' => 'Red', 'occasion' => 'wedding'], 'swatch' => [153, 27, 27]],
                ['name' => 'Linen Cotton Saree', 'price_paise' => 189900, 'description' => 'Breathable daily saree with contrast blouse.', 'properties' => ['fabric' => 'Linen cotton', 'color' => 'Mustard', 'occasion' => 'casual'], 'swatch' => [180, 120, 20]],
                ['name' => 'Party Georgette Saree', 'price_paise' => 279900, 'description' => 'Flowy georgette with sequin butti.', 'properties' => ['fabric' => 'Georgette', 'color' => 'Navy', 'occasion' => 'party'], 'swatch' => [30, 58, 138]],
            ],
            'Western Wear' => [
                ['name' => 'A-Line Midi Dress', 'price_paise' => 149900, 'description' => 'Easy day dress with pockets.', 'properties' => ['fabric' => 'Rayon', 'color' => 'Black', 'occasion' => 'casual'], 'swatch' => [28, 25, 23], 'sizes' => ['S' => 149900, 'M' => 149900, 'L' => 149900, 'XL' => 159900]],
                ['name' => 'Crop Top and Palazzo Set', 'price_paise' => 169900, 'description' => 'Co-ord set for outings.', 'properties' => ['fabric' => 'Cotton', 'color' => 'Teal', 'occasion' => 'party'], 'swatch' => [15, 118, 110], 'sizes' => ['S' => 169900, 'M' => 169900, 'L' => 169900]],
            ],
            'Accessories' => [
                ['name' => 'Oxidised Jhumka Pair', 'price_paise' => 49900, 'description' => 'Lightweight festive earrings.', 'properties' => ['color' => 'Silver', 'occasion' => 'festive'], 'swatch' => [113, 113, 122]],
                ['name' => 'Embroidered Potli Bag', 'price_paise' => 79900, 'description' => 'Drawstring bag for functions.', 'properties' => ['fabric' => 'Silk', 'color' => 'Gold', 'occasion' => 'wedding'], 'swatch' => [161, 98, 7]],
                ['name' => 'Cotton Dupatta', 'price_paise' => 59900, 'description' => 'Match with kurtis, 2.25 metres.', 'properties' => ['fabric' => 'Cotton', 'color' => 'Peach', 'occasion' => 'casual'], 'swatch' => [251, 146, 160]],
            ],
        ];
    }

    private function demoPhotoBytes(string $name): ?string
    {
        $path = database_path('seeders/boutique-photos/'.Str::slug($name).'.jpg');

        if (! is_file($path)) {
            return null;
        }

        $bytes = file_get_contents($path);

        return $bytes === false || $bytes === '' ? null : $bytes;
    }

    /**
     * @param  array{0: int, 1: int, 2: int}  $swatch
     */
    private function photoBytes(string $name, array $swatch): string
    {
        $image = imagecreatetruecolor(800, 800);
        $background = imagecolorallocate($image, 253, 242, 248);
        $accent = imagecolorallocate($image, $swatch[0], $swatch[1], $swatch[2]);
        $ink = imagecolorallocate($image, 80, 20, 50);
        imagefilledrectangle($image, 0, 0, 800, 800, $background);
        imagefilledellipse($image, 400, 340, 420, 520, $accent);
        imagefilledrectangle($image, 250, 560, 550, 700, $accent);

        $label = mb_substr($name, 0, 28);
        imagestring($image, 5, 40, 740, $label, $ink);

        ob_start();
        imagejpeg($image, null, 86);
        imagedestroy($image);

        return (string) ob_get_clean();
    }
}
