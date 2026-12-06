<?php

namespace App\Infrastructure\WhatsApp;

final class WhatsAppWebhookVerifier
{
    public function verify(string $rawBody, string $signature, string $appSecret): bool
    {
        $signature = trim($signature);

        if ($rawBody === '' || $appSecret === '' || !str_starts_with($signature, 'sha256=')) {
            return false;
        }

        $provided = substr($signature, 7);

        if ($provided === '' || !ctype_xdigit($provided)) {
            return false;
        }

        $expected = hash_hmac('sha256', $rawBody, $appSecret);

        return hash_equals($expected, strtolower($provided));
    }
}
