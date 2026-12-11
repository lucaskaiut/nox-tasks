import { useQuery } from '@tanstack/react-query'
import { useSessionStore } from '@/shared/stores/session.store'
import { ownerPanelApi } from '../api/owner-panel.api'
import type { OwnerPanelPeriod } from '../types/owner-panel.types'

export function useIsOwnerOrAdmin(): boolean {
  const isMaster = useSessionStore((state) => state.isMaster)
  const roles = useSessionStore((state) => state.roles)
  const user = useSessionStore((state) => state.user)

  if (!user || user.client) {
    return false
  }

  return isMaster || roles.some((role) => role.name === 'Administrador')
}

export function useOwnerPanel(period: OwnerPanelPeriod) {
  return useQuery({
    queryKey: ['owner-panel', period] as const,
    queryFn: () => ownerPanelApi.get(period),
    staleTime: 30_000,
    refetchInterval: 60_000,
  })
}
