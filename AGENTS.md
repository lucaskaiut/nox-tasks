# Regras do Projeto

## Mensagens de Commit

Ao criar um commit, siga estas regras obrigatórias:

- Sempre em **inglês**.
- Toda **minúscula** (lowercase).
- No **presente do indicativo** na **terceira pessoa do singular**.

Exemplos válidos:

- `adds login form`
- `fixes invoice total calculation`
- `updates user permissions`

Exemplos inválidos:

- `Add login form` (não é minúscula)
- `added login form` (passado)
- `add login form` (não é terceira pessoa)

## Workspace visual (Nox Workspace Guide v1)

- Tokens `.ws` em `web/src/index.css`: canvas pedra fria `#e7e9ec` (nunca creme `#eeece7`), UI **Source Sans 3**, contagens **IBM Plex Mono** (`.ws-mono`).
- Cor da marca: roxo Nox `#820ad1` (hover `#6607a6`; tema escuro `#c58bf0`) em `--ws-accent` e `--app-primary`. Verde só com significado (`--ws-ok`/`--app-success`: sucesso, entrada, concluído), nunca como marca ou decoração.
- Auth: `--ws-auth-stage: #22052f` no stage de `AuthLayout` — superfície plana **sem** blur/orb; o theme toggle **não** recolore o stage.
- Quadro (`BoardPage` + `KanbanBoard`): colunas em sentence case + rail 3px; card ≤2 tags; loading = `BoardColumnSkeleton`; empty de filtro ≠ empty de coluna.
- Login (`LoginPage`): sem eyebrow ALL-CAPS; CTA `h-10` full-width; seta só fora de loading; erro geral `role="alert"` vs erro de Field.
- Detalhe (`TaskPage`): painéis `shadow-ws-sm` sem eyebrow; header com `StatusTag` + chip somente leitura; título riscado se `done`/`completed_at`; tags todas visíveis; loading = esqueleto 2 colunas; mobile: Propriedades antes dos comentários (`order-*` + grid `lg`).
- Testes: `npm run test:board-visual`, `npm run test:login-visual` e `npm run test:task-detail-visual` em `web/`.
- Escopo visual do quadro **não** redesenha AppLayout/DS admin, login, task detail, CRM ou Finance.
- Escopo visual do login **não** redesenha Register/checkout, Quadro, Task detail, CRM ou Finance.
- Escopo visual do detalhe **não** redesenha Quadro, Login/Auth, lista `TasksPage`, CRM, Finance ou AppLayout/sidebar.

## Markdown em tarefas

- Descrição e comentários da `TaskPage` renderizam Markdown via `@/shared/components/Markdown` (parser em `@/shared/lib/markdownParse`).
- O assistant reutiliza o mesmo componente; não duplicar o parser.
- Conteúdo permanece Markdown em texto (textarea na edição) — **não** TipTap/HTML nas tarefas.
- Renderer só em React nodes (sem `dangerouslySetInnerHTML`); links passam por `sanitizeHref`.
- Checklists: `- [ ]` / `- [x]` (também `- [X]`).
- Teste: `npm run test:markdown` em `web/`.

## Modo aplicativo (celular) e PWA

- Abaixo de 768px o produto é um **aplicativo**, não um site encolhido: `WorkspaceLayout` e `AppLayout` renderizam `MobileShell` (barra superior, abas inferiores, botão flutuante). A decisão é `useIsMobile()`; o desktop não muda.
- Ferramentas em `@/shared/mobile`: `BottomSheet`/`ActionSheet` (toda superfície modal), `FilterPanel`, `LaneTabs`/`MoveSheet` (quadros), `PullToRefresh`, `MobileHeader`.
- Tela nova: registrar título e tela pai em `shared/mobile/screens.ts`; passar `primary` (vira o botão flutuante) e `menu` (vira •••) ao `PageHeader` — `actions` só aparece no desktop. Listas usam `DataTable` com `mobile`/`rowActions`; formulários usam `FormActions`.
- Alvos de toque ≥ 44px, campos com fonte ≥ 16px (evita zoom no iOS), áreas seguras com `env(safe-area-inset-*)`, teclado via `--keyboard-h`. Nada pode depender só de hover.
- PWA: `public/manifest.webmanifest`, `src/shared/pwa/` e o plugin `pwa()` em `vite.config.ts`, que gera `/sw.js` no build. O service worker guarda **somente** a casca (HTML, assets, fontes); **nunca** cachear respostas da API. Atualização só quando a pessoa toca em "Atualizar".
- Falha de rede não encerra a sessão (`SessionProvider`).
- Teste: `npm run test:mobile` em `web/`.

## Entrada com digital (passkeys)

- `laravel/passkeys` só valida a criptografia; rotas próprias em `/api/auth/passkeys*` (`PasskeyController`/`PasskeyService`). O login conclui em `AuthService::signIn`, o mesmo da senha.
- A passkey é presa ao domínio de `FRONTEND_URL` (ou `PASSKEYS_RELYING_PARTY_ID`): trocar o domínio obriga todos a ativar de novo.
- Trocar a senha ou excluir o usuário apaga as passkeys dele. Ativar em sessão antiga pede a senha (423).
- Testes: `PasskeyTest` na API e `npm run test:passkeys` em `web/`.
