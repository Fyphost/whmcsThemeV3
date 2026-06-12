<?php

declare(strict_types=1);

namespace DedicatedCart\Payments;

use Throwable;
use WHMCS\Database\Capsule;

use function DedicatedCart\Support\config;

/**
 * Resolves payment gateway credentials.
 *
 * Primary source is the WHMCS gateway configuration (tblpaymentgateways), so
 * the cart genuinely "uses the WHMCS Razorpay / PayPal gateway module" - the
 * same keys, same sandbox/live flag. Values from .env act as an OVERRIDE: when
 * set they win over the table, because WHMCS stores secrets (keySecret /
 * secretKey) ENCRYPTED and the cart cannot decrypt them for API auth.
 */
final class GatewayConfig
{
    /** @var array<string,array<string,string>> cache of gateway => settings */
    private array $cache = [];

    /**
     * @return array<string,string>
     */
    public function all(string $gateway): array
    {
        if (isset($this->cache[$gateway])) {
            return $this->cache[$gateway];
        }
        $settings = [];
        try {
            $rows = Capsule::table('tblpaymentgateways')->where('gateway', $gateway)->get();
            foreach ($rows as $row) {
                $settings[(string) $row->setting] = (string) $row->value;
            }
        } catch (Throwable $e) {
            $settings = [];
        }
        return $this->cache[$gateway] = $settings;
    }

    public function get(string $gateway, string $setting, string $default = ''): string
    {
        $all = $this->all($gateway);
        return $all[$setting] ?? $default;
    }

    public function isActive(string $gateway): bool
    {
        try {
            return Capsule::table('tblpaymentgateways')
                ->where('gateway', $gateway)
                ->where('setting', 'visible')
                ->where('value', 'on')
                ->exists();
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * Razorpay key id + secret. WHMCS Razorpay module stores them as
     * keyId / keySecret. We fall back to .env.
     *
     * @return array{key_id:string,key_secret:string,webhook_secret:string}
     */
    public function razorpay(): array
    {
        $settings = $this->all('razorpay');

        // .env values OVERRIDE the WHMCS gateway table when present. WHMCS stores
        // keySecret ENCRYPTED in tblpaymentgateways, and the cart cannot decrypt
        // it - so using the table value verbatim for API auth yields a 401. When
        // RAZORPAY_KEY_SECRET (etc.) are set in .env, they take precedence.
        $envId     = (string) config('payments.razorpay.key_id', '');
        $envSecret = (string) config('payments.razorpay.key_secret', '');
        $envHook   = (string) config('payments.razorpay.webhook_secret', '');

        return [
            'key_id'         => $envId !== ''     ? $envId     : ($settings['keyId'] ?? $settings['key_id'] ?? ''),
            'key_secret'     => $envSecret !== '' ? $envSecret : ($settings['keySecret'] ?? $settings['key_secret'] ?? ''),
            'webhook_secret' => $envHook !== ''   ? $envHook   : ($settings['webhookSecret'] ?? ''),
        ];
    }

    /**
     * PayPal Checkout credentials. WHMCS paypalcheckout module stores
     * clientID / secretKey / a sandbox flag (names vary slightly by version).
     *
     * @return array{client_id:string,client_secret:string,mode:string,webhook_id:string}
     */
    public function paypal(): array
    {
        $settings = $this->all('paypalcheckout');

        // As with Razorpay, prefer explicit .env credentials when present.
        $envId     = (string) config('payments.paypal.client_id', '');
        $envSecret = (string) config('payments.paypal.client_secret', '');

        $clientId = $envId !== ''     ? $envId     : ($settings['clientID'] ?? $settings['clientId'] ?? $settings['client_id'] ?? '');
        $secret   = $envSecret !== '' ? $envSecret : ($settings['secretKey'] ?? $settings['secret'] ?? $settings['client_secret'] ?? '');
        $sandbox = ($settings['sandbox'] ?? '') === 'on' || ($settings['testMode'] ?? '') === 'on';
        $mode = $sandbox ? 'sandbox' : (string) config('payments.paypal.mode', 'live');

        return [
            'client_id'     => $clientId,
            'client_secret' => $secret,
            'mode'          => $mode,
            'webhook_id'    => $settings['webhookId'] ?? (string) config('payments.paypal.webhook_id', ''),
        ];
    }
}
