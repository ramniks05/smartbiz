<?php

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Models\Product;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Saves a dish photo on the public disk and points the product at it.
 * The previous photo is removed so a shop can replace a dish image.
 */
class StoreProductImage
{
    private const MAX_BYTES = 5 * 1024 * 1024;

    /**
     * @var array<string, string>
     */
    private const EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public function handle(Product $product, string $bytes): string
    {
        if ($bytes === '' || strlen($bytes) > self::MAX_BYTES) {
            throw new InvalidArgumentException('The photo is empty or larger than 5 MB.');
        }

        $mimeType = $this->mimeType($bytes);

        if ($mimeType === null) {
            throw new InvalidArgumentException('Send a JPG, PNG or WebP photo of the dish.');
        }

        $path = 'products/'.$product->vendor_id.'/'.$product->id.'-'.Str::lower(Str::random(8)).'.'.self::EXTENSIONS[$mimeType];

        Storage::disk('public')->put($path, $bytes);

        $previousPath = $product->image_path;
        $product->update(['image_path' => $path]);

        if (filled($previousPath) && $previousPath !== $path) {
            Storage::disk('public')->delete($previousPath);
        }

        return $path;
    }

    private function mimeType(string $bytes): ?string
    {
        $info = @getimagesizefromstring($bytes);

        if ($info === false) {
            return null;
        }

        $mimeType = $info['mime'] ?? null;

        return isset(self::EXTENSIONS[$mimeType]) ? $mimeType : null;
    }
}
