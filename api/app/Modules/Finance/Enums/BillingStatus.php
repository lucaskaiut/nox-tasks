<?php

namespace App\Modules\Finance\Enums;

enum BillingStatus: string
{
    case PENDING = 'pending';
    case SENT = 'sent';
    case PAID = 'paid';
    case OVERDUE = 'overdue';

    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'Pendente',
            self::SENT => 'Enviada',
            self::PAID => 'Paga',
            self::OVERDUE => 'Vencida',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
