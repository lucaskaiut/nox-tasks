<?php

namespace App\Modules\Crm\Support;

final class BrazilianPhone
{
    /**
     * DDD + número, só dígitos (10 ou 11), ou null se não for um telefone brasileiro com DDD.
     * Celular antigo sem o nono dígito é completado, para o mesmo número ter sempre a mesma chave.
     */
    public static function key(?string $phone): ?string
    {
        $digits = ltrim(preg_replace('/\D+/', '', (string) $phone) ?? '', '0');

        if (strlen($digits) >= 12 && str_starts_with($digits, '55')) {
            $digits = ltrim(substr($digits, 2), '0');
        }

        if (preg_match('/^([1-9][1-9])([6-9]\d{7})$/', $digits, $m)) {
            return $m[1].'9'.$m[2];
        }

        return preg_match('/^[1-9][1-9](9\d{8}|[2-5]\d{7})$/', $digits) ? $digits : null;
    }
}
