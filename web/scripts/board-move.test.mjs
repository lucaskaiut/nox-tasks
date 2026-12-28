import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { moveTaskInBoard, placeOf } from '../src/modules/workspace/lib/boardMove.ts'

const columns = [{ id: 'todo' }, { id: 'doing' }]
const task = (id, column, position) => ({ id, position, status: columns.find((c) => c.id === column) })
const board = () => ({
  board: { columns },
  tasks: [task('a', 'todo', 0), task('b', 'todo', 5), task('c', 'todo', 9), task('x', 'doing', 2), task('y', 'doing', 3)],
})
const lane = (data, column) =>
  data.tasks
    .filter((t) => t.status.id === column)
    .sort((a, b) => a.position - b.position)
    .map((t) => t.id)

describe('optimistic board move', () => {
  it('moves between columns below the given neighbour, without mutating the input', () => {
    const data = board()
    const next = moveTaskInBoard(data, 'b', { columnId: 'doing', afterId: 'x' })
    assert.deepEqual(lane(next, 'doing'), ['x', 'b', 'y'])
    assert.deepEqual(lane(next, 'todo'), ['a', 'c'])
    assert.deepEqual(data, board())
  })

  it('reorders within a column and to the top', () => {
    assert.deepEqual(lane(moveTaskInBoard(board(), 'a', { columnId: 'todo', afterId: 'c' }), 'todo'), ['b', 'c', 'a'])
    assert.deepEqual(lane(moveTaskInBoard(board(), 'c', { columnId: 'todo', afterId: null }), 'todo'), ['c', 'a', 'b'])
  })

  it('restores the original place, keeping other moves made meanwhile', () => {
    const data = board()
    const origin = placeOf(data, 'b')
    assert.deepEqual(origin, { columnId: 'todo', afterId: 'a' })
    let next = moveTaskInBoard(data, 'b', { columnId: 'doing', afterId: null })
    next = moveTaskInBoard(next, 'y', { columnId: 'todo', afterId: 'c' })
    next = moveTaskInBoard(next, 'b', origin)
    assert.deepEqual(lane(next, 'todo'), ['a', 'b', 'c', 'y'])
    assert.deepEqual(lane(next, 'doing'), ['x'])
  })

  it('falls back to the end when the neighbour left, and ignores unknown ids', () => {
    assert.deepEqual(lane(moveTaskInBoard(board(), 'a', { columnId: 'doing', afterId: 'gone' }), 'doing'), ['x', 'y', 'a'])
    const data = board()
    assert.equal(moveTaskInBoard(data, 'nope', { columnId: 'doing', afterId: null }), data)
    assert.equal(placeOf(data, 'nope'), null)
  })
})
