<?php

namespace App\Modules\Finance\Enums;

enum RecurrenceFrequency: string
{
    case WEEKLY = 'weekly';
    case MONTHLY = 'monthly';
    case QUARTERLY = 'quarterly';
    case SEMIANNUAL = 'semiannual';
    case YEARLY = 'yearly';

    public function label(): string
    {
        return match ($this) {
            self::WEEKLY => 'Semanal',
            self::MONTHLY => 'Mensal',
            self::QUARTERLY => 'Trimestral',
            self::SEMIANNUAL => 'Semestral',
            self::YEARLY => 'Anual',
        };
    }

    public function isWeekly(): bool
    {
        return $this === self::WEEKLY;
    }

    public function intervalMonths(): ?int
    {
        return match ($this) {
            self::WEEKLY => null,
            self::MONTHLY => 1,
            self::QUARTERLY => 3,
            self::SEMIANNUAL => 6,
            self::YEARLY => 12,
        };
    }

    public function monthlyFactor(): float
    {
        return match ($this) {
            self::WEEKLY => 52.0 / 12.0,
            default => 1.0 / $this->intervalMonths(),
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
