import { create } from 'zustand'
import { clearScreenState } from '@/shared/mobile/useScreenState'
import type { Session, Tenant, User, Role, AvailableTenant } from '@/shared/types/models'
import type { Permission } from '@/shared/constants/permissions'

export type SessionStatus = 'loading' | 'authenticated' | 'guest'

interface SessionState {
  status: SessionStatus
  user: User | null
  tenant: Tenant | null
  roles: Role[]
  permissions: Permission[]
  isMaster: boolean
  availableTenants: AvailableTenant[]
  /** Última pessoa que usou esta aba; continua após a sessão expirar. */
  lastUserId: string | null
  /** Saiu por vontade própria (e não por sessão expirada). */
  signedOut: boolean
  setSession: (session: Session) => void
  setGuest: (options?: { signedOut?: boolean }) => void
}

export const useSessionStore = create<SessionState>()((set, get) => ({
  status: 'loading',
  user: null,
  tenant: null,
  roles: [],
  permissions: [],
  isMaster: false,
  availableTenants: [],
  lastUserId: null,
  signedOut: false,

  setSession: (session) => {
    // Rascunhos e filtros são de quem os deixou.
    const { lastUserId } = get()
    if (lastUserId && lastUserId !== session.user.id) clearScreenState()
    set({
      status: 'authenticated',
      lastUserId: session.user.id,
      signedOut: false,
      user: session.user,
      tenant: session.tenant,
      roles: session.roles,
      permissions: session.permissions,
      isMaster: session.is_master,
      availableTenants: session.available_tenants ?? [],
    })
  },

  setGuest: ({ signedOut = false } = {}) =>
    set({
      status: 'guest',
      signedOut,
      user: null,
      tenant: null,
      roles: [],
      permissions: [],
      isMaster: false,
      availableTenants: [],
    }),
}))
