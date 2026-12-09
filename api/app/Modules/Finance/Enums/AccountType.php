<?php

namespace App\Modules\Finance\Enums;

enum AccountType: string
{
    case CHECKING = 'checking';
    case SAVINGS = 'savings';
    case CASH = 'cash';
    case DIGITAL = 'digital';
    case CREDIT_CARD = 'credit_card';

    public function label(): string
    {
        return match ($this) {
            self::CHECKING => 'Conta corrente',
            self::SAVINGS => 'Poupança',
            self::CASH => 'Caixa',
            self::DIGITAL => 'Conta digital',
            self::CREDIT_CARD => 'Cartão de crédito',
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
