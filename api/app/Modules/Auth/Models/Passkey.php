<?php

namespace App\Modules\Auth\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laravel\Passkeys\Passkey as BasePasskey;

class Passkey extends BasePasskey
{
    /**
     * No login ainda não há tenant resolvido, e um master pode estar operando
     * outro tenant: o dono é sempre buscado sem esse escopo.
     */
    public function user(): BelongsTo
    {
        return parent::user()->withoutTenancy();
    }
}
