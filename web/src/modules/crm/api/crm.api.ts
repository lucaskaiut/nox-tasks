import { http } from '@/shared/api/http'
import type { ApiResponse, PaginatedResponse } from '@/shared/types/api'
import type {
  CrmAssigneeOption,
  CrmFollowUp,
  CrmFunnelReport,
  CrmLead,
  CrmLeadActivity,
  CrmLeadConvertResult,
  CrmLeadSdr,
  CrmLeadTag,
  CrmLeadsParams,
  CrmPipelineStage,
  CrmProspectsParams,
  CrmProspectSummary,
  CrmSdrQueueItem,
  CrmSdrSettings,
  CrmWhatsAppMessage,
  CrmWhatsAppSettings,
} from '../types/crm.types'

function cleanParams<T extends Record<string, unknown>>(params: T): Record<string, unknown> {
  const cleaned: Record<string, unknown> = {}
  for (const [key, value] of Object.entries(params)) {
    if (value !== undefined && value !== null && value !== '') {
      cleaned[key] = value
    }
  }
  return cleaned
}

export const crmApi = {
  // Stages
  async listStages(): Promise<CrmPipelineStage[]> {
    const { data } = await http.get<ApiResponse<CrmPipelineStage[]>>('/crm/stages')
    return data.data
  },

  async createStage(payload: Record<string, unknown>): Promise<CrmPipelineStage> {
    const { data } = await http.post<ApiResponse<CrmPipelineStage>>('/crm/stages', payload)
    return data.data
  },

  async updateStage(id: string, payload: Record<string, unknown>): Promise<CrmPipelineStage> {
    const { data } = await http.patch<ApiResponse<CrmPipelineStage>>(`/crm/stages/${id}`, payload)
    return data.data
  },

  async deleteStage(id: string): Promise<void> {
    await http.delete(`/crm/stages/${id}`)
  },

  // Tags
  async listTags(): Promise<CrmLeadTag[]> {
    const { data } = await http.get<ApiResponse<CrmLeadTag[]>>('/crm/tags')
    return data.data
  },

  async createTag(payload: Record<string, unknown>): Promise<CrmLeadTag> {
    const { data } = await http.post<ApiResponse<CrmLeadTag>>('/crm/tags', payload)
    return data.data
  },

  async updateTag(id: string, payload: Record<string, unknown>): Promise<CrmLeadTag> {
    const { data } = await http.patch<ApiResponse<CrmLeadTag>>(`/crm/tags/${id}`, payload)
    return data.data
  },

  async deleteTag(id: string): Promise<void> {
    await http.delete(`/crm/tags/${id}`)
  },

  // Leads
  async listLeads(params: CrmLeadsParams = {}): Promise<PaginatedResponse<CrmLead>> {
    const { data } = await http.get<PaginatedResponse<CrmLead>>('/crm/leads', {
      params: cleanParams(params as Record<string, unknown>),
    })
    return data
  },

  async getLead(id: string): Promise<CrmLead> {
    const { data } = await http.get<ApiResponse<CrmLead>>(`/crm/leads/${id}`)
    return data.data
  },

  async createLead(payload: Record<string, unknown>): Promise<CrmLead> {
    const { data } = await http.post<ApiResponse<CrmLead>>('/crm/leads', payload)
    return data.data
  },

  async updateLead(id: string, payload: Record<string, unknown>): Promise<CrmLead> {
    const { data } = await http.patch<ApiResponse<CrmLead>>(`/crm/leads/${id}`, payload)
    return data.data
  },

  async deleteLead(id: string): Promise<void> {
    await http.delete(`/crm/leads/${id}`)
  },

  async createLeadActivity(leadId: string, payload: Record<string, unknown>): Promise<CrmLeadActivity> {
    const { data } = await http.post<ApiResponse<CrmLeadActivity>>(
      `/crm/leads/${leadId}/activities`,
      payload,
    )
    return data.data
  },

  async convertLead(leadId: string, payload: Record<string, unknown>): Promise<CrmLeadConvertResult> {
    const { data } = await http.post<ApiResponse<CrmLeadConvertResult>>(
      `/crm/leads/${leadId}/convert`,
      payload,
    )
    return data.data
  },

  // Prospecção por WhatsApp
  async listProspects(params: CrmProspectsParams = {}): Promise<PaginatedResponse<CrmLead>> {
    const { data } = await http.get<PaginatedResponse<CrmLead>>('/crm/prospects', {
      params: cleanParams(params as Record<string, unknown>),
    })
    return data
  },

  async prospectSummary(): Promise<CrmProspectSummary> {
    const { data } = await http.get<ApiResponse<CrmProspectSummary>>('/crm/prospects/summary')
    return data.data
  },

  async markProspectSent(id: string): Promise<CrmLead> {
    const { data } = await http.post<ApiResponse<CrmLead>>(`/crm/prospects/${id}/sent`)
    return data.data
  },

  async undoProspectSent(id: string): Promise<CrmLead> {
    const { data } = await http.delete<ApiResponse<CrmLead>>(`/crm/prospects/${id}/sent`)
    return data.data
  },

  async discardProspect(id: string, reason: string): Promise<CrmLead> {
    const { data } = await http.post<ApiResponse<CrmLead>>(`/crm/prospects/${id}/discard`, { reason })
    return data.data
  },

  // WhatsApp
  async listWhatsAppMessages(leadId: string): Promise<CrmWhatsAppMessage[]> {
    const { data } = await http.get<ApiResponse<CrmWhatsAppMessage[]>>(`/crm/leads/${leadId}/whatsapp-messages`)
    return data.data
  },

  async getWhatsAppSettings(): Promise<CrmWhatsAppSettings> {
    const { data } = await http.get<ApiResponse<CrmWhatsAppSettings>>('/crm/whatsapp-settings')
    return data.data
  },

  async updateWhatsAppSettings(payload: Record<string, unknown>): Promise<CrmWhatsAppSettings> {
    const { data } = await http.put<ApiResponse<CrmWhatsAppSettings>>('/crm/whatsapp-settings', payload)
    return data.data
  },

  // SDR
  async getLeadSdr(leadId: string): Promise<CrmLeadSdr> {
    const { data } = await http.get<ApiResponse<CrmLeadSdr>>(`/crm/leads/${leadId}/sdr`)
    return data.data
  },

  async setLeadSdr(leadId: string, action: 'pause' | 'resume'): Promise<CrmLeadSdr> {
    const { data } = await http.post<ApiResponse<CrmLeadSdr>>(`/crm/leads/${leadId}/sdr/${action}`)
    return data.data
  },

  async approveSdrDraft(id: string, text: string): Promise<CrmLeadSdr> {
    const { data } = await http.post<ApiResponse<CrmLeadSdr>>(`/crm/sdr/runs/${id}/approve`, { text })
    return data.data
  },

  async discardSdrDraft(id: string): Promise<CrmLeadSdr> {
    const { data } = await http.post<ApiResponse<CrmLeadSdr>>(`/crm/sdr/runs/${id}/discard`)
    return data.data
  },

  async sdrQueue(): Promise<CrmSdrQueueItem[]> {
    const { data } = await http.get<ApiResponse<CrmSdrQueueItem[]>>('/crm/sdr/queue')
    return data.data
  },

  async getSdrSettings(): Promise<CrmSdrSettings> {
    const { data } = await http.get<ApiResponse<CrmSdrSettings>>('/crm/sdr/settings')
    return data.data
  },

  async updateSdrSettings(payload: Omit<CrmSdrSettings, 'channels'>): Promise<CrmSdrSettings> {
    const { data } = await http.put<ApiResponse<CrmSdrSettings>>('/crm/sdr/settings', payload)
    return data.data
  },

  // Follow-ups
  async listFollowUps(params: Record<string, unknown> = {}): Promise<PaginatedResponse<CrmFollowUp>> {
    const { data } = await http.get<PaginatedResponse<CrmFollowUp>>('/crm/follow-ups', {
      params: cleanParams(params),
    })
    return data
  },

  async createFollowUp(payload: Record<string, unknown>): Promise<CrmFollowUp> {
    const { data } = await http.post<ApiResponse<CrmFollowUp>>('/crm/follow-ups', payload)
    return data.data
  },

  async updateFollowUp(id: string, payload: Record<string, unknown>): Promise<CrmFollowUp> {
    const { data } = await http.patch<ApiResponse<CrmFollowUp>>(`/crm/follow-ups/${id}`, payload)
    return data.data
  },

  async deleteFollowUp(id: string): Promise<void> {
    await http.delete(`/crm/follow-ups/${id}`)
  },

  // Reports
  async funnelReport(): Promise<CrmFunnelReport> {
    const { data } = await http.get<ApiResponse<CrmFunnelReport>>('/crm/reports/funnel')
    return data.data
  },

  // Reference options (users/assignees)
  async listAssignees(): Promise<CrmAssigneeOption[]> {
    try {
      const { data } = await http.get<ApiResponse<CrmAssigneeOption[]> | PaginatedResponse<CrmAssigneeOption>>(
        '/users',
        { params: { per_page: 100 } },
      )
      return Array.isArray(data.data) ? data.data : []
    } catch {
      return []
    }
  },
}
