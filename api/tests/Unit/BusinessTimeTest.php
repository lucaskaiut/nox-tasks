<?php

namespace Tests\Unit;

use App\Modules\Crm\Support\BusinessTime;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BusinessTimeTest extends TestCase
{
    #[DataProvider('times')]
    public function test_moves_to_the_next_business_hour(string $at, string $expected): void
    {
        $zone = 'America/Sao_Paulo';
        $this->assertSame($expected, BusinessTime::next(CarbonImmutable::parse($at, $zone))->setTimezone($zone)->format('Y-m-d H:i'));
    }

    /** @return array<string, array{string, string}> */
    public static function times(): array
    {
        return [
            'dentro do horário' => ['2026-12-30 14:20', '2026-12-30 14:20'],
            'cedo' => ['2026-12-30 07:00', '2026-12-30 09:00'],
            'noite, véspera de ano novo' => ['2026-12-31 18:00', '2027-01-04 09:00'],
            'sábado' => ['2027-01-09 11:00', '2027-01-11 09:00'],
            'carnaval' => ['2027-02-08 11:00', '2027-02-10 09:00'],
            'sexta-feira santa' => ['2027-03-26 11:00', '2027-03-29 09:00'],
            'corpus christi' => ['2027-05-27 11:00', '2027-05-28 09:00'],
        ];
    }
}
