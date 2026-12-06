<?php

namespace App\Infrastructure\WhatsApp;

use App\Domain\Assistant\Exceptions\WhatsAppIntegrationException;
use App\Domain\Assistant\Models\TenantWhatsAppIntegration;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

final class WhatsAppCloudApi
{
    public function exchangeEmbeddedSignupCode(string $code): string
    {
        $appId = (string) config('services.meta_whatsapp.app_id', '');
        $appSecret = (string) config('services.meta_whatsapp.app_secret', '');

        if ($appId === '' || $appSecret === '' || trim($code) === '') {
            throw new WhatsAppIntegrationException('Meta Embedded Signup is not configured.');
        }

        try {
            $response = Http::acceptJson()
                ->timeout(15)
                ->get($this->endpoint('oauth/access_token'), [
                    'client_id' => $appId,
                    'client_secret' => $appSecret,
                    'code' => $code,
                ]);
        } catch (ConnectionException $exception) {
            throw new WhatsAppIntegrationException(
                'The Meta authorization code could not be exchanged.',
                previous: $exception,
            );
        }

        $accessToken = $response->json('access_token');

        if (!$response->successful() || !is_string($accessToken) || $accessToken === '') {
            throw new WhatsAppIntegrationException('Meta did not issue a WhatsApp business access token.');
        }

        return $accessToken;
    }

    public function subscribeToWebhooks(string $wabaId, string $accessToken): void
    {
        try {
            $response = $this->request($accessToken)->post(
                $this->endpoint($wabaId).'/subscribed_apps',
            );
        } catch (ConnectionException $exception) {
            throw new WhatsAppIntegrationException(
                'WhatsApp webhook subscription could not be confirmed.',
                previous: $exception,
            );
        }

        if (!$response->successful() || $response->json('success') !== true) {
            throw new WhatsAppIntegrationException('WhatsApp webhook subscription failed.');
        }
    }

    public function registerPhoneNumber(string $phoneNumberId, string $accessToken, string $pin): void
    {
        try {
            $response = $this->request($accessToken)->post(
                $this->endpoint($phoneNumberId).'/register',
                [
                    'messaging_product' => 'whatsapp',
                    'pin' => $pin,
                ],
            );
        } catch (ConnectionException $exception) {
            throw new WhatsAppIntegrationException(
                'WhatsApp phone number registration could not be confirmed.',
                previous: $exception,
            );
        }

        if (!$response->successful() || $response->json('success') !== true) {
            throw new WhatsAppIntegrationException('WhatsApp phone number registration failed.');
        }
    }

    /**
     * @return array{display_phone_number:?string,verified_name:?string}
     */
    public function verifyConnection(string $wabaId, string $phoneNumberId, string $accessToken): array
    {
        try {
            $phoneResponse = $this->request($accessToken)->get(
                $this->endpoint($phoneNumberId),
                ['fields' => 'id,display_phone_number,verified_name'],
            );

            $wabaResponse = $this->request($accessToken)->get(
                $this->endpoint($wabaId),
                ['fields' => 'id,name'],
            );
        } catch (ConnectionException $exception) {
            throw new WhatsAppIntegrationException(
                'WhatsApp account verification could not be completed.',
                previous: $exception,
            );
        }

        if (!$phoneResponse->successful() || (string) $phoneResponse->json('id') !== $phoneNumberId) {
            throw new WhatsAppIntegrationException('WhatsApp phone number verification failed.');
        }

        if (!$wabaResponse->successful() || (string) $wabaResponse->json('id') !== $wabaId) {
            throw new WhatsAppIntegrationException('WhatsApp Business Account verification failed.');
        }

        return [
            'display_phone_number' => is_string($phoneResponse->json('display_phone_number'))
                ? $phoneResponse->json('display_phone_number')
                : null,
            'verified_name' => is_string($phoneResponse->json('verified_name'))
                ? $phoneResponse->json('verified_name')
                : null,
        ];
    }

    public function sendText(
        TenantWhatsAppIntegration $integration,
        string $recipient,
        string $message,
    ): string {
        $accessToken = $integration->access_token;

        if (!$integration->hasUsableCredentials() || !is_string($accessToken)) {
            throw new WhatsAppIntegrationException('WhatsApp integration is not configured.');
        }

        try {
            $response = $this->request($accessToken)->post(
                $this->endpoint($integration->phone_number_id).'/messages',
                [
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => $recipient,
                    'type' => 'text',
                    'text' => [
                        'preview_url' => false,
                        'body' => $message,
                    ],
                ],
            );
        } catch (ConnectionException $exception) {
            throw new WhatsAppIntegrationException(
                'WhatsApp message delivery could not be confirmed.',
                previous: $exception,
            );
        }

        $messageId = $response->json('messages.0.id');

        if (!$response->successful() || !is_string($messageId) || $messageId === '') {
            throw new WhatsAppIntegrationException('WhatsApp rejected the outbound message.');
        }

        return $messageId;
    }

    private function request(string $accessToken): PendingRequest
    {
        return Http::acceptJson()
            ->asJson()
            ->withToken($accessToken)
            ->timeout(15);
    }

    private function endpoint(string $node): string
    {
        $version = (string) config('services.meta_whatsapp.graph_version', 'v27.0');

        return 'https://graph.facebook.com/'.$version.'/'.$node;
    }
}
