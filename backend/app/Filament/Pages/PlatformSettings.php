<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use App\Services\Billing\DriverBilling;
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
            'bid_radius_km' => (float) Setting::get('bid_radius_km', config('rides.bid_radius_km')),
            'bid_window_s' => (int) Setting::get('bid_window_s', config('rides.bid_window_s')),
            'breach_cancel_after_min' => \App\Services\Rides\DriverBreach::cancelAfterMin(),
            'breach_late_min' => \App\Services\Rides\DriverBreach::lateMin(),
            'breach_warnings_to_suspend' => \App\Services\Rides\DriverBreach::warningsToSuspend(),
            'schedule_lock_hours' => \App\Services\Rides\DriverBreach::scheduleLockHours(),
            'driver_billing_enabled' => DriverBilling::enabled(),
            'driver_subscription' => DriverBilling::subscription() / 100,
            'driver_commission_percent' => DriverBilling::commissionPercent(),
            'driver_debt_limit' => DriverBilling::debtLimit() / 100,
            'driver_pay_instructions' => DriverBilling::payInstructions(),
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
                Section::make('הצעות מחיר מנהגים')
                    ->description('כל נהג בוחר באפליקציה אם לקבל את כל הנסיעות או רק ברדיוס שלו. הרדיוס כאן הוא ברירת המחדל לנהגים שעוד לא בחרו (0 = כל הנסיעות). הזמנה מראש נשלחת תמיד לכל הנהגים.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('bid_radius_km')->label('רדיוס ברירת מחדל (0 = ללא הגבלה)')->numeric()->minValue(0)->maxValue(500)->step(0.5)->suffix('ק"מ')->required(),
                        TextInput::make('bid_window_s')->label('זמן להצעות בנסיעה מיידית')->numeric()->integer()->minValue(15)->maxValue(600)->suffix('שניות')->required(),
                    ]),
                Section::make('אזהרות והשעיה של נהגים')
                    ->description('נהג שהנוסע בחר בהצעה שלו ומבטל מאוחר, או לא מסמן "הגעתי" בזמן, מקבל אזהרה. אחרי מספר אזהרות החשבון מושעה אוטומטית, ותופיע התראה. אישור מחדש של הנהג מאפס את האזהרות.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('breach_cancel_after_min')->label('ביטול נסיעה מיידית אחרי')->numeric()->integer()->minValue(0)->suffix('דקות')->required(),
                        TextInput::make('breach_late_min')->label('לא סימן "הגעתי" אחרי')->numeric()->integer()->minValue(5)->suffix('דקות')->required(),
                        TextInput::make('breach_warnings_to_suspend')->label('אזהרות עד השעיה')->numeric()->integer()->minValue(1)->maxValue(10)->required(),
                        TextInput::make('schedule_lock_hours')->label('הזמנה מראש: הצעות וביטול עד')->numeric()->integer()->minValue(1)->maxValue(48)->suffix('שעות לפני')->required(),
                    ]),
                Section::make('גבייה מנהגים')
                    ->description('הנוסעים משלמים לנהג ישירות, לכן לכל נהג יש חשבון: המנוי והעמלה נרשמים אצלו כחוב, ואתם רושמים תשלום כשהנהג משלם לכם (בעמוד "נהגים", כפתור "רישום תשלום"). כל עוד הגבייה כבויה לא נרשם שום חיוב. העמלה נרשמת בסוף כל נסיעה. המנוי נרשם ב־1 לכל חודש, החל מהחודש הבא אחרי ההפעלה, ולנהג חדש מהחודש שאחרי האישור שלו.')
                    ->columns(2)
                    ->schema([
                        Toggle::make('driver_billing_enabled')->label('לגבות מנהגים')->columnSpanFull(),
                        TextInput::make('driver_subscription')->label('מנוי חודשי (0 = בלי מנוי)')->numeric()->minValue(0)->prefix('₪')->required(),
                        TextInput::make('driver_commission_percent')->label('עמלה מכל נסיעה (0 = בלי עמלה)')->numeric()->minValue(0)->maxValue(100)->step(0.5)->suffix('%')->required(),
                        TextInput::make('driver_debt_limit')->label('תקרת חוב: מעליה הנהג לא יכול לעבוד (0 = בלי תקרה)')->numeric()->minValue(0)->prefix('₪')->required(),
                        Textarea::make('driver_pay_instructions')->label('איך הנהג משלם לכם (יופיע באפליקציית הנהג)')->placeholder('לדוגמה: העברה בביט למספר ... עם שם הנהג')->rows(3)->maxLength(500)->columnSpanFull(),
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
        Setting::put('bid_radius_km', (float) $data['bid_radius_km']);
        Setting::put('bid_window_s', (int) $data['bid_window_s']);
        foreach (['breach_cancel_after_min', 'breach_late_min', 'breach_warnings_to_suspend', 'schedule_lock_hours'] as $key) {
            Setting::put($key, (int) $data[$key]);
        }
        DriverBilling::setEnabled((bool) $data['driver_billing_enabled']);
        Setting::put('driver_subscription', (int) round($data['driver_subscription'] * 100));
        Setting::put('driver_commission_percent', (float) $data['driver_commission_percent']);
        Setting::put('driver_debt_limit', (int) round($data['driver_debt_limit'] * 100));
        Setting::put('driver_pay_instructions', trim((string) ($data['driver_pay_instructions'] ?? '')));
        Setting::put('fare', [
            'base' => (int) round($data['base'] * 100),
            'per_km' => (int) round($data['per_km'] * 100),
            'per_minute' => (int) round($data['per_minute'] * 100),
            'minimum' => (int) round($data['minimum'] * 100),
        ]);

        Notification::make()->title('ההגדרות נשמרו')->success()->send();
    }
}
