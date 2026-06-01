<?php

declare(strict_types=1);

namespace DedicatedCart\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Persistent cart record (custom_cart). Backed by the WHMCS database via the
 * Capsule connection booted at runtime.
 *
 * @property int $id
 * @property string $session_id
 * @property int|null $client_id
 * @property string $cart_data
 * @property int $item_count
 * @property float $cart_total
 * @property int $currency_id
 * @property string $status
 * @property string|null $email
 * @property string|null $last_activity
 */
final class Cart extends Model
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_CONVERTED = 'converted';
    public const STATUS_ABANDONED = 'abandoned';
    public const STATUS_RECOVERED = 'recovered';

    protected $table = 'custom_cart';

    public $timestamps = true;

    protected $guarded = ['id'];

    protected $casts = [
        'client_id'   => 'int',
        'item_count'  => 'int',
        'cart_total'  => 'float',
        'currency_id' => 'int',
        'order_id'    => 'int',
    ];

    /**
     * Decode the serialized cart engine state.
     *
     * @return array<string,mixed>
     */
    public function data(): array
    {
        $decoded = json_decode((string) $this->cart_data, true);
        return is_array($decoded) ? $decoded : [];
    }

    public function recovery()
    {
        return $this->hasOne(CartRecovery::class, 'cart_id');
    }
}
