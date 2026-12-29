import { Navigate, Outlet, useLocation } from 'react-router'
import { useSessionStore } from '@/shared/stores/session.store'
import { BackGuard } from '@/app/mobile/BackGuard'
import { FullScreenLoading } from '@/shared/design-system'

/**
 * Permite acesso apenas a usuários autenticados.
 */
export function AuthGuard() {
  const status = useSessionStore((state) => state.status)
  const location = useLocation()

  if (status === 'loading') return <FullScreenLoading />

  if (status === 'guest') {
    // Quem saiu por vontade própria recomeça do início; sessão expirada volta para onde estava.
    const { signedOut, lastUserId } = useSessionStore.getState()
    const state = signedOut ? null : { from: location.pathname + location.search, userId: lastUserId }

    return <Navigate to="/auth/login" replace state={state} />
  }

  return (
    <>
      <Outlet />
      <BackGuard />
    </>
  )
}
