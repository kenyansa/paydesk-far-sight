<?php

namespace App\Modules\Notifications\Enums;

/**
 * Notification channels. Only `mail` is used: receipts are email only.
 */
enum NotificationChannel: string
{
    case Mail = 'mail';
    case Sms = 'sms';

    /**
     * All backing values, e.g. for validation rules.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
