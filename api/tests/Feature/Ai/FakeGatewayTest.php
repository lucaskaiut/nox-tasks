<?php

namespace Tests\Feature\Ai;

use App\Modules\Ai\Contracts\AiGateway;
use App\Modules\Ai\Enums\AiError;
use App\Modules\Ai\Gateways\FakeGateway;

class FakeGatewayTest extends AiGatewayContractTestCase
{
    protected function gateway(): AiGateway
    {
        return new FakeGateway(self::CREDENTIAL);
    }

    protected function providerAnswers(array $data): void
    {
        FakeGateway::reset($data);
    }

    protected function providerFails(AiError $error): void
    {
        FakeGateway::reset($error);
    }
}
