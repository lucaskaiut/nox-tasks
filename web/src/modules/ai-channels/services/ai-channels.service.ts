import { http } from '@/shared/api/http'
import type { ApiResponse } from '@/shared/types/api'

export interface AiChannel {
  id: string
  name: string
  driver: string
  model: string
  has_credential: boolean
  credential_expires_at: string | null
  is_active: boolean
  checked_at: string | null
  check_ok: boolean | null
  check_message: string | null
}

export interface AiDriver {
  driver: string
  label: string
  models: string[]
  default_model: string
  credential_label: string
  credential_hint: string
}

export interface AiChannelPayload {
  name: string
  driver: string
  model: string
  credential: string | null
  is_active: boolean
}

export const aiChannelsService = {
  async list(): Promise<AiChannel[]> {
    const { data } = await http.get<ApiResponse<AiChannel[]>>('/ai-channels')
    return data.data
  },

  async drivers(): Promise<AiDriver[]> {
    const { data } = await http.get<ApiResponse<AiDriver[]>>('/ai-channels/drivers')
    return data.data
  },

  async save(id: string | null, payload: AiChannelPayload): Promise<AiChannel> {
    const { data } = id
      ? await http.put<ApiResponse<AiChannel>>(`/ai-channels/${id}`, payload)
      : await http.post<ApiResponse<AiChannel>>('/ai-channels', payload)
    return data.data
  },

  async check(id: string): Promise<AiChannel> {
    // A primeira resposta do modelo pode passar do tempo padrão.
    const { data } = await http.post<ApiResponse<AiChannel>>(`/ai-channels/${id}/check`, undefined, { timeout: 70_000 })
    return data.data
  },

  async remove(id: string): Promise<void> {
    await http.delete(`/ai-channels/${id}`)
  },
}
