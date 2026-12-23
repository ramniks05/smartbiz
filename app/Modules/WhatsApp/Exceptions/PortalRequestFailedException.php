<?php

namespace App\Modules\WhatsApp\Exceptions;

use RuntimeException;

/**
 * Raised when the portal API does not accept a request. Never includes the
 * request URL or headers, so the API token cannot leak into logs.
 */
class PortalRequestFailedException extends RuntimeException
{
    /**
     * @param  array<string, mixed>|null  $responseBody
     */
    public function __construct(string $message, public readonly ?int $status = null, public readonly ?array $responseBody = null)
    {
        parent::__construct($message);
    }

    public static function connectionFailed(): self
    {
        return new self('Could not connect to the WhatsApp portal.');
    }

    /**
     * @param  array<string, mixed>|null  $responseBody
     */
    public static function rejected(int $status, ?array $responseBody): self
    {
        $reason = is_string($responseBody['message'] ?? null) ? $responseBody['message'] : 'no reason given';

        return new self("The WhatsApp portal rejected the request with status {$status}: {$reason}", $status, $responseBody);
    }
}
