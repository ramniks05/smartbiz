<?php

namespace App\Modules\WhatsApp\Portal;

use App\Modules\WhatsApp\Data\PortalCredentials;
use App\Modules\WhatsApp\Exceptions\PortalRequestFailedException;

/**
 * Reads the WhatsApp templates registered in a portal account.
 */
class PortalTemplateDirectory
{
    public function __construct(private PortalHttpClient $client) {}

    /**
     * @return list<array{name: string, language: string, status: string, category: string}>
     *
     * @throws PortalRequestFailedException
     */
    public function all(PortalCredentials $credentials, int $pageSize = 100): array
    {
        $templates = [];
        $page = 1;

        do {
            $templateList = $this->client->get($credentials, 'contact/template-list', [
                'page' => $page,
                'page_size' => $pageSize,
            ])['data']['templateList'] ?? [];

            foreach ($templateList['data'] ?? [] as $template) {
                $templates[] = [
                    'name' => $template['template_name'],
                    'language' => $template['language'],
                    'status' => $template['status'],
                    'category' => $template['category'],
                ];
            }

            $page++;
        } while ($page <= ($templateList['last_page'] ?? 1));

        return $templates;
    }
}
