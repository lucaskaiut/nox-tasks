import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { queryKeys } from '@/shared/constants/query-keys'
import { toast } from '@/shared/stores/toast.store'
import { financeApi } from '../api/finance.api'
import type { FinanceTransactionsParams } from '../types/finance.types'

export function useFinanceAccounts() {
  return useQuery({
    queryKey: queryKeys.finance.accounts(),
    queryFn: financeApi.listAccounts,
  })
}

export function useCreateFinanceAccount() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (payload: Record<string, unknown>) => financeApi.createAccount(payload),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: queryKeys.finance.all })
      toast.success('Conta criada', 'A conta financeira foi cadastrada com sucesso.')
    },
  })
}

export function useUpdateFinanceAccount() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: ({ id, payload }: { id: string; payload: Record<string, unknown> }) =>
      financeApi.updateAccount(id, payload),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: queryKeys.finance.all })
      toast.success('Conta atualizada', 'As alterações foram salvas.')
    },
  })
}

export function useDeleteFinanceAccount() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (id: string) => financeApi.deleteAccount(id),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: queryKeys.finance.all })
      toast.success('Conta removida', 'A conta foi removida com sucesso.')
    },
  })
}

export function useFinanceCategories(type?: string) {
  return useQuery({
    queryKey: queryKeys.finance.categories(type),
    queryFn: () => financeApi.listCategories(type),
  })
}

export function useCreateFinanceCategory() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (payload: Record<string, unknown>) => financeApi.createCategory(payload),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: queryKeys.finance.all })
      toast.success('Categoria criada', 'A categoria foi cadastrada com sucesso.')
    },
  })
}

export function useUpdateFinanceCategory() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: ({ id, payload }: { id: string; payload: Record<string, unknown> }) =>
      financeApi.updateCategory(id, payload),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: queryKeys.finance.all })
      toast.success('Categoria atualizada', 'As alterações foram salvas.')
    },
  })
}

export function useDeleteFinanceCategory() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (id: string) => financeApi.deleteCategory(id),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: queryKeys.finance.all })
      toast.success('Categoria removida', 'A categoria foi removida com sucesso.')
    },
  })
}

export function useFinanceTransactions(params: FinanceTransactionsParams) {
  return useQuery({
    queryKey: queryKeys.finance.transactions(params as Record<string, unknown>),
    queryFn: () => financeApi.listTransactions(params),
  })
}

export function useCreateFinanceTransaction() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (payload: Record<string, unknown>) => financeApi.createTransaction(payload),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: queryKeys.finance.all })
      toast.success('Lançamento criado', 'O lançamento financeiro foi registrado.')
    },
  })
}

export function useUpdateFinanceTransaction() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: ({ id, payload }: { id: string; payload: Record<string, unknown> }) =>
      financeApi.updateTransaction(id, payload),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: queryKeys.finance.all })
      toast.success('Lançamento atualizado', 'As alterações foram salvas.')
    },
  })
}

export function usePayFinanceTransaction() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: ({ id, payload }: { id: string; payload: Record<string, unknown> }) =>
      financeApi.payTransaction(id, payload),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: queryKeys.finance.all })
      toast.success('Lançamento liquidado', 'O pagamento/recebimento foi registrado.')
    },
  })
}

export function useCancelFinanceTransaction() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (id: string) => financeApi.cancelTransaction(id),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: queryKeys.finance.all })
      toast.success('Lançamento cancelado', 'O lançamento foi marcado como cancelado.')
    },
  })
}

export function useDeleteFinanceTransaction() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (id: string) => financeApi.deleteTransaction(id),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: queryKeys.finance.all })
      toast.success('Lançamento removido', 'O lançamento foi removido com sucesso.')
    },
  })
}

export function useCashFlowReport(params: { start_date?: string; end_date?: string }) {
  return useQuery({
    queryKey: queryKeys.finance.cashFlow(params),
    queryFn: () => financeApi.cashFlow(params),
  })
}

export function useProfitabilityReport(params: {
  start_date?: string
  end_date?: string
  scope?: 'paid' | 'all'
}) {
  return useQuery({
    queryKey: queryKeys.finance.profitability(params),
    queryFn: () => financeApi.profitability(params),
  })
}

export function useFinanceClients(enabled = true) {
  return useQuery({
    queryKey: queryKeys.finance.clients(),
    queryFn: financeApi.listClients,
    enabled,
    staleTime: 60_000,
  })
}

export function useFinanceProjects(enabled = true) {
  return useQuery({
    queryKey: queryKeys.finance.projects(),
    queryFn: financeApi.listProjects,
    enabled,
    staleTime: 60_000,
  })
}
