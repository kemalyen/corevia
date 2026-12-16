<?php

namespace App\Filament\Resources\AuditLogs\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class AuditLogInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Audit Event')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('event')->badge(),
                        TextEntry::make('created_at')->dateTime(),
                        TextEntry::make('actor_type')->badge(),
                        TextEntry::make('actor.name')->label('Actor')->placeholder('System'),
                        TextEntry::make('account.name')->label('Account')->placeholder('—'),
                        TextEntry::make('correlation_id')->placeholder('—'),
                        TextEntry::make('subject_type')->placeholder('—'),
                        TextEntry::make('subject_id')->placeholder('—'),
                        TextEntry::make('ip_address')->label('IP Address')->placeholder('—'),
                        TextEntry::make('user_agent')->label('User Agent')->placeholder('—')->columnSpanFull(),
                    ])
                    ->columnSpanFull(),
                Section::make('Metadata')
                    ->schema([
                        TextEntry::make('metadata')
                            ->label('')
                            ->formatStateUsing(fn (mixed $state): string => json_encode($state ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '{}')
                            ->prose()
                            ->columnSpanFull(),
                    ])
                    ->columnSpanFull(),
            ]);
    }
}
