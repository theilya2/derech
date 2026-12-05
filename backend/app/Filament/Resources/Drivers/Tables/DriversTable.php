<?php

namespace App\Filament\Resources\Drivers\Tables;

use App\Enums\Labels;
use App\Models\Driver;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class DriversTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('user.name')->label('שם')->searchable(),
                TextColumn::make('user.phone')->label('טלפון')->searchable()->extraAttributes(['dir' => 'ltr']),
                TextColumn::make('type')->label('סוג')
                    ->formatStateUsing(fn ($state) => Labels::DRIVER_TYPE[Labels::value($state)] ?? $state)
                    ->badge()->color('gray'),
                TextColumn::make('status')->label('סטטוס')
                    ->formatStateUsing(fn ($state) => Labels::DRIVER_STATUS[Labels::value($state)] ?? $state)
                    ->badge()
                    ->color(fn ($state) => Labels::DRIVER_STATUS_COLOR[Labels::value($state)] ?? 'gray'),
                IconColumn::make('is_online')->label('מחובר')->boolean(),
                TextColumn::make('warnings_count')->label('אזהרות')->badge()
                    ->color(fn (int $state) => $state > 0 ? 'danger' : 'gray')->sortable(),
                TextColumn::make('plate_number')->label('מספר רכב')->searchable(),
                TextColumn::make('vehicle_model')->label('רכב')
                    ->formatStateUsing(fn ($state, Driver $record) => trim("{$record->vehicle_make} {$record->vehicle_model}"))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('user.rating_avg')->label('דירוג')->numeric(1),
                TextColumn::make('insurance_expires_at')->label('ביטוח עד')->date('d/m/Y')
                    ->color(fn ($state) => $state && $state->isBefore(now()->addDays(30)) ? 'danger' : null)
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label('נרשם')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('סטטוס')->options(Labels::DRIVER_STATUS),
                SelectFilter::make('type')->label('סוג')->options(Labels::DRIVER_TYPE),
                TernaryFilter::make('is_online')->label('מחובר'),
            ])
            ->recordActions([
                Action::make('approve')
                    ->label('אישור')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (Driver $record) => $record->status->value !== 'approved')
                    ->requiresConfirmation()
                    ->modalHeading('לאשר את הנהג?')
                    ->modalDescription('ודא שבדקת רישיון נהיגה, רישיון מונית וביטוח בתוקף.')
                    ->action(function (Driver $record) {
                        $record->forceFill(['status' => 'approved', 'approved_at' => now(), 'admin_note' => null, 'warnings_count' => 0])->save();
                        Notification::make()->title('הנהג אושר')->success()->send();
                    }),
                ActionGroup::make([
                    Action::make('reject')
                        ->label('דחייה')
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->visible(fn (Driver $record) => $record->status->value === 'pending')
                        ->schema([Textarea::make('note')->label('סיבה (הנהג יראה אותה)')->required()])
                        ->action(function (Driver $record, array $data) {
                            $record->forceFill(['status' => 'rejected', 'admin_note' => $data['note'], 'is_online' => false])->save();
                            Notification::make()->title('הבקשה נדחתה')->send();
                        }),
                    Action::make('suspend')
                        ->label('השעיה')
                        ->icon('heroicon-o-no-symbol')
                        ->color('danger')
                        ->visible(fn (Driver $record) => $record->status->value === 'approved')
                        ->schema([Textarea::make('note')->label('סיבה (הנהג יראה אותה)')->required()])
                        ->action(function (Driver $record, array $data) {
                            $record->forceFill(['status' => 'suspended', 'admin_note' => $data['note'], 'is_online' => false])->save();
                            Notification::make()->title('הנהג הושעה')->send();
                        }),
                    EditAction::make()->label('פרטים'),
                ]),
            ]);
    }
}
