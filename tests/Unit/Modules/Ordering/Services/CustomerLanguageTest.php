<?php

namespace Tests\Unit\Modules\Ordering\Services;

use App\Modules\Ordering\Services\CustomerLanguage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CustomerLanguageTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string|null}>
     */
    public static function messages(): array
    {
        return [
            'english greeting' => ['Hello', CustomerLanguage::English],
            'english request' => ['Hi, I want to see the catalogue', CustomerLanguage::English],
            'hinglish request' => ['Menu dikhao', CustomerLanguage::Hindi],
            'devanagari' => ['मेनू भेजो', CustomerLanguage::Hindi],
            'shop code only' => ['DC1002', null],
            'plain menu stays unknown' => ['menu', null],
            'order status button stays unknown' => ['📦 Order status', null],
        ];
    }

    #[DataProvider('messages')]
    public function test_detects_english_or_hindi_from_the_customer_message(string $text, ?string $language): void
    {
        $this->assertSame($language, (new CustomerLanguage)->detect($text));
    }
}
