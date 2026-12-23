<?php

namespace Tests\Feature\Modules\WhatsApp\Portal;

use App\Modules\WhatsApp\Data\PortalCredentials;
use App\Modules\WhatsApp\Portal\PortalTemplateDirectory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PortalTemplateDirectoryTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private function templatePage(int $currentPage, int $lastPage, string $templateName): array
    {
        return [
            'result' => 'success',
            'message' => 'Whatsapp Template List.',
            'data' => ['templateList' => [
                'current_page' => $currentPage,
                'last_page' => $lastPage,
                'data' => [[
                    '_uid' => 'uid-'.$templateName,
                    'template_name' => $templateName,
                    'language' => 'en',
                    'status' => 'APPROVED',
                    'category' => 'UTILITY',
                ]],
            ]],
        ];
    }

    public function test_collects_templates_from_every_page(): void
    {
        config(['smartbiz.portal.base_url' => 'https://portal.test/api']);
        Http::preventStrayRequests();
        Http::fake(['portal.test/*' => Http::sequence()
            ->push($this->templatePage(1, 2, 'order_ready'))
            ->push($this->templatePage(2, 2, 'payment_reminder'))]);

        $templates = app(PortalTemplateDirectory::class)->all(new PortalCredentials('vendor-uid-1', 'token'), pageSize: 1);

        $this->assertSame(['order_ready', 'payment_reminder'], array_column($templates, 'name'));
        $this->assertSame('APPROVED', $templates[0]['status']);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://portal.test/api/vendor-uid-1/contact/template-list?page=2&page_size=1');
    }
}
