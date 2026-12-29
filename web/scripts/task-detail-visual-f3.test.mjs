import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { describe, it } from 'node:test'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = join(dirname(fileURLToPath(import.meta.url)), '..')
const css = readFileSync(join(root, 'src/index.css'), 'utf8')
const page = readFileSync(join(root, 'src/modules/workspace/pages/TaskPage.tsx'), 'utf8')
const form = readFileSync(join(root, 'src/modules/workspace/components/TaskForm.tsx'), 'utf8')
const helpers = readFileSync(join(root, 'src/modules/workspace/lib/taskDetailVisual.ts'), 'utf8')
const bits = readFileSync(join(root, 'src/modules/workspace/components/TaskBits.tsx'), 'utf8')

/** Mirrors taskDetailVisual.isTaskClosed — keep in sync with the source contract below. */
function isTaskClosed(task) {
  return Boolean(task.completed_at) || task.status?.kind === 'done'
}

describe('Nox Workspace Guide v1 — Fatia 3 tokens reuse', () => {
  it('keeps cold-stone canvas and nox purple accent (no new color tokens)', () => {
    assert.match(css, /\.ws\s*\{[^}]*--ws-canvas:\s*#e7e9ec;/s)
    assert.match(css, /\.ws\s*\{[^}]*--ws-accent:\s*#820ad1;/s)
    assert.doesNotMatch(page, /--ws-[a-z-]+:\s*#/)
  })
})

describe('Fatia 3 — TaskPage layout contracts', () => {
  it('uses quiet panels without ALL-CAPS eyebrows', () => {
    assert.match(page, /shadow-ws-sm/)
    assert.match(page, /function DetailPanel/)
    assert.match(page, /title="Descrição"/)
    assert.match(page, /title="Propriedades"/)
    assert.match(page, /title="Comentários"/)
    assert.match(page, /title="Anexos"/)
    assert.match(page, /title="Histórico"/)
    assert.doesNotMatch(page, /eyebrow=/)
    assert.doesNotMatch(page, /ws-eyebrow/)
  })

  it('header marks include StatusTag, read-only chip, and closed title treatment', () => {
    assert.match(page, /StatusTag/)
    assert.match(page, /Somente leitura/)
    assert.match(page, /isTaskClosed/)
    assert.match(page, /line-through/)
    assert.match(page, /PriorityMark/)
    assert.match(page, /VisibilityMark/)
    assert.match(page, /Atrasada/)
  })

  it('shows all tags on detail and keeps board cap elsewhere', () => {
    assert.match(page, /maxVisible=\{Number\.POSITIVE_INFINITY\}/)
    assert.match(bits, /maxVisible = 2/)
  })

  it('loading uses two-column skeleton, not generic LoadingBlock rows', () => {
    assert.match(page, /function TaskDetailSkeleton/)
    assert.match(page, /TaskDetailSkeleton/)
    assert.doesNotMatch(page, /LoadingBlock/)
    assert.match(page, /lg:grid-cols-\[minmax\(0,1fr\)_340px\]/)
  })

  it('mobile places properties before comments via order classes', () => {
    assert.match(page, /order-1 lg:col-start-2 lg:row-start-1/)
    assert.match(page, /order-4 lg:col-start-1 lg:row-start-3/)
    assert.match(page, /overflow-x-hidden/)
  })

  it('action targets use min-h-10 for touch', () => {
    assert.match(page, /min-h-10/)
    assert.match(page, /Comentar/)
  })
})

describe('Fatia 3 — TaskForm sheet chrome', () => {
  it('drops ALL-CAPS eyebrow on the edit sheet', () => {
    assert.doesNotMatch(form, /eyebrow=/)
    assert.match(form, /<Sheet/)
  })
})

describe('isTaskClosed helper', () => {
  it('keeps source aligned with tested behaviour', () => {
    assert.match(helpers, /export function isTaskClosed/)
    assert.match(helpers, /task\.status\?\.kind === 'done'/)
    assert.match(helpers, /Boolean\(task\.completed_at\)/)
  })

  it('treats completed_at or done column as closed', () => {
    assert.equal(isTaskClosed({ completed_at: '2026-12-13T00:00:00Z', status: { kind: 'open' } }), true)
    assert.equal(isTaskClosed({ completed_at: null, status: { kind: 'done' } }), true)
    assert.equal(isTaskClosed({ completed_at: null, status: { kind: 'open' } }), false)
    assert.equal(isTaskClosed({ completed_at: null, status: undefined }), false)
  })
})
