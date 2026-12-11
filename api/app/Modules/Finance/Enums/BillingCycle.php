<?php

namespace App\Modules\Finance\Enums;

enum BillingCycle: string
{
    case WEEKLY = 'weekly';
    case MONTHLY = 'monthly';
    case QUARTERLY = 'quarterly';
    case SEMIANNUAL = 'semiannual';
    case YEARLY = 'yearly';
    case ONE_TIME = 'one_time';

    public function label(): string
    {
        return match ($this) {
            self::WEEKLY => 'Semanal',
            self::MONTHLY => 'Mensal',
            self::QUARTERLY => 'Trimestral',
            self::SEMIANNUAL => 'Semestral',
            self::YEARLY => 'Anual',
            self::ONE_TIME => 'Avulso',
        };
    }

    public function monthlyFactor(): float
    {
        return match ($this) {
            self::WEEKLY => 52.0 / 12.0,
            self::MONTHLY => 1.0,
            self::QUARTERLY => 1.0 / 3.0,
            self::SEMIANNUAL => 1.0 / 6.0,
            self::YEARLY => 1.0 / 12.0,
            self::ONE_TIME => 0.0,
        };
    }

    public function toRecurrenceFrequency(): ?RecurrenceFrequency
    {
        return match ($this) {
            self::WEEKLY => RecurrenceFrequency::WEEKLY,
            self::MONTHLY => RecurrenceFrequency::MONTHLY,
            self::QUARTERLY => RecurrenceFrequency::QUARTERLY,
            self::SEMIANNUAL => RecurrenceFrequency::SEMIANNUAL,
            self::YEARLY => RecurrenceFrequency::YEARLY,
            self::ONE_TIME => null,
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
