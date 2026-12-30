<?php

namespace App\Modules\Crm\Support;

use Illuminate\Support\Str;

/**
 * Última barreira contra invenção: valor, prazo, promessa e link só passam se já estiverem no cadastro,
 * nas instruções ou no que a equipe escreveu. Preço dito pelo lead não vale como fonte.
 */
final class ReplyGuard
{
    private const UNIT = '(?:%|por cento|reais|x\b|vezes|parcelas?|horas?|dias?|semanas?|m[eê]s\b|meses|anos?)';

    private const WORDS = '(?:um|uma|dois|duas|tr[eê]s|quatro|cinco|seis|sete|oito|nove|dez|quinze|vinte|trinta|quarenta|cinquenta|sessenta|setenta|oitenta|noventa|cem|cento|mil|\pL+entos|\pL+entas)';

    /** Promessa => jeitos de dizer. */
    private const PROMISES = [
        'grátis' => '/\b(?:gr[aá]tis|gratuit[oa]s?|gratuitamente|de graça|sem (?:nenhum |qualquer )?custos?|custo zero)\b/u',
        'garantia' => '/\bgarant\pL+/u',
        'desconto' => '/\bdescontos?\b/u',
    ];

    /**
     * @param  string  $company  Cadastro, instruções e mensagens da equipe.
     * @param  string  $lead  O que o lead escreveu.
     * @return ?string O problema encontrado, pronto para mostrar.
     */
    public static function problem(string $text, string $company, string $lead): ?string
    {
        $text = Str::lower($text);
        $company = Str::lower($company);

        if (preg_match('/\b(?:sou|é) (?:uma pessoa|(?:um |uma )?human[oa]|gente de verdade)\b|\bnão (?:sou|é) (?:um |uma )?(?:rob[oô]|bot|ia\b|inteligência artificial|máquina)/u', $text) === 1) {
            return 'A resposta diz que é uma pessoa.';
        }

        preg_match_all('~(?:https?://|www\.)\S+~u', $text, $links);
        foreach ($links[0] as $link) {
            if (! str_contains($company, rtrim($link, '.,;)'))) {
                return "O link {$link} não está no cadastro.";
            }
        }

        foreach (self::PROMISES as $promise => $pattern) {
            if (preg_match($pattern, $text) === 1 && preg_match($pattern, $company) !== 1) {
                return "A resposta fala em {$promise}, que não está no cadastro.";
            }
        }

        if (preg_match('/\b'.self::WORDS.'(?: e '.self::WORDS.')* (?:reais|por cento)\b/u', $text, $words) === 1) {
            return "Confira o valor por extenso: {$words[0]}.";
        }

        $known = self::numbers($company);
        $said = self::numbers(Str::lower($lead));
        preg_match_all('/(r\$\s*)?(\d(?:[\d.,]*\d)?)(\s*'.self::UNIT.')?/u', $text, $found, PREG_SET_ORDER);
        foreach ($found as $match) {
            $number = self::normalize($match[2]);
            $unit = trim($match[3] ?? '');
            $isMoney = $match[1] !== '' || in_array($unit, ['reais', '%', 'por cento'], true);

            // "As 2 opções" não afirma nada. O que não é preço também pode repetir o lead: "15 pessoas por dia".
            if (in_array($number, $known, true)
                || (! $isMoney && $unit === '' && strlen($number) === 1)
                || (! $isMoney && in_array($number, $said, true))) {
                continue;
            }

            return 'A resposta cita "'.str_replace('r$', 'R$', trim($match[0])).'", que não está no cadastro.';
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private static function numbers(string $text): array
    {
        preg_match_all('/\d(?:[\d.,]*\d)?/', $text, $matches);

        return array_map(self::normalize(...), $matches[0]);
    }

    /** "1.200,00", "1200" e "1.200" são o mesmo número. */
    private static function normalize(string $number): string
    {
        $number = preg_replace('/[.,](\d{1,2})$/', '|$1', $number) ?? $number;
        [$integer, $cents] = array_pad(explode('|', $number), 2, '');
        $integer = ltrim(preg_replace('/\D/', '', $integer) ?? '', '0') ?: '0';
        $cents = rtrim($cents, '0');

        return $cents === '' ? $integer : "{$integer},{$cents}";
    }
}
