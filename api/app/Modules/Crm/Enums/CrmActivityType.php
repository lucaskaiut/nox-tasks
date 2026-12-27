<?php

namespace App\Modules\Crm\Enums;

enum CrmActivityType: string
{
    case NOTE = 'note';
    case CALL = 'call';
    case EMAIL = 'email';
    case MEETING = 'meeting';
    case WHATSAPP = 'whatsapp';
    case STAGE_CHANGED = 'stage_changed';
    case CONVERTED = 'converted';
    case FOLLOW_UP = 'follow_up';
    case SYSTEM = 'system';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * @return list<string>
     */
    public static function manualValues(): array
    {
        return [
            self::NOTE->value,
            self::CALL->value,
            self::EMAIL->value,
            self::MEETING->value,
            self::WHATSAPP->value,
        ];
    }
}
