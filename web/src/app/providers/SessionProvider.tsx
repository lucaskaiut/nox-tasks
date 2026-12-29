import { useEffect, type ReactNode } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { sessionQueryOptions } from '@/modules/auth/services/auth.service'
import { isApiError } from '@/shared/api/errors'
import { ConnectionError } from '@/shared/pwa/ConnectionError'
import { useSessionStore } from '@/shared/stores/session.store'
import { useTenantContextStore } from '@/shared/stores/tenant.store'

/**
 * Carrega a sessão atual (/auth/me) na inicialização e mantém o
 * estado global de sessão sincronizado com o cache do TanStack Query.
 * Para masters, garante um tenant filho válido selecionado.
 */
export function SessionProvider({ children }: { children: ReactNode }) {
  const { data, isSuccess, isError, error, isFetching, refetch } = useQuery(sessionQueryOptions)
  const queryClient = useQueryClient()
  const status = useSessionStore((state) => state.status)
  // Sem resposta do servidor não dá para afirmar que a sessão acabou.
  const unreachable = isError && isApiError(error) && (error.status === 0 || error.status >= 500)
  const setSession = useSessionStore((state) => state.setSession)
  const setGuest = useSessionStore((state) => state.setGuest)
  const selectedTenantId = useTenantContextStore((state) => state.selectedTenantId)
  const setSelectedTenantId = useTenantContextStore((state) => state.setSelectedTenantId)
  const clearSelectedTenantId = useTenantContextStore((state) => state.clearSelectedTenantId)

  useEffect(() => {
    if (isSuccess && data) setSession(data)
  }, [isSuccess, data, setSession])

  useEffect(() => {
    if (isError && !unreachable) {
      setGuest()
      clearSelectedTenantId()
    }
  }, [isError, unreachable, setGuest, clearSelectedTenantId])

  useEffect(() => {
    if (!isSuccess || !data) return

    if (!data.is_master) {
      clearSelectedTenantId()
      return
    }

    const availableIds = new Set(data.available_tenants.map((tenant) => tenant.id))

    if (selectedTenantId && availableIds.has(selectedTenantId)) {
      return
    }

    // Preferência: parent/home (sem X-Tenant-Id); fallback no primeiro da lista.
    const home = data.available_tenants.find((tenant) => tenant.is_home)
    const fallback = home ?? data.available_tenants[0]

    if (fallback) {
      setSelectedTenantId(fallback.id)
    } else {
      clearSelectedTenantId()
    }
  }, [isSuccess, data, selectedTenantId, setSelectedTenantId, clearSelectedTenantId])

  // Sessão encerrada: os dados carregados não ficam para quem entrar depois.
  useEffect(() => {
    if (status === 'guest') queryClient.removeQueries({ predicate: (query) => query.queryKey[0] !== sessionQueryOptions.queryKey[0] })
  }, [status, queryClient])

  useEffect(() => {
    if (!unreachable) return
    const retry = () => void refetch()
    // O navegador nem sempre avisa que a rede (ou o servidor) voltou.
    const timer = window.setInterval(retry, 5000)
    window.addEventListener('online', retry)

    return () => {
      window.clearInterval(timer)
      window.removeEventListener('online', retry)
    }
  }, [unreachable, refetch])

  if (unreachable && status === 'loading') return <ConnectionError retrying={isFetching} onRetry={() => void refetch()} />

  return children
}
