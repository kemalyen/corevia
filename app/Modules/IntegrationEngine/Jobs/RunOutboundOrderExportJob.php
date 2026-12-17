<?php

namespace App\Modules\IntegrationEngine\Jobs;

use App\Modules\IntegrationEngine\Actions\ExportSalesOrdersAction;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RunOutboundOrderExportJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public ?int $triggeredByUserId = null)
    {
        $this->onQueue((string) config('integration.queue', 'integrations'));
    }

    public function handle(ExportSalesOrdersAction $action): void
    {
        $action->handle($this->triggeredByUserId);
    }
}
