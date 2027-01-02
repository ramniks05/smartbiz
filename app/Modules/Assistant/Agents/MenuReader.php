<?php

namespace App\Modules\Assistant\Agents;

use App\Modules\BusinessTemplate\BusinessTemplateRegistry;
use App\Modules\BusinessTemplate\Data\TemplateField;
use App\Modules\BusinessTemplate\Enums\FieldType;
use App\Modules\Vendor\Models\Vendor;
use App\Modules\Vendor\Services\ShopCopy;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Attributes\Timeout;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Promptable;
use Stringable;

/**
 * Reads a photo or PDF of a printed menu into sections and dishes, with the
 * details the shop's template requires (e.g. veg or non-veg).
 */
#[Timeout(90)]
class MenuReader implements Agent, HasStructuredOutput
{
    use Promptable;

    public function __construct(public Vendor $vendor) {}

    public function instructions(): Stringable|string
    {
        $copy = app(ShopCopy::class)->forVendor($this->vendor);

        if ($copy['is_kitchen']) {
            return <<<'PROMPT'
            You read photos of restaurant and cloud kitchen menus from India and return every dish exactly as printed.

            Rules:
            - Set is_menu to false if the image is not a menu with dish names and prices; then return no sections.
            - Keep the menu's own section headings and order, written in Title Case without stray apostrophes (e.g. "BREAKFAST" becomes "Breakfast", "PARATHA'S" becomes "Parathas"). If there are no headings, use one section named "Menu".
            - Copy dish names as printed, in normal Title Case. Fix only obvious spelling mistakes.
            - price_rupees is the selling price as a number. Skip a dish that has no price.
            - A dish with several prices for sizes or quantities (Half / Full, 2 pcs / 4 pcs, 250 ml / 500 ml) becomes one dish per price, with the size in brackets, e.g. "Egg Curry (2 Pcs)".
            - A dish offering a choice at one price ("Aloo Methi / Jeera / Matar") stays one dish; mention the choice in its description.
            - description: only what the menu prints for the dish (e.g. "Dal + Sabzi + 4 Roti + Rice"); otherwise leave it empty.
            - food_preference: use the menu's veg / non-veg marks when present; otherwise egg for egg dishes, non_veg for chicken, mutton, fish or meat, and veg for everything else.
            - Ignore phone numbers, addresses, delivery charges, minimum order amounts, offers and timings.
            - Never invent dishes or prices.
            PROMPT;
        }

        return <<<PROMPT
        You read photos of boutique and clothing catalogues from India and return every item exactly as printed.

        Rules:
        - Set is_menu to false if the image is not a catalogue with item names and prices; then return no sections.
        - Keep the catalogue's own collection headings and order, written in Title Case. If there are no headings, use one section named "{$copy['catalog']}".
        - Copy item names as printed, in normal Title Case. Fix only obvious spelling mistakes.
        - price_rupees is the selling price as a number. Skip an item that has no price.
        - An item with several prices for sizes becomes one item per price, with the size in brackets, e.g. "Cotton Kurti (M)".
        - description: only what the catalogue prints for the item; otherwise leave it empty.
        - fabric, color and occasion: fill only when printed; otherwise leave empty.
        - Ignore phone numbers, addresses, delivery charges, minimum order amounts, offers and timings.
        - Never invent items or prices.
        PROMPT;
    }

    public function schema(JsonSchema $schema): array
    {
        $itemFields = [
            'name' => $schema->string()->description('Dish name as printed')->required(),
            'price_rupees' => $schema->number()->description('Selling price in Indian rupees')->required(),
            'description' => $schema->string()->description('Details printed for the dish, or an empty string'),
        ];

        foreach ($this->requiredFields() as $field) {
            $itemFields[$field->key] = match ($field->type) {
                FieldType::Select => $schema->string()->enum($field->options),
                FieldType::Integer, FieldType::Money => $schema->integer(),
                FieldType::Boolean => $schema->boolean(),
                FieldType::Text, FieldType::Time => $schema->string(),
            };
            $itemFields[$field->key]->description($field->label)->required();
        }

        return [
            'is_menu' => $schema->boolean()->description('Whether the image is a menu with dishes and prices')->required(),
            'sections' => $schema->array()->items($schema->object([
                'section' => $schema->string()->description('Section heading as printed')->required(),
                'items' => $schema->array()->items($schema->object($itemFields))->required(),
            ]))->required(),
        ];
    }

    /**
     * @return list<TemplateField>
     */
    public function requiredFields(): array
    {
        return array_values(array_filter(
            app(BusinessTemplateRegistry::class)->forVendor($this->vendor)->productFields(),
            fn (TemplateField $field): bool => $field->required,
        ));
    }
}
