<?php

namespace App\Filament\Resources\OutboundOrderExports\Pages;

use App\Filament\Resources\OutboundOrderExports\OutboundOrderExportResource;
use App\Models\User;
use App\Modules\IntegrationEngine\Jobs\RunOutboundOrderExportJob;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Gate;

class ListOutboundOrderExports extends ListRecords
{
    protected static string $resource = OutboundOrderExportResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('runExport')
                ->label('Run Export')
                ->visible(fn (): bool => Gate::allows('create', OutboundOrderExportResource::getModel()))
                ->action(function (): void {
                    $user = auth()->user();
                    $userId = $user instanceof User ? $user->getKey() : null;

                    RunOutboundOrderExportJob::dispatch($userId);

                    Notification::make()
                        ->title('Outbound order export queued')
                        ->success()
                        ->send();
                }),
        ];
    }
}
