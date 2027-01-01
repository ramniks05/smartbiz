<?php

namespace App\Http\Requests;

use App\Modules\Shared\Support\PhoneNumber;
use Closure;
use InvalidArgumentException;

class PlacePublicOrderRequest extends PlaceOrderRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'phone_number' => ['required', 'string', 'max:20', $this->whatsAppNumber(...)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'phone_number.required' => 'Please enter your WhatsApp number.',
        ];
    }

    public function phoneNumber(): string
    {
        return PhoneNumber::normalize($this->validated('phone_number'));
    }

    private function whatsAppNumber(string $attribute, mixed $value, Closure $fail): void
    {
        try {
            PhoneNumber::normalize((string) $value);
        } catch (InvalidArgumentException) {
            $fail('Please enter a valid WhatsApp number.');
        }
    }
}
