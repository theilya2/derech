# דרך

פלטפורמה להזמנת נסיעות בישראל: אפליקציית נוסע, אפליקציית נהג ופאנל ניהול.

Ride-hailing platform for Israel (Hebrew first): passenger app, driver app and admin panel.

## מבנה

| תיקייה | מה יש בה |
| --- | --- |
| `backend/` | שרת Laravel: API לאפליקציות, שיבוץ נהגים, תמחור, עדכונים חיים (Reverb), פאנל ניהול (Filament) |
| `mobile/` | אפליקציית נוסע ונהג ב-React Native (בהמשך) |

## הרצה מקומית

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve          # API ב-http://localhost:8000/api/v1
php artisan reverb:start   # WebSockets
php artisan schedule:work  # מעביר הצעות שלא נענו לנהג הבא
php artisan test
```

בלי מפתח Google Maps, המרחק והזמן מוערכים בקו אוויר. קוד ה-SMS נכתב ללוג (`storage/logs/laravel.log`) עד שמחברים ספק SMS.

## החלטות מוצר

- תמיכה בשני סוגי נהגים: מוניות מורשות (`taxi`) ונהגים פרטיים (`private`).
- נהגים פרטיים מקבלים נסיעות רק כשההגדרה `private_drivers_enabled` פעילה. היא כבויה עד ש"חוק אובר" יעבור, כי היום הסעה בתשלום ברכב פרטי אסורה.
- כסף נשמר באגורות (מספרים שלמים).
