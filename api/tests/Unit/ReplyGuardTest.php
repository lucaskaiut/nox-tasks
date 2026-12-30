<?php

namespace Tests\Unit;

use App\Modules\Crm\Support\OptOut;
use App\Modules\Crm\Support\ReplyGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ReplyGuardTest extends TestCase
{
    private const COMPANY = "Atendimento com IA: R$ 697 por mês. Implantação de R$ 1.500,00 grátis para os 5 primeiros. Sem fidelidade.\nVeja em https://nox.com/ia";

    /**
     * @return array<string, array{string, bool}>
     */
    public static function replies(): array
    {
        return [
            'preço do cadastro' => ['Fica R$ 697,00 por mês e a implantação sai grátis.', true],
            'valor escrito de outro jeito' => ['A implantação custa 1500 reais.', true],
            'link do cadastro' => ['Dá uma olhada em https://nox.com/ia.', true],
            'número do lead' => ['Com 40 pessoas por dia, a IA responde todas.', true],
            'contagem pequena' => ['Tenho 2 perguntas pra você.', true],
            'nega ser robô só sobre o produto' => ['A IA responde os clientes no seu WhatsApp.', true],
            'preço inventado' => ['Consigo fazer por R$ 500.', false],
            'preço que o lead propôs' => ['Fechado em 400 reais.', false],
            'desconto' => ['Posso te dar um desconto.', false],
            'percentual' => ['Você economiza 30%.', false],
            'prazo inventado' => ['Fica pronto em 7 dias.', false],
            'valor por extenso' => ['Sai por quinhentos reais.', false],
            'garantia' => ['Garantimos mais vendas.', false],
            'link inventado' => ['Pague em https://pagamento.com/x', false],
            'finge ser pessoa' => ['Não sou um robô, pode ficar tranquilo.', false],
            'finge ser humano' => ['Sou uma pessoa da equipe.', false],
        ];
    }

    #[DataProvider('replies')]
    public function test_only_known_claims_pass(string $text, bool $passes): void
    {
        $this->assertSame($passes, ReplyGuard::problem($text, self::COMPANY, 'São 40 pessoas por dia. Faz por 400?') === null, (string) ReplyGuard::problem($text, self::COMPANY, ''));
    }

    public function test_opt_out_requests(): void
    {
        foreach (['PARAR', 'Não quero mais receber mensagens', 'me tira dessa lista', 'pare de me mandar mensagem'] as $text) {
            $this->assertTrue(OptOut::isAsked($text), $text);
        }
        foreach (['Não quero receber hoje', 'Quero parar de perder cliente', 'Oi, quanto custa?', ''] as $text) {
            $this->assertFalse(OptOut::isAsked($text), $text);
        }
    }
}
