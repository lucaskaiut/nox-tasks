<?php

namespace App\Modules\Crm\Support;

use Illuminate\Support\Str;

/** Pedido claro para não ser mais chamado. O que for ambíguo fica para a IA. */
final class OptOut
{
    public static function isAsked(string $text): bool
    {
        $text = Str::squish((string) preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($text))));

        return preg_match('/^(?:sair|parar|parar mensagens|pare|stop|descadastrar|cancelar inscricao)$'
            .'|\bnao (?:quero|desejo|gostaria de) (?:mais )?receber (?:mais )?(?:(?:as|suas|essas|nenhuma) )?(?:mensage(?:m|ns)|contatos?|propaganda|nada)\b(?! (?:hoje|agora))'
            .'|\bnao (?:quero|desejo) mais (?:contato|mensage(?:m|ns)|ser (?:chamad|contatad|incomodad|procurad)[oa]|que (?:me )?(?:chame|mande|escreva|procure)m?)\b'
            .'|\bnao (?:me )?(?:mandem?|enviem?|chamem?|escrevam?|procurem?|incomodem?|perturbem?) (?:me )?mais(?! (?:hoje|agora|cedo|tarde))\b'
            .'|\b(?:pare|parem|para) de (?:me )?(?:mandar|enviar|chamar|escrever|incomodar|perturbar)\b'
            .'|\b(?:me )?(?:tire|tira|tirem|remova|remove|removam|retire|retirem|exclua|excluam) (?:me |meu (?:numero|contato|nome|telefone) )?(?:da|dessa|desta) lista\b/', $text) === 1;
    }
}
