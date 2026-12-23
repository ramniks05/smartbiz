<?php

namespace Tests\Feature\Modules\WhatsApp\Portal;

use App\Modules\WhatsApp\Data\InteractiveMessage;
use App\Modules\WhatsApp\Data\PortalCredentials;
use App\Modules\WhatsApp\Data\TemplateMessage;
use App\Modules\WhatsApp\Enums\MediaType;
use App\Modules\WhatsApp\Exceptions\PortalRequestFailedException;
use App\Modules\WhatsApp\Portal\PortalWhatsAppSender;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PortalWhatsAppSenderTest extends TestCase
{
    private const SECRET_TOKEN = 'secret-token-123';

    private PortalCredentials $credentials;

    protected function setUp(): void
    {
        parent::setUp();

        config(['smartbiz.portal.base_url' => 'https://portal.test/api']);
        Http::preventStrayRequests();

        $this->credentials = new PortalCredentials('vendor-uid-1', self::SECRET_TOKEN);
    }

    public function test_posts_the_text_message_with_the_token_as_bearer_header_only(): void
    {
        Http::fake(['portal.test/*' => Http::response(['result' => 'success'])]);

        $response = app(PortalWhatsAppSender::class)->sendText($this->credentials, '919876543210', 'Order 102 is ready');

        $this->assertSame(['result' => 'success'], $response);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && $request->url() === 'https://portal.test/api/vendor-uid-1/contact/send-message'
            && $request->hasHeader('Authorization', 'Bearer '.self::SECRET_TOKEN)
            && $request->data() === ['phone_number' => '919876543210', 'message_body' => 'Order 102 is ready']);
    }

    public function test_posts_a_template_message_with_positional_fields(): void
    {
        Http::fake(['portal.test/*' => Http::response(['result' => 'success'])]);

        app(PortalWhatsAppSender::class)->sendTemplate($this->credentials, '919876543210', new TemplateMessage(
            name: 'order_ready',
            language: 'en',
            bodyFields: ['{first_name}', '102'],
            headerMediaType: MediaType::Image,
            headerMediaUrl: 'https://cdn.test/thali.jpg',
            buttonValues: ['DC1001'],
        ));

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://portal.test/api/vendor-uid-1/contact/send-template-message'
            && $request->data() === [
                'phone_number' => '919876543210',
                'template_name' => 'order_ready',
                'template_language' => 'en',
                'field_1' => '{first_name}',
                'field_2' => '102',
                'button_0' => 'DC1001',
                'header_image' => 'https://cdn.test/thali.jpg',
            ]);
    }

    public function test_posts_a_media_message_without_empty_optional_fields(): void
    {
        Http::fake(['portal.test/*' => Http::response(['result' => 'success'])]);

        app(PortalWhatsAppSender::class)->sendMedia($this->credentials, '919876543210', MediaType::Image, 'https://cdn.test/menu.jpg', caption: "Today's menu");

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://portal.test/api/vendor-uid-1/contact/send-media-message'
            && $request->data() === [
                'phone_number' => '919876543210',
                'media_type' => 'image',
                'media_url' => 'https://cdn.test/menu.jpg',
                'caption' => "Today's menu",
            ]);
    }

    public function test_posts_an_interactive_button_message(): void
    {
        Http::fake(['portal.test/*' => Http::response(['result' => 'success'])]);

        app(PortalWhatsAppSender::class)->sendInteractive($this->credentials, '919876543210', InteractiveMessage::buttons(
            'Welcome to Tasty Box!',
            ['View menu', 'Track order'],
            headerText: 'Tasty Box',
        ));

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://portal.test/api/vendor-uid-1/contact/send-interactive-message'
            && $request->data() === [
                'phone_number' => '919876543210',
                'interactive_type' => 'button',
                'body_text' => 'Welcome to Tasty Box!',
                'buttons' => ['1' => 'View menu', '2' => 'Track order'],
                'header_type' => 'text',
                'header_text' => 'Tasty Box',
            ]);
    }

    public function test_sends_from_the_given_sender_phone_number_id(): void
    {
        Http::fake(['portal.test/*' => Http::response(['result' => 'success'])]);

        app(PortalWhatsAppSender::class)->sendText(new PortalCredentials('vendor-uid-1', self::SECRET_TOKEN, '200000000000002'), '919876543210', 'Hi');

        Http::assertSent(fn (Request $request): bool => $request['from_phone_number_id'] === '200000000000002');
    }

    public function test_throws_when_the_portal_reports_failure_with_http_200(): void
    {
        Http::fake(['portal.test/*' => Http::response(['result' => 'failed', 'message' => 'Invalid Token', 'data' => []])]);

        try {
            app(PortalWhatsAppSender::class)->sendText($this->credentials, '919876543210', 'Hello');
            $this->fail('Expected the send to fail.');
        } catch (PortalRequestFailedException $exception) {
            $this->assertSame(200, $exception->status);
            $this->assertStringContainsString('Invalid Token', $exception->getMessage());
        }
    }

    public function test_throws_with_the_portal_reason_when_validation_fails(): void
    {
        Http::fake(['portal.test/*' => Http::response(['message' => 'The phone number field is required.'], 422)]);

        try {
            app(PortalWhatsAppSender::class)->sendText($this->credentials, '', 'Hello');
            $this->fail('Expected the send to fail.');
        } catch (PortalRequestFailedException $exception) {
            $this->assertSame(422, $exception->status);
            $this->assertStringContainsString('The phone number field is required.', $exception->getMessage());
        }
    }

    public function test_connection_failure_does_not_leak_the_api_token(): void
    {
        Http::fake(['portal.test/*' => Http::failedConnection()]);

        try {
            app(PortalWhatsAppSender::class)->sendText($this->credentials, '919876543210', 'Hello');
            $this->fail('Expected the send to fail.');
        } catch (PortalRequestFailedException $exception) {
            $this->assertStringNotContainsString(self::SECRET_TOKEN, $exception->getMessage());
            $this->assertNull($exception->getPrevious());
        }
    }

    public function test_does_not_retry_a_failed_send(): void
    {
        Http::fake(['portal.test/*' => Http::response([], 500)]);

        try {
            app(PortalWhatsAppSender::class)->sendText($this->credentials, '919876543210', 'Hello');
        } catch (PortalRequestFailedException) {
        }

        Http::assertSentCount(1);
    }
}
