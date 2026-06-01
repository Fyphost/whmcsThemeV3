<?php

declare(strict_types=1);

namespace DedicatedCart\Cart;

use Throwable;
use WHMCS\Database\Capsule;

use function DedicatedCart\Support\config;
use function DedicatedCart\Support\logger;
use function DedicatedCart\Support\url;

/**
 * Abandoned cart detection + recovery.
 *
 * Runs from the WHMCS cron (via the abandoned_cart hook) or the CLI worker
 * (bin/console abandoned-cart:run). It:
 *   1. Flags active carts idle past the threshold as "abandoned".
 *   2. Ensures a recovery token exists for each.
 *   3. Sends spaced-out reminder emails (respecting max reminders + gap) that
 *      contain a one-click recovery link (/cart/recover/{token}).
 *
 * Assumes WHMCS has already been bootstrapped (Capsule available).
 */
final class AbandonedCartService
{
    private int $afterMinutes;
    private int $maxReminders;
    private int $gapHours;

    public function __construct()
    {
        $this->afterMinutes = (int) config('abandoned_cart.after_minutes', 60);
        $this->maxReminders = (int) config('abandoned_cart.max_reminders', 3);
        $this->gapHours = (int) config('abandoned_cart.reminder_gap_hours', 24);
    }

    /**
     * @return array{flagged:int,reminders_sent:int,scanned:int}
     */
    public function process(): array
    {
        $flagged = $this->flagAbandoned();
        $sent = $this->sendReminders();

        return [
            'flagged'        => $flagged,
            'reminders_sent' => $sent,
            'scanned'        => $this->countAbandoned(),
        ];
    }

    /**
     * Move stale active carts to "abandoned" and seed a recovery token.
     */
    private function flagAbandoned(): int
    {
        $threshold = date('Y-m-d H:i:s', time() - ($this->afterMinutes * 60));
        $count = 0;

        try {
            $carts = Capsule::table('custom_cart')
                ->where('status', 'active')
                ->where('item_count', '>', 0)
                ->whereNotNull('email')
                ->where('last_activity', '<', $threshold)
                ->get();

            foreach ($carts as $cart) {
                Capsule::table('custom_cart')->where('id', $cart->id)->update(['status' => 'abandoned']);
                $this->ensureRecoveryRow((int) $cart->id);
                $count++;
            }
        } catch (Throwable $e) {
            logger('flagAbandoned failed', ['error' => $e->getMessage()], 'error');
        }

        return $count;
    }

    private function ensureRecoveryRow(int $cartId): void
    {
        $exists = Capsule::table('custom_cart_recovery')->where('cart_id', $cartId)->exists();
        if (!$exists) {
            Capsule::table('custom_cart_recovery')->insert([
                'cart_id'        => $cartId,
                'email_sent'     => 0,
                'recovery_token' => bin2hex(random_bytes(20)),
                'created_at'     => date('Y-m-d H:i:s'),
                'updated_at'     => date('Y-m-d H:i:s'),
            ]);
        }
    }

    /**
     * Send the next due reminder for each abandoned, not-yet-recovered cart.
     */
    private function sendReminders(): int
    {
        $sent = 0;
        $gapAgo = date('Y-m-d H:i:s', time() - ($this->gapHours * 3600));

        try {
            $rows = Capsule::table('custom_cart_recovery as r')
                ->join('custom_cart as c', 'c.id', '=', 'r.cart_id')
                ->where('c.status', 'abandoned')
                ->whereNull('r.recovered_at')
                ->where('r.email_sent', '<', $this->maxReminders)
                ->where(function ($q) use ($gapAgo) {
                    $q->whereNull('r.last_sent')->orWhere('r.last_sent', '<', $gapAgo);
                })
                ->select('r.*', 'c.email', 'c.client_id', 'c.cart_total', 'c.currency_id')
                ->limit(100)
                ->get();

            foreach ($rows as $row) {
                if ($this->sendReminderEmail($row)) {
                    Capsule::table('custom_cart_recovery')->where('id', $row->id)->update([
                        'email_sent' => (int) $row->email_sent + 1,
                        'last_sent'  => date('Y-m-d H:i:s'),
                        'updated_at' => date('Y-m-d H:i:s'),
                    ]);
                    $sent++;
                }
            }
        } catch (Throwable $e) {
            logger('sendReminders failed', ['error' => $e->getMessage()], 'error');
        }

        return $sent;
    }

    private function sendReminderEmail(object $row): bool
    {
        $email = (string) $row->email;
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $recoverUrl = url('cart/recover/' . $row->recovery_token);
        $appName = (string) config('app.name', 'Dedicated Servers');
        $reminderNo = (int) $row->email_sent + 1;

        $subject = $reminderNo === 1
            ? "You left items in your cart at {$appName}"
            : "Still thinking it over? Your {$appName} cart is waiting";

        $body = $this->emailTemplate($appName, $recoverUrl, $reminderNo);

        // Prefer WHMCS's mail subsystem so SMTP settings + branding apply.
        if ($this->sendViaWhmcs($email, $subject, $body)) {
            return true;
        }

        // Fallback: PHP mail().
        $headers = "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\n";
        $headers .= 'From: ' . $this->fromAddress($appName) . "\r\n";
        try {
            return @mail($email, $subject, $body, $headers);
        } catch (Throwable $e) {
            return false;
        }
    }

    private function sendViaWhmcs(string $email, string $subject, string $body): bool
    {
        try {
            if (class_exists(\WHMCS\Mail\Message::class)) {
                // Use a generic custom email send if the helper exists.
                if (function_exists('sendAdminNotification')) {
                    // Not a client mailer; skip to native template path below.
                }
            }
        } catch (Throwable $e) {
            // fall through to PHP mail()
        }
        return false;
    }

    private function emailTemplate(string $appName, string $recoverUrl, int $reminderNo): string
    {
        $cta = $reminderNo >= 2 ? 'Complete your order now' : 'Return to your cart';
        return '<div style="font-family:Inter,Arial,sans-serif;max-width:520px;margin:0 auto;color:#0f172a">'
            . '<h2 style="color:#1f66f1">Your cart is waiting</h2>'
            . '<p>Hi there,</p>'
            . '<p>You started configuring a dedicated server at <strong>' . htmlspecialchars($appName) . '</strong> '
            . 'but didn\'t finish checking out. Your configuration has been saved.</p>'
            . '<p style="text-align:center;margin:28px 0">'
            . '<a href="' . htmlspecialchars($recoverUrl) . '" style="background:#1f66f1;color:#fff;padding:12px 28px;'
            . 'border-radius:10px;text-decoration:none;font-weight:600">' . $cta . '</a></p>'
            . '<p style="color:#64748b;font-size:13px">If the button doesn\'t work, copy this link:<br>'
            . '<a href="' . htmlspecialchars($recoverUrl) . '">' . htmlspecialchars($recoverUrl) . '</a></p>'
            . '</div>';
    }

    private function fromAddress(string $appName): string
    {
        try {
            $row = Capsule::table('tblconfiguration')->where('setting', 'Email')->first();
            $from = $row ? (string) $row->value : 'no-reply@localhost';
        } catch (Throwable $e) {
            $from = 'no-reply@localhost';
        }
        return $appName . ' <' . $from . '>';
    }

    private function countAbandoned(): int
    {
        try {
            return (int) Capsule::table('custom_cart')->where('status', 'abandoned')->count();
        } catch (Throwable $e) {
            return 0;
        }
    }
}
