<?php

namespace App\Filament\Resources\Rides\Tables;

use App\Enums\Labels;
use App\Models\Ride;
use App\Services\Rides\RideService;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class RidesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->poll('10s')
            ->columns([
                TextColumn::make('id')->label('#')->sortable(),
                TextColumn::make('status')->label('סטטוס')
                    ->formatStateUsing(fn ($state) => Labels::RIDE_STATUS[Labels::value($state)] ?? $state)
                    ->badge()
                    ->color(fn ($state) => Labels::RIDE_STATUS_COLOR[Labels::value($state)] ?? 'gray'),
                TextColumn::make('passenger.name')->label('נוסע')
                    ->description(fn (Ride $r) => $r->passenger?->phone ? "\u{2066}{$r->passenger->phone}\u{2069}" : null)
                    ->searchable(['name', 'phone']),
                TextColumn::make('driver.user.name')->label('נהג')
                    ->description(fn (Ride $r) => $r->driver?->plate_number)
                    ->placeholder('—'),
                TextColumn::make('pickup_address')->label('מ')->limit(28)->placeholder('—'),
                TextColumn::make('dropoff_address')->label('אל')->limit(28)->placeholder('—'),
                TextColumn::make('estimated_fare')->label('מחיר')
                    ->formatStateUsing(fn ($state, Ride $r) => Labels::shekels($r->final_fare ?? $state)),
                TextColumn::make('payment_method')->label('תשלום')
                    ->formatStateUsing(fn ($state) => ['cash' => 'מזומן', 'bit' => 'ביט', 'card' => 'כרטיס'][Labels::value($state)] ?? Labels::value($state)),
                TextColumn::make('agreed_fare')->label('מחיר שסוכם')
                    ->formatStateUsing(fn ($state) => $state ? Labels::shekels($state) : null)->placeholder('—'),
                TextColumn::make('scheduled_at')->label('מתוכננת ל')->dateTime('d/m H:i', 'Asia/Jerusalem')->placeholder('מיידית')->sortable(),
                TextColumn::make('created_at')->label('נוצרה')->dateTime('d/m H:i', 'Asia/Jerusalem')->sortable(),
                TextColumn::make('cancel_reason')->label('סיבת ביטול')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label('סטטוס')->options(Labels::RIDE_STATUS),
                Filter::make('active')->label('פעילות עכשיו')
                    ->query(fn (Builder $q) => $q->whereIn('status', Ride::ACTIVE_STATUSES)),
                Filter::make('today')->label('היום')
                    ->query(fn (Builder $q) => $q->where('created_at', '>=', now('Asia/Jerusalem')->startOfDay())),
            ])
            ->recordActions([
                Action::make('cancel')
                    ->label('ביטול')
                    ->icon('heroicon-o-x-mark')
                    ->color('danger')
                    ->visible(fn (Ride $r) => in_array(Labels::value($r->status), ['searching', 'accepted', 'arrived'], true))
                    ->schema([TextInput::make('reason')->label('סיבה')->required()])
                    ->action(function (Ride $record, array $data) {
                        app(RideService::class)->cancel($record, 'admin', $data['reason']);
                        Notification::make()->title('הנסיעה בוטלה')->send();
                    }),
            ]);
    }
}
