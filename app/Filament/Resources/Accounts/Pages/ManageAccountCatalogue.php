<?php

namespace App\Filament\Resources\Accounts\Pages;

use App\Enums\AccountProductAccessMode;
use App\Filament\Resources\Accounts\AccountResource;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class ManageAccountCatalogue extends EditRecord
{
    protected static string $resource = AccountResource::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static ?string $navigationLabel = 'Catalogue Access';

    protected static ?string $title = 'Manage Catalogue Access';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Vendor catalogue access')
                    ->description('Overrides and grants are admin-managed. Category access follows the current hierarchy, so moving categories or products changes access immediately.')
                    ->schema([
                        Select::make('product_access_mode')
                            ->options(AccountProductAccessMode::class)
                            ->default(AccountProductAccessMode::RESTRICTED->value)
                            ->required()
                            ->live(),
                        Select::make('permittedProducts')
                            ->relationship('permittedProducts', 'name')
                            ->getOptionLabelFromRecordUsing(fn ($record): string => "{$record->sku} — {$record->name}")
                            ->searchable(['sku', 'name'])
                            ->multiple()
                            ->helperText('Individual grants are combined with category grants.'),
                        Select::make('permittedProductCategories')
                            ->relationship('permittedProductCategories', 'name')
                            ->searchable()
                            ->multiple()
                            ->helperText('A category grant includes products assigned to that category and all current descendants.'),
                    ])
                    ->columns(1)
                    ->columnSpanFull(),
            ]);
    }
}
