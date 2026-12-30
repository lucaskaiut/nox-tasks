<?php

namespace App\Modules\Crm\Enums;

enum CrmMessageAuthor: string
{
    case LEAD = 'lead';
    case TEAM = 'team';
    case SDR = 'sdr';
}
