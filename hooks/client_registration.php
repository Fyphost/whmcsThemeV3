<?php

/**
 * Hook: Client Registration
 *
 * Fires on ClientAdd (raised by the cart's ClientService and by WHMCS native
 * signups). Logs the signup for analytics and ensures the welcome email is
 * sent. The cart already triggers the "Client Signup Email"; this hook is a
 * safety net + analytics record and a single place to add custom onboarding.
 */

declare(strict_types=1);

require_once __DIR__ . '/dedicatedcart_helpers.php';

add_hook('ClientAdd', 1, function (array $vars): void {
    $clientId = (int) ($vars['userid'] ?? $vars['client_id'] ?? 0);

    dedicatedcart_log_event('client_registered', [
        'client_id' => $clientId,
        'email'     => $vars['email'] ?? '',
        'source'    => $vars['source'] ?? 'whmcs',
    ], $clientId ?: null);

    // Welcome email - only (re)send when the cart didn't already do it.
    if (($vars['source'] ?? '') !== 'dedicated-cart' && $clientId > 0 && function_exists('sendMessage')) {
        try {
            sendMessage('Client Signup Email', $clientId);
        } catch (\Throwable $e) {
            // ignore - the email is best-effort
        }
    }
});
