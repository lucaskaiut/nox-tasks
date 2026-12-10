export type FinanceAccountType = 'checking' | 'savings' | 'cash' | 'digital' | 'credit_card'
export type FinanceTransactionType = 'income' | 'expense'
export type FinanceTransactionStatus = 'pending' | 'paid' | 'cancelled'

export interface FinanceAccount {
  id: string
  name: string
  type: FinanceAccountType
  type_label: string
  currency: string
  initial_balance: number
  current_balance: number
  is_active: boolean
  notes: string | null
  created_at: string | null
  updated_at: string | null
}

export interface FinanceCategory {
  id: string
  name: string
  type: FinanceTransactionType
  type_label: string
  color: string | null
  is_active: boolean
  created_at: string | null
  updated_at: string | null
}

export interface FinanceTransaction {
  id: string
  type: FinanceTransactionType
  type_label: string
  status: FinanceTransactionStatus
  status_label: string
  description: string
  amount: number
  due_date: string
  paid_at: string | null
  competence_date: string | null
  reference: string | null
  notes: string | null
  account: { id: string; name: string; type: FinanceAccountType } | null
  category: { id: string; name: string; type: FinanceTransactionType; color: string | null } | null
  client: { id: string; name: string } | null
  project: { id: string; name: string } | null
  created_at: string | null
  updated_at: string | null
}

export interface CashFlowReport {
  period: {
    start_date: string
    end_date: string
  }
  consolidated_balance: number
  accounts: Array<{
    id: string
    name: string
    type: FinanceAccountType
    currency: string
    current_balance: number
  }>
  realized: {
    income: number
    expense: number
    net: number
  }
  projected: {
    income: number
    expense: number
    net: number
  }
  overdue: {
    receivable: number
    receivable_count: number
    payable: number
    payable_count: number
  }
  by_category: Array<{
    category_id: string | null
    category_name: string
    type: FinanceTransactionType
    total: number
    count: number
  }>
}

export interface ProfitabilityClientRow {
  client_id: string
  client_name: string
  revenue: number
  cost: number
  margin: number
  margin_percent: number | null
  transactions_count: number
}

export interface ProfitabilityProjectRow {
  project_id: string
  project_name: string
  client_id: string | null
  client_name: string | null
  revenue: number
  cost: number
  margin: number
  margin_percent: number | null
  transactions_count: number
}

export interface ProfitabilityReport {
  scope: 'paid' | 'all'
  period: {
    start_date: string | null
    end_date: string | null
  }
  by_client: ProfitabilityClientRow[]
  by_project: ProfitabilityProjectRow[]
}

export interface FinanceTransactionsParams {
  page?: number
  per_page?: number
  search?: string
  type?: FinanceTransactionType | ''
  status?: FinanceTransactionStatus | ''
  overdue?: boolean
  account_id?: string
  category_id?: string
  client_id?: string
  project_id?: string
  due_from?: string
  due_to?: string
}

export interface FinanceOptionItem {
  id: string
  name: string
  client_id?: string | null
}

export const ACCOUNT_TYPE_OPTIONS: Array<{ value: FinanceAccountType; label: string }> = [
  { value: 'checking', label: 'Conta corrente' },
  { value: 'digital', label: 'Conta digital' },
  { value: 'savings', label: 'Poupança' },
  { value: 'cash', label: 'Caixa' },
  { value: 'credit_card', label: 'Cartão de crédito' },
]

export const TRANSACTION_TYPE_OPTIONS: Array<{ value: FinanceTransactionType; label: string }> = [
  { value: 'income', label: 'Receita' },
  { value: 'expense', label: 'Despesa' },
]

export const TRANSACTION_STATUS_OPTIONS: Array<{ value: FinanceTransactionStatus; label: string }> = [
  { value: 'pending', label: 'Pendente' },
  { value: 'paid', label: 'Liquidado' },
  { value: 'cancelled', label: 'Cancelado' },
]
