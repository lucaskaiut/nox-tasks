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
- Quadro (`BoardPage` + `KanbanBoard`): colunas em sentence case + rail 3px; card ≤2 tags; loading = `BoardColumnSkeleton`; empty de filtro ≠ empty de coluna.
- Testes da fatia: `npm run test:board-visual` em `web/`.
- Escopo visual do quadro **não** redesenha AppLayout/DS admin, login, task detail, CRM ou Finance.
