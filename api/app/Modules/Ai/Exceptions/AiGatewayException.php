<?php

namespace App\Modules\Ai\Exceptions;

use App\Modules\Ai\Enums\AiError;
use RuntimeException;
use Throwable;

class AiGatewayException extends RuntimeException
{
    /**
     * @param  ?string  $detail  Texto técnico do provedor, sem credencial.
     */
    public function __construct(
        public readonly AiError $error,
        public readonly ?string $detail = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($error->label().($detail ? " ({$detail})" : ''), 0, $previous);
    }
}
