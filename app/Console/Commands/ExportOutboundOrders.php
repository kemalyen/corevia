<?php

namespace App\Console\Commands;

use App\Modules\IntegrationEngine\Actions\ExportSalesOrdersAction;
use App\Modules\IntegrationEngine\Jobs\RunOutboundOrderExportJob;
use Illuminate\Console\Command;

class ExportOutboundOrders extends Command
{
    protected $signature = 'integrations:export-orders {--sync : Run synchronously instead of queueing}';

    protected $description = 'Export eligible portal sales orders to an outbound CSV batch.';

    public function handle(ExportSalesOrdersAction $action): int
    {
        if ($this->option('sync')) {
            $export = $action->handle();
            $this->info("Exported {$export->order_count} order(s) [{$export->batch_reference}] ({$export->status}).");

            return self::SUCCESS;
        }

        RunOutboundOrderExportJob::dispatch();
        $this->info('Outbound order export job dispatched to the integrations queue.');

        return self::SUCCESS;
    }
}
