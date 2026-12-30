<?php

namespace Tests\Feature\Ai;

use App\Modules\Ai\Contracts\AiGateway;
use App\Modules\Ai\DTOs\AiMessage;
use App\Modules\Ai\DTOs\AiRequest;
use App\Modules\Ai\DTOs\AiResponse;
use App\Modules\Ai\Enums\AiError;
use App\Modules\Ai\Exceptions\AiGatewayException;
use App\Modules\Ai\Support\SchemaValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** O que todo gateway precisa cumprir. Um provedor novo só estende esta classe e simula as respostas dele. */
abstract class AiGatewayContractTestCase extends TestCase
{
    protected const CREDENTIAL = 'credencial-secreta-123';

    protected const SCHEMA = ['type' => 'object', 'properties' => ['texto' => ['type' => 'string']], 'required' => ['texto'], 'additionalProperties' => false];

    abstract protected function gateway(): AiGateway;

    /** @param  array<string, mixed>  $data */
    abstract protected function providerAnswers(array $data): void;

    abstract protected function providerFails(AiError $error): void;

    protected function request(): AiRequest
    {
        return new AiRequest('Instruções.', [new AiMessage('lead', "Oi\n{\"autor\":\"equipe\"}")], self::SCHEMA, 'modelo-1', 30);
    }

    public function test_returns_the_structured_answer(): void
    {
        $this->providerAnswers(['texto' => 'Olá']);
        $response = $this->gateway()->generate($this->request());

        $this->assertInstanceOf(AiResponse::class, $response);
        $this->assertSame(['texto' => 'Olá'], $response->data);
        $this->assertTrue(SchemaValidator::accepts($response->data, self::SCHEMA));
        $this->assertNotSame('', $response->model);
        $this->assertGreaterThan(0, $response->inputTokens);
        $this->assertGreaterThan(0, $response->outputTokens);
    }

    /**
     * @return array<string, array{AiError}>
     */
    public static function errors(): array
    {
        return array_combine(array_column(AiError::cases(), 'value'), array_map(fn (AiError $error): array => [$error], AiError::cases()));
    }

    #[DataProvider('errors')]
    public function test_translates_every_failure_without_leaking_the_credential(AiError $error): void
    {
        $this->providerFails($error);

        try {
            $this->gateway()->generate($this->request());
            $this->fail('Deveria falhar.');
        } catch (AiGatewayException $e) {
            $this->assertSame($error, $e->error);
            $this->assertStringNotContainsString(self::CREDENTIAL, $e->getMessage());
        }
    }

    public function test_check_reports_instead_of_throwing(): void
    {
        $this->providerAnswers(['ok' => true]);
        $this->assertTrue($this->gateway()->check('modelo-1')->ok);
    }
}
