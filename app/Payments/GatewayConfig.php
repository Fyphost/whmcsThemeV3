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
 * same keys, same sandbox/live flag. Values from .env act as a fallback /
 * override for environments where the cart DB user can't read the encrypted
 * gateway table.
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
        return [
            'key_id'         => $settings['keyId'] ?? $settings['key_id'] ?? (string) config('payments.razorpay.key_id', ''),
            'key_secret'     => $settings['keySecret'] ?? $settings['key_secret'] ?? (string) config('payments.razorpay.key_secret', ''),
            'webhook_secret' => $settings['webhookSecret'] ?? (string) config('payments.razorpay.webhook_secret', ''),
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
        $clientId = $settings['clientID'] ?? $settings['clientId'] ?? $settings['client_id'] ?? (string) config('payments.paypal.client_id', '');
        $secret = $settings['secretKey'] ?? $settings['secret'] ?? $settings['client_secret'] ?? (string) config('payments.paypal.client_secret', '');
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
