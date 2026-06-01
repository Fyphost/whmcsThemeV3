<?php

declare(strict_types=1);

namespace DedicatedCart\WHMCS;

use RuntimeException;
use Throwable;
use WHMCS\Database\Capsule;

use function DedicatedCart\Support\logger;

/**
 * Client registration & account management against the WHMCS schema.
 *
 * Creates rows in tblclients (and the WHMCS 8 user records in tblusers +
 * tblusers_clients) directly via Capsule, inside a transaction, then fires the
 * native WHMCS "ClientAdd" hook so downstream automation (welcome emails,
 * staff notifications, our custom analytics hook) executes exactly as it would
 * for an order-form signup.
 */
final class ClientService
{
    public function __construct(private Bootstrap $whmcs)
    {
    }

    /**
     * @param array<string,mixed> $data Validated client fields.
     * @return int New client id.
     */
    public function register(array $data): int
    {
        $email = strtolower(trim((string) $data['email']));
        if ($this->emailExists($email)) {
            throw new RuntimeException('An account with this email already exists.');
        }

        $now = date('Y-m-d H:i:s');
        $passwordHash = password_hash((string) $data['password'], PASSWORD_DEFAULT);

        try {
            Capsule::connection()->beginTransaction();

            $clientId = (int) Capsule::table('tblclients')->insertGetId([
                'firstname'      => (string) $data['firstname'],
                'lastname'       => (string) $data['lastname'],
                'companyname'    => (string) ($data['companyname'] ?? ''),
                'email'          => $email,
                'address1'       => (string) ($data['address1'] ?? ''),
                'address2'       => (string) ($data['address2'] ?? ''),
                'city'           => (string) ($data['city'] ?? ''),
                'state'          => (string) ($data['state'] ?? ''),
                'postcode'       => (string) ($data['postcode'] ?? ''),
                'country'        => strtoupper((string) ($data['country'] ?? 'IN')),
                'phonenumber'    => (string) ($data['phonenumber'] ?? ''),
                'password'       => $passwordHash, // legacy compatibility
                'currency'       => (int) ($data['currency'] ?? $this->defaultCurrencyId()),
                'status'         => 'Active',
                'datecreated'    => $now,
                'ip'             => (string) ($data['ip'] ?? ''),
                'language'       => 'english',
                'emailoptout'    => 0,
                'marketing_emails_opt_in' => (int) ($data['marketing_opt_in'] ?? 0),
            ]);

            // WHMCS 8 "users" record + relationship (if the schema is present).
            $this->createUserRecord($data, $passwordHash, $clientId, $now);

            Capsule::connection()->commit();
        } catch (Throwable $e) {
            Capsule::connection()->rollBack();
            logger('Client registration failed', ['error' => $e->getMessage()], 'error');
            throw new RuntimeException('Unable to create account: ' . $e->getMessage(), 0, $e);
        }

        $this->fireClientAddHook($clientId, $data);

        return $clientId;
    }

    /**
     * @param array<string,mixed> $data
     */
    private function createUserRecord(array $data, string $passwordHash, int $clientId, string $now): void
    {
        if (!Capsule::schema()->hasTable('tblusers')) {
            return;
        }

        $email = strtolower(trim((string) $data['email']));
        $existingUser = Capsule::table('tblusers')->where('email', $email)->first();

        $userId = $existingUser
            ? (int) $existingUser->id
            : (int) Capsule::table('tblusers')->insertGetId([
                'first_name' => (string) $data['firstname'],
                'last_name'  => (string) $data['lastname'],
                'email'      => $email,
                'password'   => $passwordHash,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

        if (Capsule::schema()->hasTable('tblusers_clients')) {
            $exists = Capsule::table('tblusers_clients')
                ->where('auth_user_id', $userId)
                ->where('client_id', $clientId)
                ->exists();
            if (!$exists) {
                Capsule::table('tblusers_clients')->insert([
                    'auth_user_id' => $userId,
                    'client_id'    => $clientId,
                    'owner'        => 1,
                    'permissions'  => '',
                ]);
            }
        }
    }

    public function emailExists(string $email): bool
    {
        $email = strtolower(trim($email));
        try {
            if (Capsule::schema()->hasTable('tblusers')
                && Capsule::table('tblusers')->where('email', $email)->exists()) {
                return true;
            }
            return Capsule::table('tblclients')->where('email', $email)->exists();
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * Update an existing client's profile / billing details.
     *
     * @param array<string,mixed> $data
     */
    public function update(int $clientId, array $data): void
    {
        $allowed = [
            'firstname', 'lastname', 'companyname', 'address1', 'address2',
            'city', 'state', 'postcode', 'country', 'phonenumber',
        ];
        $update = [];
        foreach ($allowed as $field) {
            if (array_key_exists($field, $data)) {
                $update[$field] = (string) $data[$field];
            }
        }
        if ($update !== []) {
            if (isset($update['country'])) {
                $update['country'] = strtoupper($update['country']);
            }
            Capsule::table('tblclients')->where('id', $clientId)->update($update);
        }
    }

    private function defaultCurrencyId(): int
    {
        try {
            $row = Capsule::table('tblcurrencies')->where('default', 1)->first()
                ?? Capsule::table('tblcurrencies')->orderBy('id')->first();
            return $row ? (int) $row->id : 1;
        } catch (Throwable $e) {
            return 1;
        }
    }

    /**
     * Fire the native WHMCS ClientAdd hook so welcome emails + automation run.
     *
     * @param array<string,mixed> $data
     */
    private function fireClientAddHook(int $clientId, array $data): void
    {
        if (function_exists('run_hook')) {
            try {
                run_hook('ClientAdd', [
                    'userid'    => $clientId,
                    'client_id' => $clientId,
                    'firstname' => $data['firstname'] ?? '',
                    'lastname'  => $data['lastname'] ?? '',
                    'email'     => $data['email'] ?? '',
                    'source'    => 'dedicated-cart',
                ]);
            } catch (Throwable $e) {
                logger('ClientAdd hook failed', ['error' => $e->getMessage()], 'error');
            }
        }

        // Send the WHMCS "Client Signup Email" using the native messaging system.
        if (function_exists('sendMessage')) {
            try {
                sendMessage('Client Signup Email', $clientId);
            } catch (Throwable $e) {
                logger('Welcome email skipped', ['error' => $e->getMessage()], 'debug');
            }
        }
    }

    /**
     * Native WHMCS password reset: direct the customer to WHMCS pwreset.php,
     * which generates the secure reset token and emails it using WHMCS's own
     * template. We do not duplicate the token logic.
     */
    public function passwordResetUrl(): string
    {
        $base = $this->whmcs->clientAreaUrl();
        return $base !== '' ? $base . '/pwreset.php' : '/pwreset.php';
    }
}
