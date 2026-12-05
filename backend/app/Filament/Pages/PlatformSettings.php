<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/** Platform switches and the fare tariff. Fares are typed in shekels, stored in agorot. */
class PlatformSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?string $navigationLabel = 'הגדרות';

    protected static ?string $title = 'הגדרות הפלטפורמה';

    protected static ?string $slug = 'settings';

    protected static ?int $navigationSort = 9;

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(): void
    {
        $fare = array_merge(config('rides.fare'), (array) Setting::get('fare', []));

        $this->form->fill([
            'private_drivers_enabled' => (bool) Setting::get('private_drivers_enabled', false),
            'login_code_required' => (bool) Setting::get('login_code_required', true),
            'base' => $fare['base'] / 100,
            'per_km' => $fare['per_km'] / 100,
            'per_minute' => $fare['per_minute'] / 100,
            'minimum' => $fare['minimum'] / 100,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('כניסה לאפליקציות')
                    ->description('כשהקוד כבוי, כל מי שמקליד מספר טלפון נכנס מיד לחשבון של המספר הזה, בלי אימות. מתאים רק לבדיקות, עד שיחובר שירות SMS.')
                    ->schema([
                        Toggle::make('login_code_required')->label('לדרוש קוד אימות בכניסה'),
                    ]),
                Section::make('נהגים פרטיים')
                    ->description('היום הסעה בתשלום ברכב פרטי אסורה בישראל. להפעיל רק אחרי ש"חוק אובר" ייכנס לתוקף.')
                    ->schema([
                        Toggle::make('private_drivers_enabled')->label('נהגים פרטיים מקבלים נסיעות'),
                    ]),
                Section::make('תעריף')
                    ->description('בשקלים. מוניות מורשות כפופות לתעריף של משרד התחבורה.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('base')->label('פתיחה')->numeric()->minValue(0)->prefix('₪')->required(),
                        TextInput::make('per_km')->label('לקילומטר')->numeric()->minValue(0)->prefix('₪')->required(),
                        TextInput::make('per_minute')->label('לדקה')->numeric()->minValue(0)->prefix('₪')->required(),
                        TextInput::make('minimum')->label('מינימום לנסיעה')->numeric()->minValue(0)->prefix('₪')->required(),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([Action::make('save')->label('שמירה')->submit('save')]),
                ]),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();

        Setting::put('private_drivers_enabled', (bool) $data['private_drivers_enabled']);
        Setting::put('login_code_required', (bool) $data['login_code_required']);
        Setting::put('fare', [
            'base' => (int) round($data['base'] * 100),
            'per_km' => (int) round($data['per_km'] * 100),
            'per_minute' => (int) round($data['per_minute'] * 100),
            'minimum' => (int) round($data['minimum'] * 100),
        ]);

        Notification::make()->title('ההגדרות נשמרו')->success()->send();
    }
}
