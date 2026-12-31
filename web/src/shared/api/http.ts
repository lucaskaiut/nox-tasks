import axios from 'axios'
import { API_BASE_URL } from '@/shared/api/base-url'
import { parseApiError } from '@/shared/api/errors'
import { useSessionStore } from '@/shared/stores/session.store'
import { useTenantContextStore } from '@/shared/stores/tenant.store'
import { toast, useToastStore } from '@/shared/stores/toast.store'

const OFFLINE_TITLE = 'Sem conexão'
const GUEST_ENDPOINTS = ['/auth/login', '/auth/passkeys/login', '/auth/register', '/auth/me']

/**
 * Instância central de HTTP.
 * Autenticação via cookie HttpOnly (Sanctum stateful) — nenhum token
 * é armazenado no navegador. O cookie XSRF-TOKEN é anexado pelo Axios.
 */
export const http = axios.create({
  baseURL: `${API_BASE_URL}/api`,
  withCredentials: true,
  withXSRFToken: true,
  xsrfCookieName: 'XSRF-TOKEN',
  xsrfHeaderName: 'X-XSRF-TOKEN',
  headers: {
    Accept: 'application/json',
  },
})

http.interceptors.request.use((config) => {
  const { isMaster, availableTenants } = useSessionStore.getState()
  const { selectedTenantId } = useTenantContextStore.getState()
  const homeTenantId = availableTenants.find((tenant) => tenant.is_home)?.id

  // Parent/home selecionado → não envia X-Tenant-Id (contexto do próprio tenant).
  const shouldSendTenantHeader =
    isMaster && Boolean(selectedTenantId) && selectedTenantId !== homeTenantId

  if (shouldSendTenantHeader && selectedTenantId) {
    config.headers.set('X-Tenant-Id', selectedTenantId)
  } else {
    config.headers.delete('X-Tenant-Id')
  }

  return config
})

http.interceptors.response.use(
  (response) => {
    // Um envio que deu certo torna falso o aviso anterior.
    if (response.config.method !== 'get') useToastStore.getState().dismissTitle(OFFLINE_TITLE)

    return response
  },
  (error) => {
    const apiError = parseApiError(error)
    const url = String(error?.config?.url ?? '')
    const isGuestEndpoint = GUEST_ENDPOINTS.some((endpoint) => url.includes(endpoint))

    if (apiError.status === 401 && !isGuestEndpoint) {
      const store = useSessionStore.getState()

      if (store.status === 'authenticated') {
        store.setGuest()
        useTenantContextStore.getState().clearSelectedTenantId()
        toast.warning('Sessão expirada', 'Faça login novamente para continuar.')
      }
    }

    const isWrite = (error?.config?.method ?? 'get').toLowerCase() !== 'get'

    if (isWrite && apiError.status === 0 && !url.includes('/auth/logout')) {
      toast.error(OFFLINE_TITLE, 'Não foi possível concluir. Tente de novo quando a internet voltar.')
    }

    if (isWrite && apiError.status === 422 && !isGuestEndpoint && !/\/pay$/.test(url)) {
      toast.error('Verifique os dados', Object.values(apiError.fieldErrors).flat()[0] ?? apiError.message)
    }

    if (apiError.status === 403) {
      toast.error('Acesso negado', apiError.message)
    }

    if (apiError.status >= 500) {
      toast.error('Erro no servidor', apiError.message)
    }

    return Promise.reject(apiError)
  },
)
