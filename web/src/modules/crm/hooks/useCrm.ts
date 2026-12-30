import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Permission } from '@/shared/constants/permissions'
import { queryKeys } from '@/shared/constants/query-keys'
import { usePermissions } from '@/shared/hooks/usePermissions'
import { toast } from '@/shared/stores/toast.store'
import { crmApi } from '../api/crm.api'
import type { CrmFollowUpsParams, CrmLead, CrmLeadsParams, CrmPipelineStage, CrmProspectsParams } from '../types/crm.types'

// Stages
export function useCrmStages() {
  return useQuery({
    queryKey: queryKeys.crm.stages(),
    queryFn: crmApi.listStages,
  })
}

export function useCreateCrmStage() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (payload: Record<string, unknown>) => crmApi.createStage(payload),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: queryKeys.crm.all })
      toast.success('Etapa criada', 'A etapa do funil foi cadastrada.')
    },
  })
}

export function useUpdateCrmStage() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: ({ id, payload }: { id: string; payload: Record<string, unknown> }) =>
      crmApi.updateStage(id, payload),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: queryKeys.crm.all })
      toast.success('Etapa atualizada', 'As alterações foram salvas.')
    },
  })
}

export function useDeleteCrmStage() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (id: string) => crmApi.deleteStage(id),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: queryKeys.crm.all })
      toast.success('Etapa removida', 'A etapa foi removida do funil.')
    },
  })
}

// Tags
export function useCrmTags() {
  return useQuery({
    queryKey: queryKeys.crm.tags(),
    queryFn: crmApi.listTags,
  })
}

export function useCreateCrmTag() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (payload: Record<string, unknown>) => crmApi.createTag(payload),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: queryKeys.crm.all })
      toast.success('Tag criada', 'A tag foi cadastrada com sucesso.')
    },
  })
}

export function useUpdateCrmTag() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: ({ id, payload }: { id: string; payload: Record<string, unknown> }) =>
      crmApi.updateTag(id, payload),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: queryKeys.crm.all })
      toast.success('Tag atualizada', 'As alterações foram salvas.')
    },
  })
}

export function useDeleteCrmTag() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (id: string) => crmApi.deleteTag(id),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: queryKeys.crm.all })
      toast.success('Tag removida', 'A tag foi removida.')
    },
  })
}

// Leads
export function useCrmLeads(params: CrmLeadsParams = {}) {
  return useQuery({
    queryKey: queryKeys.crm.leads(params as Record<string, unknown>),
    queryFn: () => crmApi.listLeads(params),
  })
}

export function useCrmLead(id: string | undefined) {
  return useQuery({
    queryKey: queryKeys.crm.lead(id ?? ''),
    queryFn: () => crmApi.getLead(id!),
    enabled: Boolean(id),
  })
}

export function useCreateCrmLead() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (payload: Record<string, unknown>) => crmApi.createLead(payload),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: queryKeys.crm.all })
      toast.success('Lead criado', 'O lead foi adicionado ao funil.')
    },
  })
}

export function useUpdateCrmLead(options?: { silent?: boolean }) {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: ({ id, payload }: { id: string; payload: Record<string, unknown> }) =>
      crmApi.updateLead(id, payload),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: queryKeys.crm.all })
      if (!options?.silent) {
        toast.success('Lead atualizado', 'As alterações foram salvas.')
      }
    },
  })
}

/** Muda o lead de etapa na hora; se a API recusar, ele volta para a etapa anterior. */
export function useMoveCrmLead() {
  const qc = useQueryClient()
  const leads = { queryKey: ['crm', 'leads'] }

  return useMutation({
    mutationFn: ({ id, stage }: { id: string; stage: CrmPipelineStage }) => crmApi.updateLead(id, { stage_id: stage.id }),
    onMutate: async ({ id, stage }) => {
      await qc.cancelQueries(leads)
      const previous = qc.getQueriesData<{ data: CrmLead[] }>(leads)
      qc.setQueriesData<{ data: CrmLead[] }>(leads, (current) =>
        current && {
          ...current,
          data: current.data.map((lead) =>
            lead.id === id ? { ...lead, stage, stage_changed_at: new Date().toISOString() } : lead,
          ),
        },
      )

      return { previous }
    },
    onError: (_error, _variables, context) => {
      context?.previous.forEach(([key, data]) => qc.setQueryData(key, data))
      toast.error('Não foi possível mover o lead', 'A alteração foi desfeita.')
    },
    onSettled: () => qc.invalidateQueries({ queryKey: queryKeys.crm.all }),
  })
}

export function useDeleteCrmLead() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (id: string) => crmApi.deleteLead(id),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: queryKeys.crm.all })
      toast.success('Lead removido', 'O lead foi removido do CRM.')
    },
  })
}

export function useCreateCrmLeadActivity() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: ({ leadId, payload }: { leadId: string; payload: Record<string, unknown> }) =>
      crmApi.createLeadActivity(leadId, payload),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: queryKeys.crm.all })
      toast.success('Atividade registrada', 'O histórico do lead foi atualizado.')
    },
  })
}

export function useConvertCrmLead() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: ({ leadId, payload }: { leadId: string; payload: Record<string, unknown> }) =>
      crmApi.convertLead(leadId, payload),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: queryKeys.crm.all })
      toast.success('Lead convertido', 'Cliente e projeto foram criados com sucesso.')
    },
  })
}

// Prospecção por WhatsApp
export function useCrmProspects(params: CrmProspectsParams = {}) {
  return useQuery({
    queryKey: queryKeys.crm.prospects(params as Record<string, unknown>),
    queryFn: () => crmApi.listProspects(params),
    placeholderData: keepPreviousData,
  })
}

export function useCrmProspectSummary() {
  return useQuery({
    queryKey: queryKeys.crm.prospectSummary(),
    queryFn: crmApi.prospectSummary,
  })
}

export function useMarkProspectSent() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (id: string) => crmApi.markProspectSent(id),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: queryKeys.crm.all })
      toast.success('Envio registrado', 'O contato foi para "Enviadas".')
    },
  })
}

export function useUndoProspectSent() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (id: string) => crmApi.undoProspectSent(id),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: queryKeys.crm.all })
      toast.success('Envio desfeito', 'O contato voltou para "A enviar".')
    },
  })
}

export function useDiscardProspect() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: ({ id, reason }: { id: string; reason: string }) => crmApi.discardProspect(id, reason),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: queryKeys.crm.all })
      toast.success('Contato descartado', 'Ele não volta para a lista.')
    },
  })
}

// WhatsApp
export function useCrmWhatsAppMessages(leadId: string) {
  return useQuery({
    queryKey: queryKeys.crm.whatsappMessages(leadId),
    queryFn: () => crmApi.listWhatsAppMessages(leadId),
    refetchInterval: 15_000,
  })
}

export function useCrmWhatsAppSettings() {
  return useQuery({ queryKey: queryKeys.crm.whatsappSettings(), queryFn: crmApi.getWhatsAppSettings })
}

export function useUpdateCrmWhatsAppSettings() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (payload: Record<string, unknown>) => crmApi.updateWhatsAppSettings(payload),
    onSuccess: (settings) => {
      qc.setQueryData(queryKeys.crm.whatsappSettings(), settings)
      toast.success('WhatsApp salvo', 'O número comercial foi atualizado.')
    },
  })
}

// SDR
export function useLeadSdr(leadId: string, enabled: boolean) {
  return useQuery({
    queryKey: queryKeys.crm.leadSdr(leadId),
    queryFn: () => crmApi.getLeadSdr(leadId),
    refetchInterval: 15_000,
    enabled,
  })
}

export type LeadSdrAction = { type: 'pause' | 'resume' } | { type: 'approve'; id: string; text: string } | { type: 'discard'; id: string }

export function useLeadSdrAction(leadId: string) {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (action: LeadSdrAction) => {
      if (action.type === 'approve') return crmApi.approveSdrDraft(action.id, action.text)
      if (action.type === 'discard') return crmApi.discardSdrDraft(action.id)

      return crmApi.setLeadSdr(leadId, action.type)
    },
    onSuccess: (sdr) => {
      qc.setQueryData(queryKeys.crm.leadSdr(leadId), sdr)
    },
    // Também depois de um erro: o motivo costuma ser a conversa ter andado.
    onSettled: () => {
      qc.invalidateQueries({ queryKey: queryKeys.crm.leadSdr(leadId) })
      qc.invalidateQueries({ queryKey: queryKeys.crm.whatsappMessages(leadId) })
      qc.invalidateQueries({ queryKey: queryKeys.crm.sdrQueue() })
    },
  })
}

/** Conversas em que o SDR espera uma pessoa. */
export function useSdrQueue() {
  const { can } = usePermissions()
  return useQuery({
    queryKey: queryKeys.crm.sdrQueue(),
    queryFn: crmApi.sdrQueue,
    refetchInterval: 60_000,
    enabled: can(Permission.CRM_READ),
  })
}

export function useSdrSettings(enabled: boolean) {
  return useQuery({ queryKey: queryKeys.crm.sdrSettings(), queryFn: crmApi.getSdrSettings, enabled })
}

export function useUpdateSdrSettings() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: crmApi.updateSdrSettings,
    onSuccess: (settings) => {
      qc.setQueryData(queryKeys.crm.sdrSettings(), settings)
      toast.success('SDR salvo', settings.enabled ? 'O SDR está ligado.' : 'O SDR está desligado.')
    },
  })
}

// Follow-ups
export function useCrmFollowUps(params: CrmFollowUpsParams, options: { enabled?: boolean; refetchInterval?: number } = {}) {
  return useQuery({
    queryKey: queryKeys.crm.followUps({ ...params }),
    queryFn: () => crmApi.listFollowUps({ ...params }),
    placeholderData: keepPreviousData,
    ...options,
  })
}

/** Follow-ups pendentes de hoje ou atrasados. */
export function useDueFollowUpCount(): number {
  const { can } = usePermissions()
  const due = useCrmFollowUps(
    { pending: 1, due_until: endOfToday(), per_page: 1 },
    { enabled: can(Permission.CRM_READ), refetchInterval: 5 * 60_000 },
  )

  return due.data?.meta.total ?? 0
}

export function endOfToday(): string {
  const date = new Date()
  date.setHours(23, 59, 59, 0)
  return date.toISOString()
}

export function useCreateCrmFollowUp() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (payload: Record<string, unknown>) => crmApi.createFollowUp(payload),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: queryKeys.crm.all })
      toast.success('Follow-up agendado', 'O lembrete foi adicionado ao lead.')
    },
  })
}

export function useUpdateCrmFollowUp() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: ({ id, payload }: { id: string; payload: Record<string, unknown> }) =>
      crmApi.updateFollowUp(id, payload),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: queryKeys.crm.all })
      toast.success('Follow-up atualizado', 'As alterações foram salvas.')
    },
  })
}

export function useDeleteCrmFollowUp() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (id: string) => crmApi.deleteFollowUp(id),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: queryKeys.crm.all })
      toast.success('Follow-up removido', 'O follow-up foi excluído.')
    },
  })
}

// Reports
export function useCrmFunnelReport() {
  return useQuery({
    queryKey: queryKeys.crm.funnelReport(),
    queryFn: crmApi.funnelReport,
  })
}

// Assignees
export function useCrmAssignees(enabled = true) {
  return useQuery({
    queryKey: queryKeys.crm.assignees(),
    queryFn: crmApi.listAssignees,
    enabled,
    staleTime: 60_000,
  })
}
