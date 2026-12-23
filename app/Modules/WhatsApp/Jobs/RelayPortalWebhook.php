<?php

namespace App\Modules\WhatsApp\Jobs;

use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Log;

/**
 * Passes a portal webhook delivery on, byte for byte, to the endpoint the
 * portal used to forward to before this app took its place.
 */
class RelayPortalWebhook
{
    use Dispatchable;

    public function __construct(
        public string $relayUrl,
        public string $rawBody,
        public string $contentType,
    ) {}

    public function handle(HttpFactory $http): void
    {
        try {
            $response = $http->withBody($this->rawBody, $this->contentType)
                ->connectTimeout(5)
                ->timeout(15)
                ->post($this->relayUrl);
        } catch (ConnectionException) {
            Log::warning('Portal webhook relay could not connect.', ['host' => parse_url($this->relayUrl, PHP_URL_HOST)]);

            return;
        }

        if ($response->failed()) {
            Log::warning('Portal webhook relay was rejected.', [
                'host' => parse_url($this->relayUrl, PHP_URL_HOST),
                'status' => $response->status(),
            ]);
        }
    }
}
