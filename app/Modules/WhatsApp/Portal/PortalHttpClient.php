<?php

namespace App\Modules\WhatsApp\Portal;

use App\Modules\WhatsApp\Data\PortalCredentials;
use App\Modules\WhatsApp\Exceptions\PortalRequestFailedException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * Low-level access to the Digital Creatorss portal API. The portal reports
 * some failures (e.g. an invalid token) with HTTP 200 and `"result": "failed"`,
 * so both the status and the result field decide success.
 */
class PortalHttpClient
{
    public function __construct(private HttpFactory $http) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     *
     * @throws PortalRequestFailedException
     */
    public function post(PortalCredentials $credentials, string $path, array $payload): array
    {
        if ($credentials->fromPhoneNumberId !== null) {
            $payload['from_phone_number_id'] = $credentials->fromPhoneNumberId;
        }

        return $this->send(fn (): Response => $this->request($credentials)->post($this->path($credentials, $path), $payload));
    }

    /**
     * @param  array<string, scalar>  $query
     * @return array<string, mixed>
     *
     * @throws PortalRequestFailedException
     */
    public function get(PortalCredentials $credentials, string $path, array $query = []): array
    {
        return $this->send(fn (): Response => $this->request($credentials)->get($this->path($credentials, $path), $query));
    }

    /**
     * @param  callable(): Response  $sendRequest
     * @return array<string, mixed>
     */
    private function send(callable $sendRequest): array
    {
        try {
            $response = $sendRequest();
        } catch (ConnectionException) {
            throw PortalRequestFailedException::connectionFailed();
        }

        $body = $response->json();

        if (! $response->successful() || ! is_array($body) || ($body['result'] ?? null) === 'failed') {
            throw PortalRequestFailedException::rejected($response->status(), is_array($body) ? $body : null);
        }

        return $body;
    }

    private function path(PortalCredentials $credentials, string $path): string
    {
        return rawurlencode($credentials->vendorUid).'/'.$path;
    }

    private function request(PortalCredentials $credentials): PendingRequest
    {
        return $this->http
            ->baseUrl(rtrim((string) config('smartbiz.portal.base_url'), '/').'/')
            ->withToken($credentials->apiToken)
            ->acceptJson()
            ->asJson()
            ->connectTimeout(config('smartbiz.portal.connect_timeout'))
            ->timeout(config('smartbiz.portal.timeout'));
    }
}
