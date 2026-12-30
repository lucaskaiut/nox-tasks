<?php

namespace App\Modules\Crm\Enums;

enum SdrRunStatus: string
{
    case PROCESSING = 'processing';
    case DRAFT = 'draft';
    case SENDING = 'sending';
    case SENT = 'sent';
    case SKIPPED = 'skipped';
    case HANDED_OFF = 'handed_off';
    case DISCARDED = 'discarded';
    /** O lead escreveu de novo ou a conversa mudou de mãos antes do envio. */
    case SUPERSEDED = 'superseded';
    case FAILED = 'failed';
}
