<?php

namespace App\Filament\Resources\DriverCharges;

use App\Filament\Resources\DriverCharges\Pages\ListDriverCharges;
use App\Models\Driver;
use App\Models\DriverCharge;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** Every charge and payment in the drivers' accounts with the platform. */
class DriverChargeResource extends Resource
{
    protected static ?string $model = DriverCharge::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $navigationLabel = 'גבייה מנהגים';

    protected static ?string $modelLabel = 'חיוב';

    protected static ?string $pluralModelLabel = 'גבייה מנהגים';

    protected static ?string $slug = 'driver-billing';

    protected static ?int $navigationSort = 3;

    public static function shekels(?int $agorot): string
    {
        $agorot = (int) $agorot;

        return ($agorot < 0 ? '−' : '').'₪'.number_format(abs($agorot) / 100, 2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with('driver.user'))
            ->columns([
                TextColumn::make('created_at')->label('מתי')->dateTime('d/m/Y H:i', 'Asia/Jerusalem')->sortable(),
                TextColumn::make('driver.user.name')->label('נהג')->searchable()
                    ->description(fn (DriverCharge $c) => $c->driver?->user?->phone),
                TextColumn::make('type')->label('סוג')->badge()
                    ->formatStateUsing(fn ($state) => DriverCharge::TYPES[$state] ?? $state)
                    ->color(fn ($state) => match ($state) { 'payment' => 'success', 'adjustment' => 'gray', default => 'warning' }),
                TextColumn::make('amount')->label('סכום')
                    ->formatStateUsing(fn ($state) => self::shekels($state))
                    ->color(fn ($state) => $state < 0 ? 'success' : 'danger')
                    ->summarize(Sum::make()->label('סה״כ חוב')->formatStateUsing(fn ($state) => self::shekels((int) $state))),
                TextColumn::make('note')->label('פרטים')->wrap()->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('driver_id')->label('נהג')->searchable()
                    ->options(fn () => Driver::with('user')->get()->mapWithKeys(fn (Driver $d) => [$d->id => trim("{$d->user?->name} {$d->user?->phone}")])),
                SelectFilter::make('type')->label('סוג')->options(DriverCharge::TYPES),
            ]);
    }

    public static function canCreate(): bool
    {
        return false; // charges come from rides and the monthly run; payments from the drivers list
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDriverCharges::route('/'),
        ];
    }
}
