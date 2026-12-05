<?php

namespace App\Filament\Resources\AdminAlerts;

use App\Filament\Resources\AdminAlerts\Pages\ListAdminAlerts;
use App\Filament\Resources\Drivers\DriverResource;
use App\Models\AdminAlert;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

/** Things that need the admin: e.g. a driver suspended for breaking an agreement. */
class AdminAlertResource extends Resource
{
    protected static ?string $model = AdminAlert::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBellAlert;

    protected static ?string $modelLabel = 'התראה';

    protected static ?string $pluralModelLabel = 'התראות';

    protected static ?int $navigationSort = 0;

    public static function getNavigationBadge(): ?string
    {
        $unread = AdminAlert::whereNull('read_at')->count();

        return $unread ? (string) $unread : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->recordClasses(fn (AdminAlert $a) => $a->read_at ? 'opacity-60' : null)
            ->columns([
                TextColumn::make('created_at')->label('מתי')->dateTime('d/m H:i', 'Asia/Jerusalem')->sortable(),
                TextColumn::make('title')->label('מה קרה')->weight('bold')->wrap(),
                TextColumn::make('body')->label('פרטים')->wrap(),
                TextColumn::make('read_at')->label('טופל')->since()->placeholder('חדש')->color(fn ($state) => $state ? 'gray' : 'danger'),
            ])
            ->filters([
                TernaryFilter::make('read_at')->label('טופל')->nullable()->default(false),
            ])
            ->recordActions([
                Action::make('driver')
                    ->label('לנהג')
                    ->icon('heroicon-o-user')
                    ->visible(fn (AdminAlert $a) => $a->driver_id !== null)
                    ->url(fn (AdminAlert $a) => DriverResource::getUrl('edit', ['record' => $a->driver_id])),
                Action::make('read')
                    ->label('סמן כטופל')
                    ->icon('heroicon-o-check')
                    ->visible(fn (AdminAlert $a) => $a->read_at === null)
                    ->action(function (AdminAlert $record) {
                        $record->forceFill(['read_at' => now()])->save();
                        Notification::make()->title('סומן כטופל')->send();
                    }),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ListAdminAlerts::route('/')];
    }
}
