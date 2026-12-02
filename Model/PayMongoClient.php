<?php
declare(strict_types=1);

final class PayMongoClient
{
    private string $secretKey;
    private string $apiUrl;

    public function __construct()
    {
        $this->secretKey = trim((string) (getenv('PAYMONGO_SECRET_KEY') ?: ''));
        $this->apiUrl = rtrim((string) (getenv('PAYMONGO_API_URL') ?: 'https://api.paymongo.com'), '/');
    }

    public function createCheckout(array $attributes): array
    {
        if (!str_starts_with($this->secretKey, 'sk_test_')) {
            throw new DomainException('PayMongo test mode is not configured. Add PAYMONGO_SECRET_KEY (sk_test_...) to .env.');
        }

        $payload = json_encode(['data' => ['attributes' => $attributes]], JSON_UNESCAPED_SLASHES);
        if ($payload === false) {
            throw new RuntimeException('Could not encode the PayMongo request.');
        }

        $ch = curl_init($this->apiUrl . '/v1/checkout_sessions');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HTTPHEADER => [
                'Accept: application/json',
                'Content-Type: application/json',
                'Authorization: Basic ' . base64_encode($this->secretKey . ':'),
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
        ]);

        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($body === false || $curlError !== '') {
            throw new RuntimeException('Could not connect to PayMongo: ' . $curlError);
        }

        $decoded = json_decode((string) $body, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('PayMongo returned an invalid response.');
        }
        if ($status < 200 || $status >= 300) {
            $message = $decoded['errors'][0]['detail']
                ?? $decoded['errors'][0]['code']
                ?? 'PayMongo rejected the checkout request.';
            throw new DomainException((string) $message);
        }

        $checkout = $decoded['data'] ?? null;
        if (!is_array($checkout)
            || !isset($checkout['id'], $checkout['attributes']['checkout_url'])) {
            throw new RuntimeException('PayMongo did not return a checkout URL.');
        }

        return [
            'id' => (string) $checkout['id'],
            'checkout_url' => (string) $checkout['attributes']['checkout_url'],
        ];
    }

    public function verifyWebhookSignature(string $rawBody, ?string $signatureHeader): bool
    {
        $secret = trim((string) (getenv('PAYMONGO_WEBHOOK_SECRET') ?: ''));
        if ($secret === '') {
            return true;
        }
        if ($signatureHeader === null || $signatureHeader === '') {
            return false;
        }

        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $signatureHeader) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($key === 't') {
                $timestamp = $value;
            } elseif (in_array($key, ['te', 'li'], true) && $value !== '') {
                $signatures[] = $value;
            }
        }
        if ($timestamp === null || $signatures === []) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp . '.' . $rawBody, $secret);
        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }
}
