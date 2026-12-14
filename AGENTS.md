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
- Auth: `--ws-auth-stage: #13211c` no stage de `AuthLayout` — superfície plana **sem** blur/orb; o theme toggle **não** recolore o stage.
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
