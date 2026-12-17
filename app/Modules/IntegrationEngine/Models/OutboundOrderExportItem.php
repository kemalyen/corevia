<?php

namespace App\Modules\IntegrationEngine\Models;

use App\Models\SalesOrder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $outbound_order_export_id
 * @property int $sales_order_id
 * @property string $status
 * @property string|null $error_message
 */
class OutboundOrderExportItem extends Model
{
    protected $fillable = [
        'outbound_order_export_id',
        'sales_order_id',
        'status',
        'error_message',
    ];

    /** @return BelongsTo<OutboundOrderExport, $this> */
    public function export(): BelongsTo
    {
        return $this->belongsTo(OutboundOrderExport::class, 'outbound_order_export_id');
    }

    /** @return BelongsTo<SalesOrder, $this> */
    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }
}
