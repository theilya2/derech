<?php

namespace App\Enums;

/** Hebrew labels and badge colors for the admin panel. */
final class Labels
{
    public const DRIVER_STATUS = [
        'pending' => 'ממתין לאישור',
        'approved' => 'מאושר',
        'rejected' => 'נדחה',
        'suspended' => 'מושעה',
    ];

    public const DRIVER_STATUS_COLOR = [
        'pending' => 'warning',
        'approved' => 'success',
        'rejected' => 'danger',
        'suspended' => 'gray',
    ];

    public const DRIVER_TYPE = [
        'taxi' => 'מונית מורשית',
        'private' => 'רכב פרטי',
    ];

    public const RIDE_STATUS = [
        'searching' => 'מחפש נהג',
        'scheduled' => 'מתוכננת',
        'accepted' => 'נהג בדרך',
        'arrived' => 'נהג הגיע',
        'in_progress' => 'בנסיעה',
        'completed' => 'הסתיימה',
        'cancelled' => 'בוטלה',
        'no_driver' => 'לא נמצא נהג',
    ];

    public const RIDE_STATUS_COLOR = [
        'searching' => 'warning',
        'scheduled' => 'info',
        'accepted' => 'info',
        'arrived' => 'info',
        'in_progress' => 'primary',
        'completed' => 'success',
        'cancelled' => 'gray',
        'no_driver' => 'danger',
    ];

    public const ROLE = [
        'passenger' => 'נוסע',
        'driver' => 'נהג',
        'admin' => 'מנהל',
    ];

    public static function shekels(?int $agorot): ?string
    {
        if ($agorot === null) {
            return null;
        }
        $value = $agorot / 100;

        return '₪'.(fmod($value, 1.0) === 0.0 ? number_format($value, 0) : number_format($value, 2));
    }

    public static function value(mixed $state): ?string
    {
        return $state instanceof \BackedEnum ? (string) $state->value : ($state === null ? null : (string) $state);
    }
}
