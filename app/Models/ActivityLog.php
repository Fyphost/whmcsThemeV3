<?php

declare(strict_types=1);

namespace DedicatedCart\Models;

use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * Analytics / audit trail (custom_activity_logs).
 *
 * @property int $id
 * @property string $event_type
 * @property string|null $event_data
 * @property int|null $client_id
 * @property string|null $session_id
 */
final class ActivityLog extends Model
{
    public const CREATED_AT = 'created_at';
    public const UPDATED_AT = null;

    protected $table = 'custom_activity_logs';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = [
        'client_id' => 'int',
    ];

    /**
     * Convenience writer that never throws into the request lifecycle.
     *
     * @param array<string,mixed> $data
     */
    public static function record(
        string $eventType,
        array $data = [],
        ?int $clientId = null,
        ?string $sessionId = null,
        ?string $ip = null
    ): void {
        try {
            self::create([
                'event_type' => $eventType,
                'event_data' => json_encode($data, JSON_UNESCAPED_SLASHES),
                'client_id'  => $clientId,
                'session_id' => $sessionId,
                'ip_address' => $ip,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $e) {
            // Logging must never break the user flow.
        }
    }
}
