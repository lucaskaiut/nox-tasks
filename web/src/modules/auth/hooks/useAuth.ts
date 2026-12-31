import { useMutation, useQueryClient } from '@tanstack/react-query'
import { useLocation, useNavigate } from 'react-router'
import { clearScreenState } from '@/shared/mobile'
import { destinationFrom } from '@/shared/utils/destination'
import { isApiError } from '@/shared/api/errors'
import { toast } from '@/shared/stores/toast.store'
import { useSessionStore } from '@/shared/stores/session.store'
import { useTenantContextStore } from '@/shared/stores/tenant.store'
import { passkeyService } from '../services/passkey.service'
import { offerPasskey, rememberPasskey } from './usePasskeys'
import { authService, sessionQueryOptions } from '../services/auth.service'

function useAuthenticate() {
  const queryClient = useQueryClient()
  const setSession = useSessionStore((state) => state.setSession)
  const navigate = useNavigate()
  const location = useLocation()

  return async () => {
    const session = await queryClient.fetchQuery({ ...sessionQueryOptions, staleTime: 0 })
    setSession(session)
    navigate(destinationFrom(location.state, session.user.id), { replace: true })
  }
}

export function useLogin() {
  const authenticate = useAuthenticate()

  return useMutation({
    mutationFn: authService.login,
    onSuccess: async () => {
      await authenticate()
      toast.success('Login realizado', 'Bem-vindo de volta!')
      void offerPasskey()
    },
  })
}

export function usePasskeyLogin() {
  const authenticate = useAuthenticate()

  return useMutation({
    mutationFn: passkeyService.login,
    onSuccess: async (credentialId) => {
      rememberPasskey(credentialId)
      await authenticate()
    },
  })
}

export function useRegister() {
  const authenticate = useAuthenticate()

  return useMutation({
    mutationFn: authService.register,
    onSuccess: async () => {
      await authenticate()
      toast.success('Conta criada com sucesso', 'Seu ambiente está pronto para uso.')
    },
  })
}

export function useLogout() {
  const queryClient = useQueryClient()
  const setGuest = useSessionStore((state) => state.setGuest)
  const clearSelectedTenantId = useTenantContextStore((state) => state.clearSelectedTenantId)
  const navigate = useNavigate()

  const finish = () => {
    setGuest({ signedOut: true })
    clearScreenState()
    clearSelectedTenantId()
    queryClient.clear()
    navigate('/auth/login', { replace: true })
  }

  return useMutation({
    mutationFn: authService.logout,
    onError: (error) => {
      // 401: a sessão já tinha acabado. No resto o cookie segue válido — não fingir que saiu.
      if (isApiError(error) && error.status === 401) finish()
      else toast.error('Você ainda não saiu', 'Não foi possível falar com o servidor. Tente de novo quando a conexão voltar.')
    },
    onSuccess: finish,
  })
}
