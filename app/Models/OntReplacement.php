<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OntReplacement extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'psb_order_id',
        'user_id',
        'old_identifier',
        'new_identifier',
        'old_router_mac',
        'old_brand',
        'new_brand',
        'old_signal_ont',
        'new_signal_ont',
        'old_photo',
        'new_photo',
        'reason',
    ];

    /**
     * @return BelongsTo<PsbOrder, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(PsbOrder::class, 'psb_order_id');
    }

    /**
     * Panel user who recorded the replacement.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
