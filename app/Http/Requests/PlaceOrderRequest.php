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

        foreach ($this->validated('items') as $productId => $item) {
            if (filter_var($item['selected'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $quantities[(int) $productId] = max(1, (int) ($item['quantity'] ?? 1));
            }
        }

        return $quantities;
    }
}
