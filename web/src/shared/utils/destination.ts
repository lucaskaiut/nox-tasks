/** Tela pedida antes do login (guardada pelo AuthGuard); só caminhos do próprio app e da mesma pessoa. */
export function destinationFrom(state: unknown, currentUserId?: string): string {
  const { from, userId } = (state ?? {}) as { from?: unknown; userId?: string | null }
  if (userId && userId !== currentUserId) return '/w'

  return typeof from === 'string' && /^\/(?!\/|auth)/.test(from) ? from : '/w'
}
