<?php

namespace App\Filament\Resources\Users\Tables;

use App\Enums\Labels;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('name')->label('שם')->searchable()->placeholder('—'),
                TextColumn::make('phone')->label('טלפון')->searchable()->extraAttributes(['dir' => 'ltr']),
                TextColumn::make('role')->label('תפקיד')
                    ->formatStateUsing(fn ($state) => Labels::ROLE[Labels::value($state)] ?? $state)
                    ->badge()->color('gray'),
                TextColumn::make('rating_avg')->label('דירוג')->numeric(1)->placeholder('—'),
                TextColumn::make('rides_count')->label('נסיעות')->counts('rides')->sortable(),
                TextColumn::make('blocked_at')->label('חסום')->since()->placeholder('—')->color('danger'),
                TextColumn::make('created_at')->label('הצטרף')->date('d/m/Y')->sortable(),
            ])
            ->filters([
                SelectFilter::make('role')->label('תפקיד')->options(Labels::ROLE),
                TernaryFilter::make('blocked_at')->label('חסום')->nullable(),
            ])
            ->recordActions([
                Action::make('block')
                    ->label(fn (User $u) => $u->isBlocked() ? 'שחרור חסימה' : 'חסימה')
                    ->icon('heroicon-o-no-symbol')
                    ->color(fn (User $u) => $u->isBlocked() ? 'gray' : 'danger')
                    ->hidden(fn (User $u) => $u->id === auth()->id())
                    ->requiresConfirmation()
                    ->action(function (User $record) {
                        $blocking = ! $record->isBlocked();
                        $record->forceFill(['blocked_at' => $blocking ? now() : null])->save();
                        if ($blocking) {
                            $record->tokens()->delete();
                            $record->driver?->forceFill(['is_online' => false])->save();
                        }
                        Notification::make()->title($blocking ? 'המשתמש נחסם' : 'החסימה הוסרה')->send();
                    }),
                // Forgotten password: a new one-time password to read out to the user over the phone.
                Action::make('resetPassword')
                    ->label('איפוס סיסמה')
                    ->icon('heroicon-o-key')
                    ->color('warning')
                    ->hidden(fn (User $u) => $u->id === auth()->id())
                    ->requiresConfirmation()
                    ->modalDescription('תיווצר סיסמה חדשה, והמשתמש יתנתק מכל המכשירים. ודאו קודם שזה באמת בעל המספר (למשל, שהוא מתקשר מהמספר הזה).')
                    ->action(function (User $record) {
                        $password = (string) random_int(1000000000, 9999999999);
                        $record->update(['password' => $password]);
                        $record->tokens()->delete();
                        Notification::make()
                            ->title('הסיסמה החדשה: '.$password)
                            ->body('מסרו אותה למשתמש, ובקשו ממנו להחליף אותה באפליקציה (בתפריט: שינוי סיסמה).')
                            ->persistent()
                            ->success()
                            ->send();
                    }),
                EditAction::make()->label('עריכה'),
            ]);
    }
}
