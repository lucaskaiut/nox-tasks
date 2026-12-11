export type OwnerPanelPeriod = 'today' | '7d' | '30d'

export interface OwnerPanelAttentionTask {
  id: string
  title: string
  priority: 'urgent' | 'high' | 'normal' | 'low' | string
  due_at: string | null
  is_overdue: boolean
  status: {
    name: string
    kind: string
    color: string
  }
  project: {
    id: string
    name: string
  } | null
}

export interface OwnerPanelCashAccount {
  id: string
  name: string
  type: string
  currency: string
  current_balance: number
}

export interface OwnerPanelCash {
  consolidated_balance: number
  accounts: OwnerPanelCashAccount[]
  received_this_month: number
  receivable_next_30d: number
  overdue_receivable: number
  overdue_receivable_count: number
  overdue_payable: number
  overdue_payable_count: number
  mrr: number
}

export interface OwnerPanelCommercialStage {
  stage_id: string
  name: string
  color: string
  outcome: string
  position: number
  leads_count: number
  total_value: number
  share_rate: number
}

export interface OwnerPanelCommercial {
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
  new_this_week: number
  responses_this_week: number
  stages: OwnerPanelCommercialStage[]
}

export interface OwnerPanelClientProject {
  id: string
  name: string
  client_name: string | null
  open_count: number
  overdue_count: number
  completed_this_week_count: number
}

export interface OwnerPanelDeliveryGroup {
  assignee_id: string | null
  assignee_name: string
  count: number
  tasks: Array<{
    id: string
    title: string
    project_name: string | null
    completed_at: string | null
  }>
}

export interface OwnerPanelAgentRun {
  id: string
  status: string
  source: string | null
  created_at: string | null
  started_at: string | null
  finished_at: string | null
  task_identifier: string | null
  task_title: string | null
  input_tokens: number
  output_tokens: number
  summary: string | null
}

export interface OwnerPanelAgentTaskLink {
  id: string
  title: string
  status_name: string
  status_kind: string
  relation: 'waiting' | 'delegated' | 'completed' | 'created'
}

export interface OwnerPanelAgentUsageWindow {
  runs: number
  input_tokens: number
  output_tokens: number
  total_tokens: number
}

export interface OwnerPanelAgent {
  paperclip_id: string
  name: string
  role: string | null
  title: string | null
  status: string
  reports_to: string | null
  level: number
  last_seen_at: string | null
  current_task: {
    task_identifier?: string | null
    task_title?: string | null
    since?: string | null
  } | null
  next_cycle_hint: string | null
  user: {
    id: string
    name: string
  } | null
  runs: OwnerPanelAgentRun[]
  tasks: {
    created_count: number
    completed_count: number
    delegated_count: number
    waiting_count: number
    recent_links: OwnerPanelAgentTaskLink[]
  }
  usage: {
    today: OwnerPanelAgentUsageWindow
    week: OwnerPanelAgentUsageWindow
  }
}

export interface OwnerPanelActivityItem {
  id: string
  type: 'agent_run' | 'task_created' | 'task_completed' | 'finance_transaction'
  occurred_at: string | null
  title: string
  subtitle: string | null
  actor: string | null
  meta: Record<string, unknown>
  link: string | null
}

export interface OwnerPanelData {
  period: OwnerPanelPeriod
  generated_at: string
  company: {
    needs_attention: OwnerPanelAttentionTask[]
    cash: OwnerPanelCash
    commercial: OwnerPanelCommercial
    clients: OwnerPanelClientProject[]
    deliveries: OwnerPanelDeliveryGroup[]
  }
  team: OwnerPanelAgent[]
  recent_activity: OwnerPanelActivityItem[]
}
