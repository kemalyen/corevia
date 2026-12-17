<?php

namespace App\Filament\Resources\OutboundOrderExports;

use App\Filament\Resources\OutboundOrderExports\Pages\ListOutboundOrderExports;
use App\Filament\Resources\OutboundOrderExports\Tables\OutboundOrderExportsTable;
use App\Modules\IntegrationEngine\Models\OutboundOrderExport;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class OutboundOrderExportResource extends Resource
{
    protected static ?string $model = OutboundOrderExport::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUpTray;

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'Outbound Exports';

    protected static ?string $modelLabel = 'outbound export';

    protected static ?string $pluralModelLabel = 'outbound exports';

    protected static ?int $navigationSort = 105;

    public static function table(Table $table): Table
    {
        return OutboundOrderExportsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOutboundOrderExports::route('/'),
        ];
    }
}
