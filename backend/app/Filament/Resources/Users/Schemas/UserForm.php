<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Enums\Labels;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('שם'),
            TextInput::make('phone')->label('טלפון')->disabled(),
            TextInput::make('email')->label('אימייל')->email()
                ->helperText('נדרש רק למנהלים, לכניסה לפאנל'),
            Select::make('role')->label('תפקיד')->options(Labels::ROLE)->required(),
            TextInput::make('password')->label('סיסמה חדשה')->password()->revealable()->minLength(8)
                ->dehydrated(fn ($state) => filled($state))
                ->helperText('השאר ריק כדי לא לשנות'),
        ]);
    }
}
