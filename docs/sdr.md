# SDR do WhatsApp e canais de IA

O número comercial alimenta o CRM (`CrmWhatsAppInboundService`). Quando o lead responde, o SDR propõe uma resposta e o código decide se ela pode sair (`CrmSdrService`).

## Canais de IA (`app/Modules/Ai`)

- Contrato: `Contracts/AiGateway` (`generate`, `check`). Erros iguais para todos em `Enums/AiError`.
- Provedor novo: crie a classe do gateway, registre em `config/ai.php` e estenda `tests/Feature/Ai/AiGatewayContractTestCase`. Nada fora do gateway muda.
- A credencial fica criptografada, nunca volta para a tela e só administradores (`ai.manage`) mexem nela.
- `tenants` em `config/ai.php` limita um driver a certas empresas. O Claude usa a assinatura da Nox e não pode ser aberto a outras: `AI_CLAUDE_TENANT_UUIDS`, por padrão `WHATSAPP_INBOUND_DEFAULT_TENANT_UUID`.
- `ai:warn-expiring-credentials` avisa 30, 7 e 1 dia antes do vencimento.

### Claude pela assinatura

`docker/claude-runner` roda o Claude Code oficial em contêiner próprio: versão fixa, uma execução por vez, sem ferramentas, sem sessão, sem acesso ao banco. O token vem de `claude setup-token`, é cadastrado na tela e chega ao processo só em `CLAUDE_CODE_OAUTH_TOKEN`. Ao trocar a versão, confira o formato de saída e rode `node --test docker/claude-runner/server.test.mjs`.

A API o encontra em `AI_CLAUDE_RUNNER_URL` (padrão `http://claude-runner:8080`). A rede entre eles não pode alcançar o banco. Para usar chave de API no futuro, basta outro driver: o do Claude só aceita o token.

## Regras do SDR

- Só responde dentro de 24 horas da última mensagem do lead, uma vez por mensagem (`crm_sdr_runs`, chave única), depois de 30 segundos sem mensagem nova.
- Começa sozinho com leads até a etapa "Respondeu" que ninguém da equipe esteja atendendo. Cliente cadastrado vai para a equipe.
- Resposta da equipe pelo aplicativo pausa o SDR até alguém retomar. A conferência se repete logo antes do envio.
- `Support/OptOut` e o próprio modelo reconhecem o pedido para parar: o lead vai para Perdido e o telefone não é mais respondido.
- `Support/ReplyGuard` barra valor, prazo, promessa e link que não estejam nas ofertas, nas instruções ou no que a equipe escreveu. Com aprovação, vira aviso no rascunho. No automático, a conversa passa para a equipe.
- Toda falha (IA, limite, envio, entrega) passa a conversa para a equipe com aviso. Um envio sem confirmação nunca é repetido. `crm:rescue-sdr` cuida do que parou no meio.
- O modelo recebe só as instruções, as ofertas, os dados do lead e a conversa (`CrmSdrPrompt`).

## Follow-ups do SDR

- `CrmSdrFollowUpPlanner` agenda depois de cada mensagem do SDR: 4 horas depois, 3 dias e 7 dias após a última mensagem do lead. Sem resposta, uma pessoa decide se marca como perdido. Há uma retomada pendente por vez (`crm_follow_ups.kind`).
- Se o lead diz quando quer ser chamado (`retomar_em`), essa data substitui as retomadas e continua valendo mesmo que ele volte a escrever.
- Resposta do lead, da equipe, pausa, passagem ou pedido para parar cancelam as retomadas. O envio confere tudo de novo.
- `crm:send-sdr-follow-ups` roda a cada 5 minutos. `Support/BusinessTime` só deixa sair em dia útil, das 9h às 18h.
- Dentro de 24 horas da última mensagem do lead, a IA escreve e o texto passa pelo `ReplyGuard`. Depois, só modelos aprovados pela Meta: `nox_retomada_3_dias`, `nox_retomada_7_dias` e `nox_retorno_combinado`. O texto em `Enums/SdrFollowUpKind` precisa ser igual ao cadastrado.
- Modelo não aprovado, modo com aprovação ou SDR desligado: vira um follow-up comum, com aviso e texto pronto.

O token do Falow precisa de `whatsapp.message.send`, `whatsapp.template.read` e `whatsapp.template.create`.
