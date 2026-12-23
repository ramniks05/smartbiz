<?php

namespace Tests\Unit\Modules\WhatsApp\Data;

use App\Modules\WhatsApp\Data\InteractiveMessage;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class InteractiveMessageTest extends TestCase
{
    public function test_builds_a_list_menu_with_row_ids_returned_in_replies(): void
    {
        $message = InteractiveMessage::list('Choose a dish', 'View menu', [
            'Lunch' => [
                ['id' => 'product:12', 'title' => 'Rajma Chawal', 'description' => '₹80 · Veg'],
                ['id' => 'product:13', 'title' => 'Veg Thali'],
            ],
        ], footer: 'Tasty Box');

        $this->assertSame([
            'interactive_type' => 'list',
            'body_text' => 'Choose a dish',
            'list_data' => [
                'button_text' => 'View menu',
                'sections' => [
                    'section_1' => [
                        'title' => 'Lunch',
                        'id' => 'section_1',
                        'rows' => [
                            'row_1' => ['id' => 'product:12', 'row_id' => 'product:12', 'title' => 'Rajma Chawal', 'description' => '₹80 · Veg'],
                            'row_2' => ['id' => 'product:13', 'row_id' => 'product:13', 'title' => 'Veg Thali', 'description' => ''],
                        ],
                    ],
                ],
            ],
            'footer_text' => 'Tasty Box',
        ], $message->toPayload());
    }

    public function test_builds_a_link_button(): void
    {
        $payload = InteractiveMessage::link('Pay for order 102', 'Pay now', 'https://pay.test/102')->toPayload();

        $this->assertSame(['display_text' => 'Pay now', 'url' => 'https://pay.test/102'], $payload['cta_url']);
        $this->assertSame('cta_url', $payload['interactive_type']);
    }

    public function test_rejects_more_than_three_buttons(): void
    {
        $this->expectException(InvalidArgumentException::class);

        InteractiveMessage::buttons('Pick one', ['A', 'B', 'C', 'D']);
    }

    public function test_rejects_a_button_title_longer_than_whatsapp_allows(): void
    {
        $this->expectException(InvalidArgumentException::class);

        InteractiveMessage::buttons('Pick one', ['This title is far too long']);
    }

    public function test_rejects_more_than_ten_list_rows(): void
    {
        $rows = array_map(fn (int $number): array => ['id' => "p{$number}", 'title' => "Dish {$number}"], range(1, 11));

        $this->expectException(InvalidArgumentException::class);

        InteractiveMessage::list('Choose', 'Menu', ['All' => $rows]);
    }
}
