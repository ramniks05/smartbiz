<?php

namespace Tests\Unit\Modules\Shared\Support;

use App\Modules\Shared\Support\PhoneNumber;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PhoneNumberTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function equivalentNumbers(): array
    {
        return [
            'ten digit local' => ['9876543210', '919876543210'],
            'spaces and dashes' => ['98765-43210 ', '919876543210'],
            'leading trunk zero' => ['09876543210', '919876543210'],
            'plus country code' => ['+91 98765 43210', '919876543210'],
            'double zero prefix' => ['0091 9876543210', '919876543210'],
            'whatsapp sender id' => ['919876543210', '919876543210'],
            'other country' => ['+44 7911 123456', '447911123456'],
        ];
    }

    #[DataProvider('equivalentNumbers')]
    public function test_normalizes_to_digits_only_international_format(string $rawNumber, string $expected): void
    {
        $this->assertSame($expected, PhoneNumber::normalize($rawNumber, '91'));
    }

    public function test_rejects_a_number_that_is_too_short(): void
    {
        $this->expectException(InvalidArgumentException::class);

        PhoneNumber::normalize('12345', '91');
    }
}
