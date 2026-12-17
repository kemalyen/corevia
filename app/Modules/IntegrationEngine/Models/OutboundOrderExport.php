<?php

namespace App\Modules\IntegrationEngine\Models;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $batch_reference
 * @property string $format
 * @property string $status
 * @property string $disk
 * @property string|null $file_path
 * @property string|null $checksum_sha256
 * @property int $order_count
 * @property string|null $error_message
 * @property int|null $triggered_by_user_id
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $completed_at
 */
class OutboundOrderExport extends Model
{
    protected $fillable = [
        'batch_reference',
        'format',
        'status',
        'disk',
        'file_path',
        'checksum_sha256',
        'order_count',
        'error_message',
        'triggered_by_user_id',
        'started_at',
        'completed_at',
    ];

    protected $casts = [
        'order_count' => 'integer',
        'started_at' => 'immutable_datetime',
        'completed_at' => 'immutable_datetime',
    ];

    /** @return BelongsTo<User, $this> */
    public function triggeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by_user_id');
    }

    /** @return HasMany<OutboundOrderExportItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OutboundOrderExportItem::class);
    }
}
