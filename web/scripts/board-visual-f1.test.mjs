import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { describe, it } from 'node:test'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = join(dirname(fileURLToPath(import.meta.url)), '..')
const css = readFileSync(join(root, 'src/index.css'), 'utf8')
const html = readFileSync(join(root, 'index.html'), 'utf8')
const kanban = readFileSync(join(root, 'src/modules/workspace/components/KanbanBoard.tsx'), 'utf8')
const bits = readFileSync(join(root, 'src/modules/workspace/components/TaskBits.tsx'), 'utf8')
const boardPage = readFileSync(join(root, 'src/modules/workspace/pages/BoardPage.tsx'), 'utf8')
const helpers = readFileSync(join(root, 'src/modules/workspace/lib/boardVisual.ts'), 'utf8')

describe('Nox Workspace Guide v1 — Fatia 1 tokens', () => {
  it('uses cold-stone canvas (not cream #eeece7) and nox purple accent', () => {
    assert.match(css, /\.ws\s*\{[^}]*--ws-canvas:\s*#e7e9ec;/s)
    assert.doesNotMatch(css, /\.ws\s*\{[^}]*--ws-canvas:\s*#eeece7;/s)
    assert.match(css, /\.ws\s*\{[^}]*--ws-panel:\s*#f7f8f9;/s)
    assert.match(css, /\.ws\s*\{[^}]*--ws-sunken:\s*#eef0f3;/s)
    assert.match(css, /\.ws\s*\{[^}]*--ws-ink:\s*#17191c;/s)
    assert.match(css, /\.ws\s*\{[^}]*--ws-accent:\s*#820ad1;/s)
  })

  it('loads Source Sans 3 + IBM Plex Mono (not Inter as workspace face)', () => {
    assert.match(html, /family=Source\+Sans\+3/)
    assert.match(html, /family=IBM\+Plex\+Mono/)
    assert.match(css, /--font-ws:\s*'Source Sans 3'/)
    assert.match(css, /--font-ws-mono:\s*'IBM Plex Mono'/)
    assert.doesNotMatch(css, /--font-ws:\s*'Inter'/)
  })

  it('keeps focus-visible as 2px accent', () => {
    assert.match(css, /\.ws \*:focus-visible\s*\{[^}]*outline:\s*2px solid var\(--ws-accent\);/s)
  })
})

describe('Fatia 1 — Board / Kanban markup contracts', () => {
  it('columns use sentence case, 3px rail, mono count, distinct empty copy', () => {
    assert.match(kanban, /w-\[3px\]/)
    assert.match(kanban, /font-medium text-ws-ink/)
    assert.doesNotMatch(kanban, /tracking-wide text-ws-ink uppercase/)
    assert.match(kanban, /ws-mono/)
    assert.match(helpers, /Nenhuma tarefa/)
    assert.match(helpers, /Solte aqui para mover/)
    assert.match(helpers, /function columnEmptyCopy/)
    assert.match(kanban, /columnEmptyCopy/)
  })

  it('cards cap tags at 2 and keep min touch height', () => {
    assert.match(helpers, /maxVisible = 2/)
    assert.match(helpers, /function visibleTags/)
    assert.match(bits, /maxVisible = 2/)
    assert.match(kanban, /maxVisible=\{2\}/)
    assert.match(kanban, /min-h-11/)
    assert.match(kanban, /rotate-\[1deg\]/)
  })

  it('mobile jump chips and board loading skeleton are present', () => {
    assert.match(kanban, /aria-label="Colunas do quadro"/)
    assert.match(kanban, /md:hidden/)
    assert.match(kanban, /function BoardColumnSkeleton/)
    assert.match(boardPage, /BoardColumnSkeleton/)
    assert.match(boardPage, /Nenhuma tarefa neste filtro/)
    assert.match(boardPage, /Somente leitura/)
  })

  it('read-only hides add and requires canMove for create on board', () => {
    assert.match(boardPage, /can\(Permission\.TASK_CREATE\) && canMove/)
    assert.match(kanban, /const allowAdd = Boolean\(onAdd\) && canMove/)
  })
})

describe('visibleTags helper behaviour (source-level)', () => {
  it('exports visibleTags with default max of 2', () => {
    assert.match(helpers, /export function visibleTags[\s\S]*maxVisible = 2/)
    assert.match(bits, /\+#\{extra\}/)
  })
})
