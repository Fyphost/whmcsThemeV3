<?php

declare(strict_types=1);

namespace DedicatedCart\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Abandoned cart recovery tracking (custom_cart_recovery).
 *
 * @property int $id
 * @property int $cart_id
 * @property int $email_sent
 * @property string|null $last_sent
 * @property string $recovery_token
 * @property string|null $recovered_at
 */
final class CartRecovery extends Model
{
    protected $table = 'custom_cart_recovery';

    public $timestamps = true;

    protected $guarded = ['id'];

    protected $casts = [
        'cart_id'    => 'int',
        'email_sent' => 'int',
    ];

    public function cart()
    {
        return $this->belongsTo(Cart::class, 'cart_id');
    }
}
