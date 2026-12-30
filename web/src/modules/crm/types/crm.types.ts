export type CrmStageOutcome = 'open' | 'qualified' | 'won' | 'lost'

export type CrmActivityType =
  | 'note'
  | 'call'
  | 'email'
  | 'meeting'
  | 'whatsapp'
  | 'stage_changed'
  | 'converted'
  | 'follow_up'
  | 'system'

export type CrmManualActivityType = 'note' | 'call' | 'email' | 'meeting' | 'whatsapp'

export interface CrmPipelineStage {
  id: string
  name: string
  color: string
  outcome: CrmStageOutcome
  position: number
  leads_count?: number
  created_at?: string | null
  updated_at?: string | null
}

export interface CrmLeadTag {
  id: string
  name: string
  color: string
  created_at?: string | null
}

export interface CrmLeadActivity {
  id: string
  type: CrmActivityType
  body: string
  meta: Record<string, unknown> | null
  user: { id: string; name: string } | null
  created_at: string | null
}

export interface CrmFollowUp {
  id: string
  lead_id: string | null
  lead?: {
    id: string
    name: string
    company_name: string | null
    phone: string | null
    whatsapp_number: string | null
    stage: string | null
  } | null
  title: string
  notes: string | null
  due_at: string | null
  completed_at: string | null
  is_completed: boolean
  /** O SDR envia sozinho na hora marcada. */
  sent_by_sdr: boolean
  assignee: { id: string; name: string } | null
  created_at?: string | null
  updated_at?: string | null
}

export interface CrmLead {
  id: string
  name: string
  company_name: string | null
  email: string | null
  phone: string | null
  whatsapp_number: string | null
  source: string | null
  segment: string | null
  city: string | null
  website: string | null
  source_url: string | null
  external_ref: string | null
  status: CrmStageOutcome
  estimated_value: number | null
  notes: string | null
  whatsapp_message: string | null
  whatsapp_sent_at: string | null
  attribution: Record<string, unknown> | null
  lost_reason: string | null
  stage: {
    id: string
    name: string
    color: string
    outcome: CrmStageOutcome
  } | null
  assignee: {
    id: string
    name: string
  } | null
  client_id: string | null
  project_id: string | null
  tags?: CrmLeadTag[]
  activities?: CrmLeadActivity[]
  follow_ups?: CrmFollowUp[]
  stage_changed_at: string | null
  last_activity_at: string | null
  converted_at: string | null
  created_at: string | null
  updated_at: string | null
}

export interface CrmWhatsAppMessage {
  id: string
  author: 'lead' | 'team' | 'sdr'
  type: string
  body: string | null
  transcription: string | null
  status: 'pending' | 'sent' | 'delivered' | 'read' | 'failed' | null
  error: string | null
  occurred_at: string
}

export interface CrmWhatsAppSettings {
  phone_number_id: string | null
  falow_account_id: string | null
  has_falow_token: boolean
  notify_user_id: string | null
  checked_at: string | null
  check_error: string | null
}

export type CrmSdrState = 'active' | 'paused' | 'handed_off' | 'closed' | 'opted_out'

export interface CrmSdrDraft {
  id: string
  text: string
  reason: string | null
  /** O que o sistema estranhou no texto, como um preço fora do cadastro. */
  warning: string | null
  closes: boolean
  created_at: string
}

export interface CrmLeadSdr {
  enabled: boolean
  state: CrmSdrState
  reason: string | null
  summary: string | null
  suggestion: string | null
  draft: CrmSdrDraft | null
}

export interface CrmSdrQueueItem {
  lead_id: string
  lead_name: string
  kind: 'draft' | 'handed_off'
  text: string | null
  since: string
}

export interface CrmSdrOffer {
  name: string
  price: string
  details: string | null
}

export interface CrmSdrSettings {
  enabled: boolean
  mode: 'draft' | 'auto'
  follow_ups: boolean
  channel_id: string | null
  instructions: string
  offers: CrmSdrOffer[]
  max_replies_per_lead: number
  max_replies_per_day: number
  channels: Array<{ id: string; name: string; is_active: boolean }>
}

export interface CrmFollowUpsParams {
  /** `1` pendentes, `0` concluídos. */
  pending?: 0 | 1
  due_from?: string
  due_until?: string
  page?: number
  per_page?: number
}

export interface CrmLeadsParams {
  stage_id?: string
  status?: CrmStageOutcome | ''
  assigned_to?: string
  tag_id?: string
  converted?: boolean
  search?: string
  per_page?: number
  page?: number
}

export type CrmProspectQueue = 'pending' | 'sent' | 'discarded'

export interface CrmProspectsParams {
  queue?: CrmProspectQueue
  segment?: string
  city?: string
  search?: string
  per_page?: number
  page?: number
}

export interface CrmProspectSummary {
  pending: number
  sent: number
  sent_today: number
  discarded: number
  segments: string[]
  cities: string[]
}

export function whatsappUrl(number: string, message?: string | null): string {
  const text = message?.trim()
  return `https://wa.me/${number}${text ? `?text=${encodeURIComponent(text)}` : ''}`
}

export interface CrmFunnelStageStat {
  stage_id: string
  name: string
  color: string
  outcome: CrmStageOutcome
  position: number
  leads_count: number
  total_value: number
  share_rate: number
}

export interface CrmFunnelReport {
  summary: {
    total_leads: number
    open_leads: number
    won_leads: number
    lost_leads: number
    converted_leads: number
    pipeline_value: number
    won_value: number
    conversion_rate: number
  }
  stages: CrmFunnelStageStat[]
}

export interface CrmAssigneeOption {
  id: string
  name: string
  email?: string
}

export interface CrmLeadConvertResult {
  lead: CrmLead
  client: { id: string; name: string }
  project: { id: string; name: string }
}

export const CRM_STAGE_OUTCOME_OPTIONS: Array<{ value: CrmStageOutcome; label: string }> = [
  { value: 'open', label: 'Em aberto' },
  { value: 'qualified', label: 'Qualificado' },
  { value: 'won', label: 'Ganho' },
  { value: 'lost', label: 'Perdido' },
]

export const CRM_STAGE_OUTCOME_LABEL: Record<CrmStageOutcome, string> = {
  open: 'Em aberto',
  qualified: 'Qualificado',
  won: 'Ganho',
  lost: 'Perdido',
}

export const CRM_MANUAL_ACTIVITY_OPTIONS: Array<{ value: CrmManualActivityType; label: string }> = [
  { value: 'note', label: 'Nota' },
  { value: 'call', label: 'Ligação' },
  { value: 'email', label: 'E-mail' },
  { value: 'meeting', label: 'Reunião' },
  { value: 'whatsapp', label: 'WhatsApp' },
]

export const CRM_ACTIVITY_LABEL: Record<CrmActivityType, string> = {
  note: 'Nota',
  call: 'Ligação',
  email: 'E-mail',
  meeting: 'Reunião',
  whatsapp: 'WhatsApp',
  stage_changed: 'Mudança de etapa',
  converted: 'Conversão',
  follow_up: 'Follow-up',
  system: 'Sistema',
}

export const CRM_COLOR_OPTIONS: Array<{ value: string; label: string; dot: string }> = [
  { value: 'slate', label: 'Cinza', dot: '#64748b' },
  { value: 'blue', label: 'Azul', dot: '#3b82f6' },
  { value: 'indigo', label: 'Índigo', dot: '#6366f1' },
  { value: 'violet', label: 'Violeta', dot: '#8b5cf6' },
  { value: 'emerald', label: 'Verde', dot: '#10b981' },
  { value: 'amber', label: 'Âmbar', dot: '#f59e0b' },
  { value: 'rose', label: 'Rosa', dot: '#f43f5e' },
  { value: 'red', label: 'Vermelho', dot: '#ef4444' },
  { value: 'cyan', label: 'Ciano', dot: '#06b6d4' },
]

export function getCrmColorHex(color: string | null | undefined): string {
  if (!color) return '#64748b'
  if (color.startsWith('#')) return color
  return CRM_COLOR_OPTIONS.find((item) => item.value === color)?.dot ?? '#64748b'
}

export function formatTimeInStage(stageChangedAt: string | null | undefined, createdAt?: string | null): string {
  const ref = stageChangedAt ?? createdAt
  if (!ref) return '—'

  const diffMs = Math.max(0, Date.now() - new Date(ref).getTime())
  const minutes = Math.floor(diffMs / 60_000)
  if (minutes < 60) return minutes <= 1 ? 'agora' : `${minutes} min`

  const hours = Math.floor(minutes / 60)
  if (hours < 24) return `${hours}h`

  const days = Math.floor(hours / 24)
  if (days < 30) return `${days}d`

  const months = Math.floor(days / 30)
  return `${months}m`
}
