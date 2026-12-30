<?php

namespace App\Modules\Crm\Enums;

/** O que o modelo pode propor. Quem executa é o código. */
enum SdrAction: string
{
    case REPLY = 'responder';
    case SKIP = 'nao_responder';
    case HAND_OFF = 'passar';
    case CLOSE = 'encerrar';
}
