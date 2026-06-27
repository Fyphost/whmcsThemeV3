<?php

declare(strict_types=1);

namespace DedicatedCart\Payments;

use RuntimeException;

use function DedicatedCart\Support\logger;

/**
 * PayPal integration via the REST v2 Orders API (PayPal Checkout). Uses the
 * credentials configured in the WHMCS PayPal Checkout gateway module so the
 * cart shares the same merchant account. Supports the standard one-time
 * checkout flow and exposes a subscription-activation verification helper for
 * recurring billing.
 */
final class PayPalGateway implements PaymentGateway
{
    private string $clientId;
    private string $clientSecret;
    private string $mode;
    private string $webhookId;

    public function __construct(GatewayConfig $config)
    {
        $creds = $config->paypal();
        $this->clientId = $creds['client_id'];
        $this->clientSecret = $creds['client_secret'];
        $this->mode = $creds['mode'];
        $this->webhookId = $creds['webhook_id'];
    }

    public function moduleName(): string
    {
        return 'paypalcheckout';
    }

    public function isConfigured(): bool
    {
        return $this->clientId !== '' && $this->clientSecret !== '';
    }

    public function clientId(): string
    {
        return $this->clientId;
    }

    public function mode(): string
    {
        return $this->mode;
    }

    /**
     * Generate a short-lived client token used to bootstrap the PayPal JS SDK
     * with the advanced credit/debit card fields (hosted fields / card-fields).
     * Without this token the SDK cannot render the inline card form.
     */
    public function generateClientToken(): string
    {
        $token = $this->accessToken();
        $response = $this->request('POST', '/v1/identity/generate-token', [], $token, [
            'Accept-Language: en_US',
        ]);
        if (empty($response['client_token'])) {
            throw new RuntimeException('PayPal did not return a client token.');
        }
        return (string) $response['client_token'];
    }

    /**
     * Create a PayPal order for the JS SDK flow (buttons + card fields). Unlike
     * createOrder() this does not need return/cancel URLs because the buyer is
     * never redirected away - approval happens inline and we capture via AJAX.
     *
     * @return string the PayPal order id
     */
    public function createOrderApi(float $amount, string $currency, string $reference): string
    {
        $token = $this->accessToken();
        $payload = [
            'intent'         => 'CAPTURE',
            'purchase_units' => [[
                'reference_id' => $reference,
                'custom_id'    => $reference,
                'amount'       => [
                    'currency_code' => strtoupper($currency),
                    'value'         => number_format($amount, 2, '.', ''),
                ],
            ]],
        ];

        $response = $this->request('POST', '/v2/checkout/orders', $payload, $token);
        if (empty($response['id'])) {
            throw new RuntimeException('PayPal did not return an order id.');
        }
        return (string) $response['id'];
    }

    private function apiBase(): string
    {
        return $this->mode === 'sandbox'
            ? 'https://api-m.sandbox.paypal.com'
            : 'https://api-m.paypal.com';
    }

    /**
     * Create a PayPal order and return the approval URL the buyer is sent to.
     *
     * @return array{id:string,approve_url:string}
     */
    public function createOrder(float $amount, string $currency, string $reference, string $returnUrl, string $cancelUrl): array
    {
        $token = $this->accessToken();
        $payload = [
            'intent'         => 'CAPTURE',
            'purchase_units' => [[
                'reference_id' => $reference,
                'custom_id'    => $reference,
                'amount'       => [
                    'currency_code' => strtoupper($currency),
                    'value'         => number_format($amount, 2, '.', ''),
                ],
            ]],
            'application_context' => [
                'return_url'          => $returnUrl,
                'cancel_url'          => $cancelUrl,
                'shipping_preference' => 'NO_SHIPPING',
                'user_action'         => 'PAY_NOW',
            ],
        ];

        $response = $this->request('POST', '/v2/checkout/orders', $payload, $token);

        $approve = '';
        foreach (($response['links'] ?? []) as $link) {
            if (($link['rel'] ?? '') === 'approve') {
                $approve = (string) $link['href'];
                break;
            }
        }

        if (empty($response['id']) || $approve === '') {
            throw new RuntimeException('PayPal did not return an approval URL.');
        }

        return ['id' => (string) $response['id'], 'approve_url' => $approve];
    }

    /**
     * Capture an approved order. Returns capture details including the
     * transaction id and confirmed amount.
     *
     * @return array{captured:bool,transaction_id:string,amount:float,currency:string,status:string}
     */
    public function captureOrder(string $orderId): array
    {
        $token = $this->accessToken();
        $response = $this->request('POST', '/v2/checkout/orders/' . rawurlencode($orderId) . '/capture', [], $token);

        $status = (string) ($response['status'] ?? '');
        $capture = $response['purchase_units'][0]['payments']['captures'][0] ?? null;

        return [
            'captured'       => $status === 'COMPLETED' && $capture !== null,
            'transaction_id' => (string) ($capture['id'] ?? $response['id'] ?? ''),
            'amount'         => (float) ($capture['amount']['value'] ?? 0),
            'currency'       => (string) ($capture['amount']['currency_code'] ?? ''),
            'status'         => $status,
        ];
    }

    /**
     * Verify a PayPal webhook signature using the transmission headers.
     *
     * @param array<string,string> $headers
     */
    public function verifyWebhook(array $headers, string $rawBody): bool
    {
        if ($this->webhookId === '') {
            return false;
        }
        $token = $this->accessToken();
        $payload = [
            'transmission_id'   => $headers['paypal-transmission-id'] ?? '',
            'transmission_time' => $headers['paypal-transmission-time'] ?? '',
            'cert_url'          => $headers['paypal-cert-url'] ?? '',
            'auth_algo'         => $headers['paypal-auth-algo'] ?? '',
            'transmission_sig'  => $headers['paypal-transmission-sig'] ?? '',
            'webhook_id'        => $this->webhookId,
            'webhook_event'     => json_decode($rawBody, true),
        ];

        try {
            $response = $this->request('POST', '/v1/notifications/verify-webhook-signature', $payload, $token);
            return ($response['verification_status'] ?? '') === 'SUCCESS';
        } catch (RuntimeException $e) {
            return false;
        }
    }

    private function accessToken(): string
    {
        if (!$this->isConfigured()) {
            throw new RuntimeException('PayPal is not configured.');
        }

        $ch = curl_init($this->apiBase() . '/v1/oauth2/token');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERPWD        => $this->clientId . ':' . $this->clientSecret,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => 'grant_type=client_credentials',
            CURLOPT_HTTPHEADER     => ['Accept: application/json', 'Content-Type: application/x-www-form-urlencoded'],
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $raw = curl_exec($ch);
        $error = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            throw new RuntimeException('Could not reach PayPal: ' . $error);
        }
        $decoded = json_decode((string) $raw, true);
        if (!is_array($decoded) || empty($decoded['access_token'])) {
            logger('PayPal auth failed', ['response' => $raw], 'error');
            throw new RuntimeException('PayPal authentication failed.');
        }
        return (string) $decoded['access_token'];
    }

    /**
     * @param array<string,mixed> $body
     * @param array<int,string>   $extraHeaders
     * @return array<string,mixed>
     */
    private function request(string $method, string $path, array $body, string $token, array $extraHeaders = []): array
    {
        $ch = curl_init($this->apiBase() . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => array_merge([
                'Content-Type: application/json',
                'Authorization: Bearer ' . $token,
            ], $extraHeaders),
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        if ($method !== 'GET') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, (string) json_encode($body));
        }

        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            throw new RuntimeException('Could not reach PayPal: ' . $error);
        }
        $decoded = json_decode((string) $raw, true);
        if (!is_array($decoded)) {
            $decoded = [];
        }
        if ($status >= 400) {
            $message = $decoded['message'] ?? 'PayPal error';
            logger('PayPal API error', ['status' => $status, 'message' => $message, 'path' => $path], 'error');
            throw new RuntimeException('PayPal error: ' . $message);
        }
        return $decoded;
    }
}
