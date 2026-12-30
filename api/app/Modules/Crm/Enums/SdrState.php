<?php

namespace App\Modules\Crm\Enums;

/** Quem conduz a conversa. */
enum SdrState: string
{
    case ACTIVE = 'active';
    /** Uma pessoa assumiu ou pausou. */
    case PAUSED = 'paused';
    /** O SDR pediu ajuda e parou. */
    case HANDED_OFF = 'handed_off';
    /** Conversa encerrada. Volta sozinha se o lead escrever de novo. */
    case CLOSED = 'closed';
    /** Pediu para não ser mais chamado. Não tem volta. */
    case OPTED_OUT = 'opted_out';
}
