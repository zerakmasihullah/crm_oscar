<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RewardTransaction extends Model
{
    public const TYPE_EARN = 'earn';

    public const TYPE_REDEEM = 'redeem';

    public const TYPE_REFUND = 'refund';

    public const TYPE_ADJUST = 'adjust';

    protected $fillable = [
        'user_id',
        'order_id',
        'type',
        'coins',
        'balance_after',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'coins' => 'integer',
            'balance_after' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
