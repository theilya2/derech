<?php

namespace App\Filament\Resources\Drivers\Schemas;

use App\Enums\Labels;
use App\Models\Driver;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\ImageEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class DriverForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Section::make('סטטוס')->columns(2)->schema([
                    Select::make('status')->label('סטטוס')->options(Labels::DRIVER_STATUS)->required(),
                    Select::make('type')->label('סוג נהג')->options(Labels::DRIVER_TYPE)->required(),
                    TextInput::make('driver_number')->label('מספר נהג (קבוע)')->disabled()->dehydrated(false)
                        ->visible(fn (?Driver $record) => $record?->driver_number !== null),
                    Textarea::make('admin_note')->label('הערה לנהג')->columnSpanFull(),
                ])->columnSpanFull(),
                Section::make('רישיונות')->schema([
                    TextInput::make('id_number')->label('תעודת זהות'),
                    TextInput::make('license_number')->label('רישיון נהיגה'),
                    DatePicker::make('license_issued_at')->label('תאריך הוצאת רישיון')->native(false)->displayFormat('d/m/Y'),
                    TextInput::make('taxi_license_number')->label('רישיון מונית'),
                    DatePicker::make('insurance_expires_at')->label('ביטוח בתוקף עד')->native(false)->displayFormat('d/m/Y'),
                ]),
                Section::make('צילומי רישיון נהיגה')->columns(2)->schema([
                    ImageEntry::make('license_front_path')->label('צד קדמי')->disk('local')->visibility('private')
                        ->imageHeight(220)->placeholder('לא הועלה')->openUrlInNewTab(),
                    ImageEntry::make('license_back_path')->label('צד אחורי')->disk('local')->visibility('private')
                        ->imageHeight(220)->placeholder('לא הועלה')->openUrlInNewTab(),
                ])->columnSpanFull(),
                Section::make('רכב')->schema([
                    TextInput::make('vehicle_make')->label('יצרן'),
                    TextInput::make('vehicle_model')->label('דגם'),
                    TextInput::make('vehicle_color')->label('צבע'),
                    TextInput::make('vehicle_year')->label('שנה')->numeric(),
                    TextInput::make('plate_number')->label('מספר רכב'),
                ]),
            ]);
    }
}
