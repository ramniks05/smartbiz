<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Modules\WhatsApp\Actions\RecordInboundEvent;
use App\Modules\WhatsApp\Jobs\RelayPortalWebhook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Receives messages forwarded by the Digital Creatorss portal. The portal
 * does not sign deliveries, so the URL carries a shared secret.
 */
class PortalWebhookController extends Controller
{
    public function __invoke(Request $request, string $secret, RecordInboundEvent $recordInboundEvent): JsonResponse
    {
        $expectedSecret = (string) config('smartbiz.portal.webhook_secret');

        abort_if($expectedSecret === '' || ! hash_equals($expectedSecret, $secret), 404);

        $relayUrl = (string) config('smartbiz.portal.webhook_relay_url');

        if ($relayUrl !== '') {
            RelayPortalWebhook::dispatchAfterResponse($relayUrl, $request->getContent(), $request->header('Content-Type', 'application/json'));
        }

        $recordInboundEvent->handle($request->all());

        return response()->json(['status' => 'received']);
    }
}
