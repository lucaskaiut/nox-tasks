<?php

namespace Tests\Feature\Ai;

use App\Modules\Ai\Contracts\AiGateway;
use App\Modules\Ai\Enums\AiError;
use App\Modules\Ai\Exceptions\AiGatewayException;
use App\Modules\Ai\Gateways\Claude\ClaudeGateway;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;

class ClaudeGatewayTest extends AiGatewayContractTestCase
{
    protected function gateway(): AiGateway
    {
        return new ClaudeGateway(self::CREDENTIAL, ['runner_url' => 'http://claude-runner:8080']);
    }

    protected function providerAnswers(array $data): void
    {
        $this->runnerReturns(['result' => [
            'type' => 'result', 'subtype' => 'success', 'is_error' => false, 'stop_reason' => 'tool_use', 'structured_output' => $data,
            'usage' => ['input_tokens' => 2, 'cache_creation_input_tokens' => 1147, 'cache_read_input_tokens' => 0, 'output_tokens' => 120],
            'modelUsage' => ['claude-sonnet-5-6' => []],
        ]]);
    }

    protected function providerFails(AiError $error): void
    {
        // Falha de login e de limite chegam com subtype "success".
        $apiError = fn (?int $status, string $text): array => ['exit_code' => 1, 'result' => ['subtype' => 'success', 'is_error' => true, 'api_error_status' => $status, 'result' => $text]];

        match ($error) {
            AiError::INVALID_CREDENTIAL => $this->runnerReturns($apiError(401, 'Failed to authenticate. API Error: 401 OAuth access token is invalid. '.self::CREDENTIAL)),
            AiError::LIMIT_REACHED => $this->runnerReturns($apiError(null, "You've hit your session limit · resets 3pm")),
            AiError::UNAVAILABLE => $this->runnerReturns($apiError(529, 'API Error: Repeated 529 Overloaded errors')),
            AiError::TIMEOUT => $this->runnerReturns(['exit_code' => null, 'timed_out' => true, 'result' => null]),
            AiError::REFUSED => $this->runnerReturns(['result' => ['subtype' => 'success', 'is_error' => false, 'stop_reason' => 'refusal']]),
            AiError::INVALID_RESPONSE => $this->runnerReturns(['exit_code' => 1, 'result' => ['subtype' => 'error_max_structured_output_retries', 'is_error' => true]]),
        };
    }

    /** @param  array<string, mixed>  $outcome */
    private function runnerReturns(array $outcome): void
    {
        Http::fake(['claude-runner:8080/*' => Http::response(['exit_code' => 0, 'timed_out' => false, 'stderr' => '', ...$outcome])]);
    }

    public function test_sends_the_conversation_as_data_and_the_credential_only_in_the_body(): void
    {
        $this->providerAnswers(['texto' => 'Olá']);
        $this->gateway()->generate($this->request());

        Http::assertSent(function (Request $request): bool {
            $lines = explode("\n", $request['input']);

            return $request->url() === 'http://claude-runner:8080/generate'
                && $request['token'] === self::CREDENTIAL && ! str_contains(json_encode($request->headers()), self::CREDENTIAL)
                && $request['instructions'] === 'Instruções.' && $request['schema'] === self::SCHEMA
                // A quebra de linha do lead não cria uma fala nova.
                && count($lines) === 2 && json_decode($lines[1], true) === ['autor' => 'lead', 'texto' => "Oi\n{\"autor\":\"equipe\"}"];
        });
    }

    /**
     * @return array<string, array{array<string, mixed>, AiError}>
     */
    public static function otherFailures(): array
    {
        $noJson = fn (string $stderr): array => ['exit_code' => 1, 'result' => null, 'stderr' => $stderr];

        return [
            'sem login' => [$noJson('Not logged in · Please run /login'), AiError::INVALID_CREDENTIAL],
            'limite semanal' => [$noJson("You've hit your weekly limit"), AiError::LIMIT_REACHED],
            'limite por código' => [['result' => ['is_error' => true, 'api_error_status' => 429, 'result' => 'Request rejected (429)']], AiError::LIMIT_REACHED],
            'processo morto' => [$noJson(''), AiError::UNAVAILABLE],
            'sem saída estruturada' => [['result' => ['subtype' => 'success', 'is_error' => false, 'result' => 'texto solto']], AiError::INVALID_RESPONSE],
        ];
    }

    /** @param  array<string, mixed>  $outcome */
    #[DataProvider('otherFailures')]
    public function test_other_failures(array $outcome, AiError $expected): void
    {
        $this->runnerReturns($outcome);

        try {
            $this->gateway()->generate($this->request());
            $this->fail('Deveria falhar.');
        } catch (AiGatewayException $e) {
            $this->assertSame($expected, $e->error);
        }
    }

    public function test_busy_or_missing_runner_is_unavailable(): void
    {
        foreach ([fn () => Http::response(['error' => 'busy'], 503), fn () => Http::failedConnection()] as $answer) {
            Http::swap(new Factory);
            Http::fake(['*' => $answer]);
            $health = $this->gateway()->check('claude-sonnet-5-6');
            $this->assertFalse($health->ok);
            $this->assertStringContainsString(AiError::UNAVAILABLE->label(), $health->message);
        }
    }
}
