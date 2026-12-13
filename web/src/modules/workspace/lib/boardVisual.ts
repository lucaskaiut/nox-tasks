/** Helpers puros da Fatia 1 visual (Nox Workspace Guide v1). */

/** Card do quadro: no máx. 2 tags + `#n` restantes. */
export function visibleTags<T>(tags: T[] | undefined, maxVisible = 2): { visible: T[]; extra: number } {
  if (!tags?.length) return { visible: [], extra: 0 }
  const visible = tags.slice(0, maxVisible)
  return { visible, extra: Math.max(0, tags.length - visible.length) }
}

export function columnEmptyCopy(canMove: boolean): { title: string; hint?: string } {
  return canMove ? { title: 'Nenhuma tarefa', hint: 'Solte aqui para mover' } : { title: 'Nenhuma tarefa' }
}
