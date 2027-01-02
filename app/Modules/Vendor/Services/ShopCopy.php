<?php

namespace App\Modules\Vendor\Services;

use App\Modules\BusinessTemplate\BusinessTemplateRegistry;
use App\Modules\BusinessTemplate\Templates\Boutique\BoutiqueTemplate;
use App\Modules\Vendor\Models\Vendor;

/**
 * Customer- and owner-facing words for a shop, taken from its business template.
 */
class ShopCopy
{
    public function __construct(private BusinessTemplateRegistry $registry) {}

    /**
     * @return array{
     *     kind: string,
     *     catalog: string,
     *     catalog_lower: string,
     *     category: string,
     *     product: string,
     *     products: string,
     *     emoji: string,
     *     placeholder: string,
     *     order_button: string,
     *     notes_example: string,
     *     add_example: string,
     *     photo_example: string,
     *     theme: string,
     *     is_kitchen: bool
     * }
     */
    public function forVendor(Vendor $vendor): array
    {
        $vendor->loadMissing('businessType');
        $template = $this->registry->forVendor($vendor);
        $terms = $template->terminology();
        $isBoutique = $template->code() === BoutiqueTemplate::CODE;

        return [
            'kind' => $template->name(),
            'catalog' => $terms['catalog'],
            'catalog_lower' => mb_strtolower($terms['catalog']),
            'category' => $terms['category'],
            'product' => $terms['product'],
            'products' => $terms['products'],
            'emoji' => $isBoutique ? '👗' : '🍽️',
            'placeholder' => $isBoutique ? '👗' : '🍽️',
            'order_button' => $terms['catalog'].' & Order',
            'notes_example' => $isBoutique ? 'Jaise: size M, maroon colour' : 'Jaise: kam teekha',
            'add_example' => $isBoutique ? 'Cotton Kurti 799 rupaye add karo' : 'Paneer Tikka 180 rupaye veg add karo',
            'photo_example' => $isBoutique ? 'Cotton Kurti ki photo' : 'Paneer Tikka ki photo',
            'theme' => $isBoutique ? 'boutique' : 'kitchen',
            'is_kitchen' => ! $isBoutique,
        ];
    }
}
