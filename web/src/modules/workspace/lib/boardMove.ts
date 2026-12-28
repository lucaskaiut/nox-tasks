import type { BoardColumn, Task } from './types'

export interface BoardData {
  board: { columns?: BoardColumn[] }
  tasks: Task[]
}

export interface TaskPlace {
  columnId: string
  /** Tarefa logo acima na coluna; null = topo. */
  afterId: string | null
}

function laneTasks(tasks: Task[], columnId: string): Task[] {
  return tasks.filter((task) => task.status?.id === columnId).sort((a, b) => a.position - b.position)
}

/** Onde a tarefa está agora — guardado antes de mover, para poder desfazer. */
export function placeOf(data: BoardData, taskId: string): TaskPlace | null {
  const columnId = data.tasks.find((task) => task.id === taskId)?.status?.id
  if (!columnId) return null
  const lane = laneTasks(data.tasks, columnId)
  const index = lane.findIndex((task) => task.id === taskId)

  return { columnId, afterId: index > 0 ? lane[index - 1].id : null }
}

/**
 * Move a tarefa no cache do quadro, renumerando só a coluna de destino.
 * As posições são provisórias: o refetch após a confirmação traz as do servidor.
 */
export function moveTaskInBoard<T extends BoardData>(data: T, taskId: string, place: TaskPlace): T {
  const task = data.tasks.find((item) => item.id === taskId)
  const column = data.board.columns?.find((item) => item.id === place.columnId)
  if (!task || !column) return data

  const lane = laneTasks(data.tasks, column.id).filter((item) => item.id !== taskId)
  const after = place.afterId ? lane.findIndex((item) => item.id === place.afterId) : -1
  // Vizinha ausente (saiu da coluna nesse meio-tempo): vai para o fim.
  const index = place.afterId && after < 0 ? lane.length : after + 1
  lane.splice(index, 0, { ...task, status: column })

  const moved = new Map(lane.map((item, position) => [item.id, { ...item, position }]))

  return { ...data, tasks: data.tasks.map((item) => moved.get(item.id) ?? item) }
}
