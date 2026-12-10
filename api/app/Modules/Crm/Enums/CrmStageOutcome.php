<?php

namespace App\Modules\Crm\Enums;

enum CrmStageOutcome: string
{
    case OPEN = 'open';
    case QUALIFIED = 'qualified';
    case WON = 'won';
    case LOST = 'lost';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
