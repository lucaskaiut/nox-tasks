import type { ListParams } from '@/shared/types/api'

export const queryKeys = {
  session: ['session'] as const,
  passkeys: ['passkeys'] as const,

  users: {
    all: ['users'] as const,
    list: (params: ListParams) => ['users', 'list', params] as const,
    detail: (id: string) => ['users', 'detail', id] as const,
  },

  roles: {
    all: ['roles'] as const,
    list: (params: ListParams) => ['roles', 'list', params] as const,
    detail: (id: number) => ['roles', 'detail', id] as const,
  },

  apiTokens: {
    all: ['api-tokens'] as const,
    list: () => ['api-tokens', 'list'] as const,
  },

  webhooks: {
    all: ['webhooks'] as const,
    list: () => ['webhooks', 'list'] as const,
    detail: (id: number) => ['webhooks', 'detail', id] as const,
    logs: (id: number) => ['webhooks', 'logs', id] as const,
    events: () => ['webhooks', 'events'] as const,
  },

  audit: {
    list: (params: ListParams & { action?: string }) => ['audit', 'list', params] as const,
  },

  tenants: {
    all: ['tenants'] as const,
    children: (params: ListParams) => ['tenants', 'children', params] as const,
  },

  assistant: {
    all: ['assistant'] as const,
    conversations: (params: ListParams & { search?: string }) =>
      ['assistant', 'conversations', params] as const,
    conversation: (id: string) => ['assistant', 'conversation', id] as const,
  },

  billing: {
    all: ['billing'] as const,
    plans: {
      all: ['billing', 'plans'] as const,
      list: () => ['billing', 'plans', 'list'] as const,
      detail: (id: string) => ['billing', 'plans', 'detail', id] as const,
      catalog: () => ['billing', 'plans', 'catalog'] as const,
    },
    subscription: {
      current: () => ['billing', 'subscription'] as const,
    },
    gateways: {
      list: () => ['billing', 'gateways'] as const,
    },
    invoices: {
      list: () => ['billing', 'invoices', 'list'] as const,
      detail: (id: string) => ['billing', 'invoices', 'detail', id] as const,
    },
  },

  finance: {
    all: ['finance'] as const,
    accounts: () => ['finance', 'accounts'] as const,
    categories: (type?: string) => ['finance', 'categories', type ?? 'all'] as const,
    transactions: (params: Record<string, unknown>) => ['finance', 'transactions', params] as const,
    cashFlow: (params: { start_date?: string; end_date?: string }) =>
      ['finance', 'cash-flow', params] as const,
    profitability: (params: { start_date?: string; end_date?: string; scope?: string }) =>
      ['finance', 'profitability', params] as const,
    clients: () => ['finance', 'clients'] as const,
    projects: () => ['finance', 'projects'] as const,
  },

  aiChannels: {
    all: ['ai-channels'] as const,
    drivers: () => ['ai-channels', 'drivers'] as const,
    list: () => ['ai-channels', 'list'] as const,
  },
  crm: {
    all: ['crm'] as const,
    stages: () => ['crm', 'stages'] as const,
    tags: () => ['crm', 'tags'] as const,
    leads: (params: Record<string, unknown>) => ['crm', 'leads', params] as const,
    lead: (id: string) => ['crm', 'lead', id] as const,
    prospects: (params: Record<string, unknown>) => ['crm', 'prospects', params] as const,
    prospectSummary: () => ['crm', 'prospects', 'summary'] as const,
    followUps: (params: Record<string, unknown>) => ['crm', 'follow-ups', params] as const,
    whatsappMessages: (leadId: string) => ['crm', 'whatsapp-messages', leadId] as const,
    whatsappSettings: () => ['crm', 'whatsapp-settings'] as const,
    leadSdr: (leadId: string) => ['crm', 'lead-sdr', leadId] as const,
    sdrQueue: () => ['crm', 'sdr-queue'] as const,
    sdrSettings: () => ['crm', 'sdr-settings'] as const,
    funnelReport: () => ['crm', 'reports', 'funnel'] as const,
    assignees: () => ['crm', 'assignees'] as const,
  },
} as const
