import { http } from '@/shared/api/http'
import type { ApiResponse, PaginatedResponse } from '@/shared/types/api'
import type {
  CashFlowReport,
  FinanceAccount,
  FinanceCategory,
  FinanceOptionItem,
  FinanceTransaction,
  FinanceTransactionsParams,
  ProfitabilityReport,
} from '../types/finance.types'

function cleanParams<T extends Record<string, unknown>>(params: T): Record<string, unknown> {
  const cleaned: Record<string, unknown> = {}
  for (const [key, value] of Object.entries(params)) {
    if (value !== undefined && value !== null && value !== '') {
      cleaned[key] = value
    }
  }
  return cleaned
}

export const financeApi = {
  // Accounts
  async listAccounts(): Promise<FinanceAccount[]> {
    const { data } = await http.get<ApiResponse<FinanceAccount[]>>('/finance/accounts')
    return data.data
  },

  async createAccount(payload: Record<string, unknown>): Promise<FinanceAccount> {
    const { data } = await http.post<ApiResponse<FinanceAccount>>('/finance/accounts', payload)
    return data.data
  },

  async updateAccount(id: string, payload: Record<string, unknown>): Promise<FinanceAccount> {
    const { data } = await http.patch<ApiResponse<FinanceAccount>>(`/finance/accounts/${id}`, payload)
    return data.data
  },

  async deleteAccount(id: string): Promise<void> {
    await http.delete(`/finance/accounts/${id}`)
  },

  // Categories
  async listCategories(type?: string): Promise<FinanceCategory[]> {
    const { data } = await http.get<ApiResponse<FinanceCategory[]>>('/finance/categories', {
      params: type ? { type } : undefined,
    })
    return data.data
  },

  async createCategory(payload: Record<string, unknown>): Promise<FinanceCategory> {
    const { data } = await http.post<ApiResponse<FinanceCategory>>('/finance/categories', payload)
    return data.data
  },

  async updateCategory(id: string, payload: Record<string, unknown>): Promise<FinanceCategory> {
    const { data } = await http.patch<ApiResponse<FinanceCategory>>(`/finance/categories/${id}`, payload)
    return data.data
  },

  async deleteCategory(id: string): Promise<void> {
    await http.delete(`/finance/categories/${id}`)
  },

  // Transactions
  async listTransactions(params: FinanceTransactionsParams): Promise<PaginatedResponse<FinanceTransaction>> {
    const { data } = await http.get<PaginatedResponse<FinanceTransaction>>('/finance/transactions', {
      params: cleanParams(params as Record<string, unknown>),
    })
    return data
  },

  async createTransaction(payload: Record<string, unknown>): Promise<FinanceTransaction> {
    const { data } = await http.post<ApiResponse<FinanceTransaction>>('/finance/transactions', payload)
    return data.data
  },

  async updateTransaction(id: string, payload: Record<string, unknown>): Promise<FinanceTransaction> {
    const { data } = await http.patch<ApiResponse<FinanceTransaction>>(`/finance/transactions/${id}`, payload)
    return data.data
  },

  async payTransaction(id: string, payload: Record<string, unknown>): Promise<FinanceTransaction> {
    const { data } = await http.post<ApiResponse<FinanceTransaction>>(`/finance/transactions/${id}/pay`, payload)
    return data.data
  },

  async cancelTransaction(id: string): Promise<FinanceTransaction> {
    const { data } = await http.post<ApiResponse<FinanceTransaction>>(`/finance/transactions/${id}/cancel`)
    return data.data
  },

  async deleteTransaction(id: string): Promise<void> {
    await http.delete(`/finance/transactions/${id}`)
  },

  // Reports
  async cashFlow(params: { start_date?: string; end_date?: string }): Promise<CashFlowReport> {
    const { data } = await http.get<ApiResponse<CashFlowReport>>('/finance/reports/cash-flow', {
      params: cleanParams(params),
    })
    return data.data
  },

  async profitability(params: {
    start_date?: string
    end_date?: string
    scope?: 'paid' | 'all'
  }): Promise<ProfitabilityReport> {
    const { data } = await http.get<ApiResponse<ProfitabilityReport>>('/finance/reports/profitability', {
      params: cleanParams(params),
    })
    return data.data
  },

  // Reference options (clients & projects)
  async listClients(): Promise<FinanceOptionItem[]> {
    const { data } = await http.get<ApiResponse<FinanceOptionItem[]> | PaginatedResponse<FinanceOptionItem>>('/clients', {
      params: { per_page: 100 },
    })
    return Array.isArray(data.data) ? data.data : []
  },

  async listProjects(): Promise<FinanceOptionItem[]> {
    const { data } = await http.get<ApiResponse<FinanceOptionItem[]> | PaginatedResponse<FinanceOptionItem>>('/projects', {
      params: { per_page: 100 },
    })
    return Array.isArray(data.data) ? data.data : []
  },
}
