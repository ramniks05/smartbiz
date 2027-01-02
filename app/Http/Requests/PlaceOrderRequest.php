<?php

namespace App\Http\Requests;

use App\Modules\Ordering\Enums\Fulfilment;
use App\Modules\Ordering\Services\ShopOrderSettings;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PlaceOrderRequest extends FormRequest
{
    /**
     * The signed URL already proves the customer; there is no login.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'customer_name' => ['required', 'string', 'max:100'],
            'fulfilment' => ['required', Rule::enum(Fulfilment::class)],
            'delivery_address' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array'],
            'items.*.selected' => ['nullable', 'boolean'],
            'items.*.quantity' => ['nullable', 'integer', 'min:0', 'max:'.ShopOrderSettings::MAX_QUANTITY_PER_ITEM],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.variant_id' => ['nullable', 'integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.required' => 'Please select at least one item.',
            'customer_name.required' => 'Please enter your name.',
        ];
    }

    /**
     * Quantities of the ticked items, keyed by product ID.
     *
     * @return array<int, int>
     */
    public function selectedQuantities(): array
    {
        $quantities = [];

        foreach ($this->selectedLines() as $line) {
            $quantities[$line['product_id']] = ($quantities[$line['product_id']] ?? 0) + $line['quantity'];
        }

        return $quantities;
    }

    /**
     * Ticked catalogue lines, including a size when the item has variants.
     *
     * @return list<array{product_id: int, variant_id: ?int, quantity: int}>
     */
    public function selectedLines(): array
    {
        $lines = [];

        foreach ($this->validated('items') as $key => $item) {
            if (! filter_var($item['selected'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                continue;
            }

            $productId = (int) ($item['product_id'] ?? (is_numeric($key) ? $key : 0));

            if ($productId < 1) {
                continue;
            }

            $lines[] = [
                'product_id' => $productId,
                'variant_id' => filled($item['variant_id'] ?? null) ? (int) $item['variant_id'] : null,
                'quantity' => max(1, (int) ($item['quantity'] ?? 1)),
            ];
        }

        return $lines;
    }
}
