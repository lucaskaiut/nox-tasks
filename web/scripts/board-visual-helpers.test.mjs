import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { describe, it } from 'node:test'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = join(dirname(fileURLToPath(import.meta.url)), '..')
const helpers = readFileSync(join(root, 'src/modules/workspace/lib/boardVisual.ts'), 'utf8')

/** Mirrors TaskBits.visibleTags — keep in sync with the source contract below. */
function visibleTags(tags, maxVisible = 2) {
  if (!tags?.length) return { visible: [], extra: 0 }
  const visible = tags.slice(0, maxVisible)
  return { visible, extra: Math.max(0, tags.length - visible.length) }
}

/** Mirrors KanbanBoard.columnEmptyCopy. */
function columnEmptyCopy(canMove) {
  return canMove ? { title: 'Nenhuma tarefa', hint: 'Solte aqui para mover' } : { title: 'Nenhuma tarefa' }
}

describe('board visual helpers', () => {
  it('keeps source implementations aligned with the tested behaviour', () => {
    assert.match(helpers, /if \(!tags\?\.length\) return \{ visible: \[\], extra: 0 \}/)
    assert.match(helpers, /const visible = tags\.slice\(0, maxVisible\)/)
    assert.match(helpers, /extra: Math\.max\(0, tags\.length - visible\.length\)/)
    assert.match(
      helpers,
      /return canMove \? \{ title: 'Nenhuma tarefa', hint: 'Solte aqui para mover' \} : \{ title: 'Nenhuma tarefa' \}/,
    )
  })

  it('visibleTags caps at 2 and reports extra', () => {
    const tags = [{ name: 'a' }, { name: 'b' }, { name: 'c' }, { name: 'd' }]
    assert.deepEqual(visibleTags(tags), {
      visible: [{ name: 'a' }, { name: 'b' }],
      extra: 2,
    })
    assert.deepEqual(visibleTags(tags, 1), { visible: [{ name: 'a' }], extra: 3 })
    assert.deepEqual(visibleTags([]), { visible: [], extra: 0 })
    assert.deepEqual(visibleTags(undefined), { visible: [], extra: 0 })
  })

  it('columnEmptyCopy distinguishes move vs read-only', () => {
    assert.deepEqual(columnEmptyCopy(true), { title: 'Nenhuma tarefa', hint: 'Solte aqui para mover' })
    assert.deepEqual(columnEmptyCopy(false), { title: 'Nenhuma tarefa' })
  })
})
