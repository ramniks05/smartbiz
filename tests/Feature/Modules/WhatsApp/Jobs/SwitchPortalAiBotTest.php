<?php

namespace Tests\Feature\Modules\WhatsApp\Jobs;

use App\Modules\WhatsApp\Jobs\SwitchPortalAiBot;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SwitchPortalAiBotTest extends TestCase
{
    private const PHONE = '917903152429';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'smartbiz.portal.base_url' => 'https://portal.test/api',
            'smartbiz.portal.vendor_uid' => 'central-uid',
            'smartbiz.portal.api_token' => 'central-token',
        ]);
        Http::preventStrayRequests();
    }

    private function portalAccepts(): void
    {
        Http::fake(['portal.test/*' => Http::response(['result' => 'success', 'data' => ['wamid' => 'wamid.sent']])]);
    }

    public function test_pausing_switches_off_the_contacts_ai_bot_without_a_message(): void
    {
        $this->portalAccepts();

        SwitchPortalAiBot::dispatchSync(self::PHONE, false);

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://portal.test/api/central-uid/contact/update/'.self::PHONE
            && $request['enable_ai_bot'] === false);
    }

    public function test_resuming_switches_the_ai_bot_back_on_and_greets_the_contact(): void
    {
        $this->portalAccepts();

        SwitchPortalAiBot::dispatchSync(self::PHONE, true, SwitchPortalAiBot::WELCOME_BACK);

        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/contact/update/'.self::PHONE) && $request['enable_ai_bot'] === true);
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/contact/send-message')
            && $request['phone_number'] === self::PHONE
            && $request['message_body'] === SwitchPortalAiBot::WELCOME_BACK);
    }

    public function test_a_contact_that_already_has_the_setting_still_gets_the_greeting(): void
    {
        Http::fake([
            'portal.test/api/central-uid/contact/update/*' => Http::response(['result' => 'failed', 'message' => 'Nothing to update contact information.']),
            'portal.test/*' => Http::response(['result' => 'success', 'data' => ['wamid' => 'wamid.sent']]),
        ]);

        SwitchPortalAiBot::dispatchSync(self::PHONE, true, SwitchPortalAiBot::WELCOME_BACK);

        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/contact/send-message'));
    }
}
