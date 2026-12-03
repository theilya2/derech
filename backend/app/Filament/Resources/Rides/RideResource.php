<?php

namespace App\Filament\Resources\Rides;

use App\Filament\Resources\Rides\Pages\ListRides;
use App\Filament\Resources\Rides\Tables\RidesTable;
use App\Models\Ride;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class RideResource extends Resource
{
    protected static ?string $model = Ride::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMap;

    protected static ?string $modelLabel = 'נסיעה';

    protected static ?string $pluralModelLabel = 'נסיעות';

    protected static ?int $navigationSort = 2;

    public static function getNavigationBadge(): ?string
    {
        $active = Ride::whereIn('status', Ride::ACTIVE_STATUSES)->count();

        return $active ? (string) $active : null;
    }

    public static function table(Table $table): Table
    {
        return RidesTable::configure($table);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRides::route('/'),
        ];
    }
}
