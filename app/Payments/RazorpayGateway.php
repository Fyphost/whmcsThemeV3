<?php

declare(strict_types=1);

namespace DedicatedCart\Payments;

use RuntimeException;

use function DedicatedCart\Support\logger;

/**
 * Razorpay integration using the Orders + Checkout flow.
 *
 * Supports UPI, cards, net banking and wallets (all handled by the hosted
 * Razorpay Checkout widget on the front end). We create a server-side order,
 * then verify the returned payment signature with HMAC-SHA256 - the exact
 * scheme Razorpay (and the WHMCS Razorpay module) use. The SDK is optional;
 * everything here works with plain cURL.
 */
final class RazorpayGateway implements PaymentGateway
{
    private const API_BASE = 'https://api.razorpay.com/v1';

    private string $keyId;
    private string $keySecret;
    private string $webhookSecret;

    public function __construct(GatewayConfig $config)
    {
        $creds = $config->razorpay();
        $this->keyId = $creds['key_id'];
        $this->keySecret = $creds['key_secret'];
        $this->webhookSecret = $creds['webhook_secret'];
    }

    public function moduleName(): string
    {
        return 'razorpay';
    }

    public function isConfigured(): bool
    {
        return $this->keyId !== '' && $this->keySecret !== '';
    }

    public function keyId(): string
    {
        return $this->keyId;
    }

    /**
     * Create a Razorpay order. Amount must be in the smallest currency unit
     * (paise for INR).
     *
     * @return array<string,mixed>
     */
    public function createOrder(int $amountMinor, string $currency, string $receipt): array
    {
        if (!$this->isConfigured()) {
            throw new RuntimeException('Razorpay is not configured.');
        }

        $response = $this->request('POST', '/orders', [
            'amount'          => $amountMinor,
            'currency'        => strtoupper($currency),
            'receipt'         => $receipt,
            'payment_capture' => 1,
            'notes'           => ['source' => 'dedicated-cart', 'receipt' => $receipt],
        ]);

        if (empty($response['id'])) {
            throw new RuntimeException('Razorpay did not return an order id.');
        }

        return $response;
    }

    /**
     * Verify the payment signature returned by Razorpay Checkout.
     */
    public function verifyPaymentSignature(string $orderId, string $paymentId, string $signature): bool
    {
        if ($this->keySecret === '' || $orderId === '' || $paymentId === '' || $signature === '') {
            return false;
        }
        $expected = hash_hmac('sha256', $orderId . '|' . $paymentId, $this->keySecret);
        return hash_equals($expected, $signature);
    }

    /**
     * Verify a Razorpay webhook signature (X-Razorpay-Signature header).
     */
    public function verifyWebhookSignature(string $rawBody, string $signature): bool
    {
        if ($this->webhookSecret === '' || $signature === '') {
            return false;
        }
        $expected = hash_hmac('sha256', $rawBody, $this->webhookSecret);
        return hash_equals($expected, $signature);
    }

    /**
     * Fetch a payment to confirm its captured amount/status server-side.
     *
     * @return array<string,mixed>
     */
    public function fetchPayment(string $paymentId): array
    {
        return $this->request('GET', '/payments/' . rawurlencode($paymentId));
    }

    /**
     * @param array<string,mixed>|null $body
     * @return array<string,mixed>
     */
    private function request(string $method, string $path, ?array $body = null): array
    {
        $ch = curl_init(self::API_BASE . $path);
        $headers = ['Content-Type: application/json'];

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERPWD        => $this->keyId . ':' . $this->keySecret,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => $headers,
            // Fail fast if outbound HTTPS to Razorpay is blocked/dropped, so the
            // controller can return a clean JSON error instead of the request
            // hanging until the web server emits an HTML 504 (which the browser
            // reports as a generic "Network error").
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, (string) json_encode($body));
        }

        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            logger('Razorpay request failed', ['error' => $error, 'path' => $path], 'error');
            throw new RuntimeException('Could not reach Razorpay: ' . $error);
        }

        $decoded = json_decode((string) $raw, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('Invalid response from Razorpay.');
        }

        if ($status >= 400) {
            $message = $decoded['error']['description'] ?? 'Razorpay error';
            logger('Razorpay API error', ['status' => $status, 'message' => $message], 'error');
            throw new RuntimeException('Razorpay error: ' . $message);
        }

        return $decoded;
    }
}
