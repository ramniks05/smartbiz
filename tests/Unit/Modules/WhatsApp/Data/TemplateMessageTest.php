<?php

namespace Tests\Unit\Modules\WhatsApp\Data;

use App\Modules\WhatsApp\Data\TemplateMessage;
use App\Modules\WhatsApp\Enums\MediaType;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class TemplateMessageTest extends TestCase
{
    public function test_builds_document_header_location_and_copy_code_payload(): void
    {
        $template = new TemplateMessage(
            name: 'invoice',
            language: 'hi',
            headerField: '{full_name}',
            headerMediaType: MediaType::Document,
            headerMediaUrl: 'https://cdn.test/invoice.pdf',
            headerDocumentName: 'Invoice 102',
            copyCode: 'SAVE10',
            location: ['latitude' => '18.52', 'longitude' => '73.85', 'name' => 'Tasty Box', 'address' => 'Pune'],
        );

        $this->assertSame([
            'template_name' => 'invoice',
            'template_language' => 'hi',
            'header_field_1' => '{full_name}',
            'header_document' => 'https://cdn.test/invoice.pdf',
            'header_document_name' => 'Invoice 102',
            'copy_code' => 'SAVE10',
            'location_latitude' => '18.52',
            'location_longitude' => '73.85',
            'location_name' => 'Tasty Box',
            'location_address' => 'Pune',
        ], $template->toPayload());
    }

    public function test_rejects_header_media_type_without_url(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new TemplateMessage(name: 'order_ready', headerMediaType: MediaType::Image);
    }

    public function test_rejects_audio_as_template_header(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new TemplateMessage(name: 'order_ready', headerMediaType: MediaType::Audio, headerMediaUrl: 'https://cdn.test/a.mp3');
    }
}
