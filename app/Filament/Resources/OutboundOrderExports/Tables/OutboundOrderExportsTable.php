<?php

namespace App\Filament\Resources\OutboundOrderExports\Tables;

use App\Modules\IntegrationEngine\Models\OutboundOrderExport;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OutboundOrderExportsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('batch_reference')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('status')
                    ->badge()
                    ->sortable(),
                TextColumn::make('order_count')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('checksum_sha256')
                    ->label('SHA-256')
                    ->limit(16)
                    ->copyable()
                    ->placeholder('—'),
                TextColumn::make('triggeredBy.name')
                    ->label('Triggered By')
                    ->placeholder('Scheduler')
                    ->sortable(),
                TextColumn::make('completed_at')
                    ->dateTime()
                    ->sortable()
                    ->placeholder('—'),
            ])
            ->recordActions([
                Action::make('download')
                    ->label('Download CSV')
                    ->visible(fn (OutboundOrderExport $record): bool => $record->file_path !== null
                        && Storage::disk($record->disk)->exists($record->file_path))
                    ->action(fn (OutboundOrderExport $record): StreamedResponse => Storage::disk($record->disk)->download((string) $record->file_path)),
            ]);
    }
}
