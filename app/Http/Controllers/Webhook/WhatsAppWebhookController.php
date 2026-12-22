<?php

namespace App\Http\Controllers\Webhook;

use App\Http\Controllers\Controller;
use App\Services\WhatsApp\Webhooks\ProcessWhatsAppWebhookService;
use App\Services\WhatsApp\Webhooks\VerifyWebhookSignatureService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Receive WhatsApp Cloud API webhooks from Meta.
 */
class WhatsAppWebhookController extends Controller
{
    public function __construct(
        protected VerifyWebhookSignatureService $verifySignature,
        protected ProcessWhatsAppWebhookService $processWebhook
    ) {}

    /**
     * GET /webhooks/whatsapp — Meta's subscription verification handshake.
     */
    public function verify(Request $request): Response
    {
        $mode = $request->query('hub_mode');
        $challenge = $request->query('hub_challenge');

        if ($mode === 'subscribe' && $this->verifySignature->verifyChallenge($request)) {
            return response((string) $challenge, 200)
                ->header('Content-Type', 'text/plain');
        }

        return response('Verification failed.', 403);
    }

    /**
     * POST /webhooks/whatsapp — receive webhook events.
     */
    public function receive(Request $request)
    {
        if (! $this->verifySignature->verify($request)) {
            // Remember it so the setup check can say why messages are missing:
            // almost always WHATSAPP_APP_SECRET doesn't match the Meta app that sends the webhooks.
            Cache::increment('watnexus:webhook-bad-signature');
            Cache::forever('watnexus:webhook-bad-signature-at', now()->toIso8601String());
            Log::warning('WhatsApp webhook rejected: the signature does not match WHATSAPP_APP_SECRET.');

            return response('Invalid signature.', 403);
        }

        // Stores each change and queues it for processing.
        $events = $this->processWebhook->handle($request->json()->all());
        Cache::forever('watnexus:webhook-good-at', now()->toIso8601String());

        return response()->json([
            'success' => true,
            'received' => count($events),
        ], 200);
    }
}
