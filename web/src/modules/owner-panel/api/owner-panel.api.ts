import { http } from '@/shared/api/http'
import type { ApiResponse } from '@/shared/types/api'
import type { OwnerPanelData, OwnerPanelPeriod } from '../types/owner-panel.types'

export const ownerPanelApi = {
  async get(period: OwnerPanelPeriod): Promise<OwnerPanelData> {
    const { data } = await http.get<ApiResponse<OwnerPanelData>>('/owner-panel', {
      params: { period },
    })
    return data.data
  },
}
