import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { describe, it } from 'node:test'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { parseBlocks, parseInline, sanitizeHref } from '../src/shared/lib/markdownParse.ts'

const root = join(dirname(fileURLToPath(import.meta.url)), '..')
const taskPage = readFileSync(join(root, 'src/modules/workspace/pages/TaskPage.tsx'), 'utf8')
const sharedMarkdown = readFileSync(join(root, 'src/shared/components/Markdown.tsx'), 'utf8')
const assistantMarkdown = readFileSync(join(root, 'src/modules/assistant/components/Markdown.tsx'), 'utf8')
const messageBubble = readFileSync(join(root, 'src/modules/assistant/components/MessageBubble.tsx'), 'utf8')

describe('task Markdown wiring', () => {
  it('renders description and comments via shared Markdown', () => {
    assert.match(taskPage, /from '@\/shared\/components\/Markdown'/)
    assert.match(taskPage, /title="Descrição"/)
    assert.match(taskPage, /<Markdown[\s\S]*content=\{t\.description\}/)
    assert.match(taskPage, /<Markdown[\s\S]*content=\{comment\.body\}/)
    assert.doesNotMatch(taskPage, /whitespace-pre-wrap text-ws-ink">\{t\.description\}/)
    assert.doesNotMatch(taskPage, /whitespace-pre-wrap[\s\S]*\{comment\.body\}/)
  })

  it('keeps comment composition as a plain textarea (no TipTap on tasks)', () => {
    assert.match(taskPage, /TextArea[\s\S]*Comentar|Comentar[\s\S]*TextArea/)
    assert.doesNotMatch(taskPage, /RichTextEditor/)
    assert.doesNotMatch(taskPage, /dangerouslySetInnerHTML/)
  })

  it('uses a single shared renderer (assistant re-exports / imports shared)', () => {
    assert.match(sharedMarkdown, /parseBlocks/)
    assert.doesNotMatch(sharedMarkdown, /dangerouslySetInnerHTML\s*=/)
    assert.match(assistantMarkdown, /@\/shared\/components\/Markdown/)
    assert.match(messageBubble, /@\/shared\/components\/Markdown/)
  })
})

describe('markdownParse', () => {
  it('parses headings, emphasis, code, links, and fenced blocks', () => {
    const blocks = parseBlocks(
      [
        '## Título',
        '',
        'Texto com **negrito**, *itálico* e `código`.',
        '',
        'Veja [docs](https://example.com/path).',
        '',
        '```',
        'const x = 1',
        '```',
      ].join('\n'),
    )

    assert.equal(blocks[0].type, 'heading')
    assert.equal(blocks[0].level, 2)
    assert.equal(blocks[1].type, 'paragraph')
    const inline = parseInline(blocks[1].text)
    assert.ok(inline.some((t) => t.type === 'strong' && t.content === 'negrito'))
    assert.ok(inline.some((t) => t.type === 'em' && t.content === 'itálico'))
    assert.ok(inline.some((t) => t.type === 'code' && t.content === 'código'))
    assert.equal(blocks[2].type, 'paragraph')
    assert.ok(parseInline(blocks[2].text).some((t) => t.type === 'link' && t.href === 'https://example.com/path'))
    assert.equal(blocks[3].type, 'code')
    assert.equal(blocks[3].code, 'const x = 1')
  })

  it('parses unordered lists and task checklists', () => {
    const blocks = parseBlocks(
      ['- item', '- [ ] pendente', '- [x] feito', '- [X] também'].join('\n'),
    )
    assert.equal(blocks.length, 1)
    assert.equal(blocks[0].type, 'list')
    assert.equal(blocks[0].ordered, false)
    assert.deepEqual(blocks[0].items, [
      { text: 'item', checked: null },
      { text: 'pendente', checked: false },
      { text: 'feito', checked: true },
      { text: 'também', checked: true },
    ])
  })

  it('sanitizes unsafe link schemes', () => {
    assert.equal(sanitizeHref('https://ok.example'), 'https://ok.example')
    assert.equal(sanitizeHref('/relative'), '/relative')
    assert.equal(sanitizeHref('#anchor'), '#anchor')
    assert.equal(sanitizeHref('javascript:alert(1)'), null)
    assert.equal(sanitizeHref('data:text/html,hi'), null)

    const tokens = parseInline('[x](javascript:alert(1))')
    assert.ok(tokens.every((t) => t.type !== 'link'))
    assert.ok(tokens.some((t) => t.type === 'text' && t.content === 'x'))
  })
})
