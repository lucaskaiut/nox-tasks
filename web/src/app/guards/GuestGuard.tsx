import { Navigate, Outlet, useLocation } from 'react-router'
import { useSessionStore } from '@/shared/stores/session.store'
import { destinationFrom } from '@/shared/utils/destination'
import { FullScreenLoading } from '@/shared/design-system'

/**
 * Permite acesso apenas a visitantes (não autenticados).
 */
export function GuestGuard() {
  const status = useSessionStore((state) => state.status)

  const location = useLocation()
  const userId = useSessionStore((state) => state.user?.id)

  if (status === 'loading') return <FullScreenLoading />

  if (status === 'authenticated') return <Navigate to={destinationFrom(location.state, userId)} replace />

  return <Outlet />
}
