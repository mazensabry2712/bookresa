<?php

namespace App\Http\Controllers\WhatsApp;

use App\Domain\Assistant\Services\WhatsAppWebhookHandler;
use App\Infrastructure\WhatsApp\WhatsAppWebhookVerifier;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class WhatsAppWebhookController
{
    public function __invoke(
        Request $request,
        WhatsAppWebhookVerifier $verifier,
        WhatsAppWebhookHandler $handler,
    ): Response {
        if ($request->isMethod('GET')) {
            return $this->verifySubscription($request);
        }

        $appSecret = (string) config('services.meta_whatsapp.app_secret', '');

        if ($appSecret === '') {
            return response('WhatsApp webhook is not configured.', 503);
        }

        $rawBody = $request->getContent();
        $signature = (string) $request->header('X-Hub-Signature-256', '');

        if (!$verifier->verify($rawBody, $signature, $appSecret)) {
            return response('Invalid webhook signature.', 401);
        }

        $payload = json_decode($rawBody, true);

        if (!is_array($payload)) {
            return response('Invalid webhook payload.', 400);
        }

        $handler->handle($payload);

        return response('EVENT_RECEIVED', 200);
    }

    private function verifySubscription(Request $request): Response
    {
        $query = $request->query->all();
        $mode = (string) ($query['hub.mode'] ?? $query['hub_mode'] ?? '');
        $token = (string) ($query['hub.verify_token'] ?? $query['hub_verify_token'] ?? '');
        $challenge = (string) ($query['hub.challenge'] ?? $query['hub_challenge'] ?? '');
        $expectedToken = (string) config('services.meta_whatsapp.verify_token', '');

        if (
            $mode !== 'subscribe'
            || $expectedToken === ''
            || $token === ''
            || !hash_equals($expectedToken, $token)
            || $challenge === ''
        ) {
            return response('Forbidden', 403);
        }

        return response($challenge, 200)->header('Content-Type', 'text/plain');
    }
}
