<?php

namespace App\Modules\IntegrationEngine\Actions;

use App\Enums\ErpSyncState;
use App\Enums\OrderOrigin;
use App\Models\SalesOrder;
use App\Modules\IdentityAccess\Actions\RecordAuditLog;
use App\Modules\IntegrationEngine\Models\OutboundOrderExport;
use App\Modules\IntegrationEngine\Models\OutboundOrderExportItem;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class ExportSalesOrdersAction
{
    public function __construct(private RecordAuditLog $auditLog) {}

    public function handle(?int $triggeredByUserId = null): OutboundOrderExport
    {
        return DB::transaction(function () use ($triggeredByUserId): OutboundOrderExport {
            $startedAt = now();
            $batchReference = 'EXP-'.$startedAt->format('YmdHis').'-'.strtoupper(Str::random(6));

            $orders = SalesOrder::query()
                ->where('origin', OrderOrigin::PORTAL)
                ->where('erp_sync_state', ErpSyncState::PENDING)
                ->whereNull('last_exported_at')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($orders->isEmpty()) {
                return OutboundOrderExport::query()->create([
                    'batch_reference' => $batchReference,
                    'format' => 'csv',
                    'status' => 'empty',
                    'disk' => 'local',
                    'order_count' => 0,
                    'triggered_by_user_id' => $triggeredByUserId,
                    'started_at' => $startedAt,
                    'completed_at' => now(),
                ]);
            }

            $orders->load(['account', 'lines.product']);

            $csv = $this->buildCsv($orders);
            $checksum = hash('sha256', $csv);
            $disk = 'local';
            $filePath = "integration/out/{$batchReference}.csv";

            Storage::disk($disk)->put($filePath, $csv);

            $export = OutboundOrderExport::query()->create([
                'batch_reference' => $batchReference,
                'format' => 'csv',
                'status' => 'completed',
                'disk' => $disk,
                'file_path' => $filePath,
                'checksum_sha256' => $checksum,
                'order_count' => $orders->count(),
                'triggered_by_user_id' => $triggeredByUserId,
                'started_at' => $startedAt,
                'completed_at' => now(),
            ]);

            $exportedAt = now();

            foreach ($orders as $order) {
                OutboundOrderExportItem::query()->create([
                    'outbound_order_export_id' => $export->getKey(),
                    'sales_order_id' => $order->getKey(),
                    'status' => 'exported',
                ]);

                $order->update([
                    'last_exported_at' => $exportedAt,
                    'outbound_export_count' => $order->outbound_export_count + 1,
                ]);
            }

            $this->auditLog->handle(
                event: 'order.exported',
                actorId: $triggeredByUserId,
                actorType: $triggeredByUserId !== null ? 'user' : 'scheduler',
                subject: $export,
                metadata: [
                    'batch_reference' => $batchReference,
                    'order_count' => $orders->count(),
                    'checksum_sha256' => $checksum,
                    'file_path' => $filePath,
                ],
            );

            return $export;
        }, 3);
    }

    /**
     * @param  Collection<int, SalesOrder>  $orders
     */
    private function buildCsv($orders): string
    {
        $handle = fopen('php://temp', 'r+');

        if ($handle === false) {
            throw new RuntimeException('Unable to open temporary stream for outbound CSV export.');
        }

        fputcsv($handle, [
            'order_number',
            'order_date',
            'account_external_id',
            'account_number',
            'currency',
            'total_amount',
            'customer_reference',
            'line_number',
            'sku',
            'product_external_id',
            'quantity',
            'unit_price',
            'line_total',
            'unit_of_measure',
        ]);

        foreach ($orders as $order) {
            foreach ($order->lines->sortBy('id') as $line) {
                fputcsv($handle, [
                    $order->order_number,
                    $order->order_date->format('Y-m-d'),
                    $order->account?->external_id ?? '',
                    $order->account?->account_number ?? '',
                    $order->currency ?? 'GBP',
                    (string) $line->total_price !== '' ? (string) $order->total_amount : '0.00',
                    $order->customer_reference ?? '',
                    $line->line_number ?? '',
                    $line->sku ?? $line->product?->sku ?? '',
                    $line->product?->external_id ?? '',
                    (string) $line->quantity,
                    (string) $line->unit_price,
                    (string) $line->total_price,
                    $line->unit_of_measure ?? '',
                ]);
            }
        }

        rewind($handle);
        $contents = stream_get_contents($handle);
        fclose($handle);

        return $contents !== false ? $contents : '';
    }
}
