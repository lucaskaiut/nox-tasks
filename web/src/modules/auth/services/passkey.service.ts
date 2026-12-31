import { http } from '@/shared/api/http'
import { ensureCsrfCookie } from '@/shared/api/csrf'
import type { ApiResponse } from '@/shared/types/api'
import { createPasskey, deviceName, readPasskey, type PublicKeyJson } from '../lib/webauthn'

export interface Passkey {
  id: number
  name: string
  credential_id: string
  last_used_at: string | null
  created_at: string | null
}

const post = async <T>(url: string, body?: unknown) => (await http.post<ApiResponse<T>>(url, body)).data.data

export const passkeyService = {
  async list(): Promise<Passkey[]> {
    return (await http.get<ApiResponse<Passkey[]>>('/auth/passkeys')).data.data
  },

  async enable(password?: string): Promise<Passkey> {
    const options = await post<PublicKeyJson>('/auth/passkeys/options', { password })
    const credential = await createPasskey(options)

    return post<Passkey>('/auth/passkeys', { name: deviceName(navigator.userAgent, navigator.maxTouchPoints), credential })
  },

  /** Devolve o identificador da digital usada. */
  async login(): Promise<string> {
    await ensureCsrfCookie()
    const credential = await readPasskey(await post<PublicKeyJson>('/auth/passkeys/login/options'))
    await post('/auth/passkeys/login', { credential })

    return credential.id
  },

  async remove(id: number): Promise<void> {
    await http.delete(`/auth/passkeys/${id}`)
  },
}
