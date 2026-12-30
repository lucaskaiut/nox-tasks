<?php

namespace App\Modules\Crm\Enums;

/** Follow-ups criados pelo SDR. Os de uma pessoa não têm tipo. */
enum SdrFollowUpKind: string
{
    case SAME_DAY = 'same_day';
    case THREE_DAYS = 'three_days';
    case SEVEN_DAYS = 'seven_days';
    /** O lead disse quando quer ser chamado. */
    case AGREED = 'agreed';
    /** Acabaram as tentativas: uma pessoa decide o que fazer. */
    case DECISION = 'decision';

    /** @return list<self> Os que o SDR envia. */
    public static function sendable(): array
    {
        return [self::SAME_DAY, self::THREE_DAYS, self::SEVEN_DAYS, self::AGREED];
    }

    /** @return list<self> Os que perdem o sentido quando o lead responde ou alguém assume. */
    public static function cadence(): array
    {
        return [self::SAME_DAY, self::THREE_DAYS, self::SEVEN_DAYS, self::DECISION];
    }

    public function title(): string
    {
        return match ($this) {
            self::SAME_DAY => 'Retomar a conversa',
            self::THREE_DAYS => 'Retomar depois de 3 dias',
            self::SEVEN_DAYS => 'Última retomada, depois de 7 dias',
            self::AGREED => 'Chamar na data que o lead pediu',
            self::DECISION => 'Não respondeu às retomadas. Marcar como perdido?',
        };
    }

    public function next(): ?self
    {
        return match ($this) {
            self::SAME_DAY, self::AGREED => self::THREE_DAYS,
            self::THREE_DAYS => self::SEVEN_DAYS,
            self::SEVEN_DAYS => self::DECISION,
            self::DECISION => null,
        };
    }

    /** Modelo aprovado pela Meta, exigido depois de 24 horas sem mensagem do lead. O texto é o mesmo cadastrado lá. */
    public function template(): ?string
    {
        return match ($this) {
            self::THREE_DAYS => 'nox_retomada_3_dias',
            self::SEVEN_DAYS => 'nox_retomada_7_dias',
            self::AGREED => 'nox_retorno_combinado',
            default => null,
        };
    }

    public function templateText(string $subject): string
    {
        return match ($this) {
            self::THREE_DAYS => "Oi! Aqui é da Nox. A gente conversou sobre {$subject} e fiquei sem o seu retorno. Ficou alguma dúvida que eu possa responder por aqui?",
            self::SEVEN_DAYS => "Oi! Aqui é da Nox. Esta é a última mensagem que mando sobre {$subject}, para não incomodar. Se ainda fizer sentido para você, é só responder que a gente continua de onde parou.",
            self::AGREED => "Oi! Aqui é da Nox. Você pediu para a gente voltar a falar sobre {$subject} por agora. Podemos continuar por aqui?",
            default => '',
        };
    }
}
