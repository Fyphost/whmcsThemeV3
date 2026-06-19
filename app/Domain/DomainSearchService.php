<?php

declare(strict_types=1);

namespace DedicatedCart\Domain;

use RuntimeException;
use Throwable;

use function DedicatedCart\Support\config;
use function DedicatedCart\Support\logger;

/**
 * Thin server-side proxy to the Fyphost whois/availability API:
 *
 *   POST https://getapi-whois.fyphost.net   {"domain":"example.com"}
 *
 * Keeping this server-side hides any API key from the browser and avoids CORS.
 * The upstream response shape can vary, so parsing is defensive and normalised
 * to: { domain, available, premium, price, currency }.
 */
final class DomainSearchService
{
    /**
     * @return array<string,mixed>
     */
    public function lookup(string $domain): array
    {
        $domain = strtolower(trim($domain));
        if (!$this->isValidDomain($domain)) {
            throw new RuntimeException('Please enter a valid domain name.');
        }

        $url = (string) config('domain.api_url', '');
        if ($url === '') {
            throw new RuntimeException('Domain search is not configured.');
        }

        $raw = $this->post($url, ['domain' => $domain]);
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            throw new RuntimeException('Unexpected response from domain service.');
        }

        return $this->normalise($domain, $data);
    }

    /**
     * Expand a search term into ranked candidate domains and look each up.
     *
     *  - "recognirx"     -> recognirx.com, recognirx.<ccTLD>, recognirx.shop, recognirx.online
     *  - "recognirx.co"  -> recognirx.co (exact first), then recognirx.com
     *
     * @return array<int,array<string,mixed>>
     */
    public function suggest(string $term, string $country = ''): array
    {
        $candidates = $this->candidates($term, $country);
        $results = [];
        foreach ($candidates as $domain) {
            try {
                $results[] = $this->lookup($domain);
            } catch (Throwable $e) {
                $results[] = ['domain' => $domain, 'available' => false, 'premium' => false, 'price' => null, 'currency' => '', 'error' => true];
            }
        }
        return $results;
    }

    /**
     * Build the ranked candidate domain list for a search term.
     *
     * @return array<int,string>
     */
    public function candidates(string $term, string $country = ''): array
    {
        $term = strtolower(trim($term));
        // Strip any scheme/path a user might paste.
        $term = (string) preg_replace('#^https?://#', '', $term);
        $term = explode('/', $term)[0];
        $term = trim($term, '.');
        if ($term === '') {
            return [];
        }

        $cc = $this->ccTld($country);

        if (str_contains($term, '.')) {
            // A TLD was typed: show the exact domain first, then the .com variant.
            $label = explode('.', $term)[0];
            $list = [$term];
            if ($label !== '') {
                $list[] = $label . '.com';
            }
        } else {
            // Bare label: show the 4 most popular extensions (.com, country ccTLD,
            // .shop and one more), country-aware.
            $list = ["{$term}.com", "{$term}.{$cc}", "{$term}.shop", "{$term}.online"];
        }

        // De-duplicate while preserving order, cap at 5 lookups.
        $seen = [];
        $out = [];
        foreach ($list as $d) {
            if ($d !== '' && !isset($seen[$d])) {
                $seen[$d] = true;
                $out[] = $d;
            }
        }
        return array_slice($out, 0, 5);
    }

    /**
     * Map a 2-letter country code to its common ccTLD (falls back to "co").
     */
    private function ccTld(string $country): string
    {
        $map = [
            'IN' => 'in', 'US' => 'us', 'GB' => 'uk', 'AU' => 'com.au', 'CA' => 'ca',
            'AE' => 'ae', 'SG' => 'sg', 'DE' => 'de', 'FR' => 'fr', 'NL' => 'nl',
            'ES' => 'es', 'IT' => 'it', 'BR' => 'com.br', 'ZA' => 'co.za', 'NZ' => 'co.nz',
            'JP' => 'jp', 'CN' => 'cn', 'RU' => 'ru', 'PK' => 'pk', 'BD' => 'com.bd',
            'LK' => 'lk', 'NP' => 'com.np', 'ID' => 'id', 'MY' => 'com.my',
        ];
        return $map[strtoupper(trim($country))] ?? 'co';
    }


    /**
     * Normalise varied upstream payloads into a stable shape.
     *
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    private function normalise(string $domain, array $data): array
    {
        // Accept several common key spellings for availability.
        $availRaw = $data['available'] ?? $data['availability'] ?? $data['status'] ?? null;
        if (is_string($availRaw)) {
            $available = in_array(strtolower($availRaw), ['available', 'true', '1', 'yes'], true);
        } else {
            $available = (bool) $availRaw;
        }

        $price = $data['price'] ?? $data['register_price'] ?? $data['amount'] ?? null;

        return [
            'domain'    => (string) ($data['domain'] ?? $domain),
            'available' => $available,
            'premium'   => (bool) ($data['premium'] ?? $data['is_premium'] ?? false),
            'price'     => is_numeric($price) ? (float) $price : null,
            'currency'  => (string) ($data['currency'] ?? $data['currency_code'] ?? ''),
        ];
    }

    /**
     * @param array<string,mixed> $body
     */
    private function post(string $url, array $body): string
    {
        $ch = curl_init($url);
        $headers = ['Content-Type: application/json', 'Accept: application/json'];
        $apiKey = (string) config('domain.api_key', '');
        if ($apiKey !== '') {
            $headers[] = 'Authorization: Bearer ' . $apiKey;
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => (string) json_encode($body),
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $raw = curl_exec($ch);
        $error = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false) {
            logger('Domain API request failed', ['error' => $error], 'error');
            throw new RuntimeException('Could not reach the domain service. Please try again.');
        }
        if ($status >= 400) {
            throw new RuntimeException('Domain service returned an error (HTTP ' . $status . ').');
        }

        return (string) $raw;
    }

    private function isValidDomain(string $domain): bool
    {
        return (bool) preg_match('/^(?=.{4,253}$)([a-z0-9](-?[a-z0-9])*)(\.[a-z0-9](-?[a-z0-9])*)+$/', $domain);
    }
}
