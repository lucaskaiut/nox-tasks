<?php

namespace App\Modules\Crm\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** Horário em que o SDR pode procurar alguém: dias úteis, das 9h às 18h de Brasília. */
final class BusinessTime
{
    private const TIMEZONE = 'America/Sao_Paulo';

    private const OPENS = 9;

    private const CLOSES = 18;

    private const HOLIDAYS = ['01-01', '04-21', '05-01', '09-07', '10-12', '11-02', '11-15', '11-20', '12-25'];

    /** O próprio horário, se servir, ou a próxima abertura. */
    public static function next(CarbonInterface $at): CarbonImmutable
    {
        $at = CarbonImmutable::instance($at)->setTimezone(self::TIMEZONE);
        if ($at->hour >= self::CLOSES) {
            $at = $at->addDay()->setTime(self::OPENS, 0);
        } elseif ($at->hour < self::OPENS) {
            $at = $at->setTime(self::OPENS, 0);
        }
        while ($at->isWeekend() || self::isHoliday($at)) {
            $at = $at->addDay()->setTime(self::OPENS, 0);
        }

        return $at->utc();
    }

    public static function isOpen(CarbonInterface $at): bool
    {
        return self::next($at)->equalTo($at);
    }

    private static function isHoliday(CarbonImmutable $day): bool
    {
        // Carnaval (segunda e terça), Sexta-feira Santa e Corpus Christi.
        return in_array($day->format('m-d'), self::HOLIDAYS, true)
            || in_array((int) self::easter($day->year)->diffInDays($day->utc()->setDate($day->year, $day->month, $day->day)->startOfDay()), [-48, -47, -2, 60], true);
    }

    /** Algoritmo de Meeus, sem depender da extensão calendar. */
    private static function easter(int $year): CarbonImmutable
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $h = (19 * $a + $b - intdiv($b, 4) - intdiv($b - intdiv($b + 8, 25) + 1, 3) + 15) % 30;
        $l = (32 + 2 * ($b % 4) + 2 * intdiv($c, 4) - $h - $c % 4) % 7;
        $n = $h + $l - 7 * intdiv($a + 11 * $h + 22 * $l, 451) + 114;

        return CarbonImmutable::create($year, intdiv($n, 31), $n % 31 + 1, 0, 0, 0, 'UTC');
    }
}
