import { useCallback, useSyncExternalStore } from 'react'
import { useQueryClient, type Query } from '@tanstack/react-query'
import { isUnreachable } from '@/shared/api/errors'
import { queryKeys } from '@/shared/constants/query-keys'

const failed = (query: Query) =>
  // `background`: consultas da moldura do app (ex.: contador de avisos), não da tela.
  query.isActive() && !query.meta?.background && query.queryKey[0] !== queryKeys.session[0] && query.state.data === undefined && isUnreachable(query.state.error)

/**
 * Alguma consulta da tela falhou por rede ou servidor. As telas vazias usam isto
 * para não afirmar "nada cadastrado" quando, na verdade, não deu para carregar.
 */
export function useLoadFailure() {
  const cache = useQueryClient().getQueryCache()
  const subscribe = useCallback(
    // Fora do ciclo de render: o cache avisa também enquanto outros componentes montam.
    (onChange: () => void) => cache.subscribe(() => queueMicrotask(onChange)),
    [cache],
  )
  const hasFailure = useSyncExternalStore(subscribe, () => cache.getAll().some(failed))
  const retry = () => cache.getAll().filter(failed).forEach((query) => void query.fetch().catch(() => undefined))

  return { hasFailure, retry }
}
