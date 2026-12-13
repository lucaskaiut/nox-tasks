/** Helpers puros da Fatia 3 visual — detalhe de tarefa (Nox Workspace Guide v1). */

import type { Task } from './types'

/** Título riscado quando coluna done ou completed_at preenchido. */
export function isTaskClosed(task: Pick<Task, 'completed_at' | 'status'>): boolean {
  return Boolean(task.completed_at) || task.status?.kind === 'done'
}
