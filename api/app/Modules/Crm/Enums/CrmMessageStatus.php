<?php

namespace App\Modules\Crm\Enums;

/** Situação da entrega, com os mesmos valores do Falow. */
enum CrmMessageStatus: string
{
    case PENDING = 'pending';
    case SENT = 'sent';
    case FAILED = 'failed';
    case DELIVERED = 'delivered';
    case READ = 'read';

    /**
     * O Falow pode avisar "enviado" depois de "entregue": a situação só avança.
     */
    public function canBecome(self $next): bool
    {
        return $next->rank() > $this->rank();
    }

    private function rank(): int
    {
        return (int) array_search($this, self::cases(), true);
    }
}
