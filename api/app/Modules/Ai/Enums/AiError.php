<?php

namespace App\Modules\Ai\Enums;

/** Motivos de falha, iguais para todos os provedores. */
enum AiError: string
{
    case INVALID_CREDENTIAL = 'invalid_credential';
    case LIMIT_REACHED = 'limit_reached';
    case UNAVAILABLE = 'unavailable';
    case TIMEOUT = 'timeout';
    case REFUSED = 'refused';
    case INVALID_RESPONSE = 'invalid_response';

    public function label(): string
    {
        return match ($this) {
            self::INVALID_CREDENTIAL => 'A credencial do canal de IA é inválida ou venceu.',
            self::LIMIT_REACHED => 'O limite de uso do canal de IA foi atingido.',
            self::UNAVAILABLE => 'O canal de IA está indisponível no momento.',
            self::TIMEOUT => 'O canal de IA demorou demais para responder.',
            self::REFUSED => 'O modelo se recusou a responder.',
            self::INVALID_RESPONSE => 'O modelo respondeu fora do formato esperado.',
        };
    }

    /** Vale tentar de novo em instantes. */
    public function isTemporary(): bool
    {
        return in_array($this, [self::UNAVAILABLE, self::TIMEOUT, self::INVALID_RESPONSE], true);
    }
}
