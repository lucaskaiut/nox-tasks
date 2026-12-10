import { z } from 'zod'

export const financeAccountSchema = z.object({
  name: z.string().trim().min(1, 'Informe o nome da conta').max(120, 'Máximo de 120 caracteres'),
  type: z.enum(['checking', 'savings', 'cash', 'digital', 'credit_card']),
  currency: z.string().trim().length(3, 'Use código ISO com 3 letras (ex.: BRL)'),
  initial_balance: z.coerce.number().min(-999999999999.99).max(999999999999.99),
  is_active: z.boolean(),
  notes: z.string().max(2000).optional().or(z.literal('')),
})

export type FinanceAccountFormValues = z.infer<typeof financeAccountSchema>

export const financeCategorySchema = z.object({
  name: z.string().trim().min(1, 'Informe o nome da categoria').max(100, 'Máximo de 100 caracteres'),
  type: z.enum(['income', 'expense']),
  color: z
    .string()
    .trim()
    .regex(/^#[0-9A-Fa-f]{6}$/, 'Informe uma cor hexadecimal (ex.: #2563eb)')
    .optional()
    .or(z.literal('')),
  is_active: z.boolean(),
})

export type FinanceCategoryFormValues = z.infer<typeof financeCategorySchema>

export const financeTransactionSchema = z.object({
  type: z.enum(['income', 'expense']),
  status: z.enum(['pending', 'paid', 'cancelled']).optional(),
  description: z.string().trim().min(1, 'Informe a descrição').max(200, 'Máximo de 200 caracteres'),
  amount: z.coerce.number().positive('O valor deve ser maior que zero').max(999999999999.99),
  due_date: z.string().min(1, 'Informe a data de vencimento'),
  paid_at: z.string().optional().or(z.literal('')),
  competence_date: z.string().optional().or(z.literal('')),
  account_id: z.string().optional().or(z.literal('')),
  category_id: z.string().optional().or(z.literal('')),
  client_id: z.string().optional().or(z.literal('')),
  project_id: z.string().optional().or(z.literal('')),
  reference: z.string().max(100).optional().or(z.literal('')),
  notes: z.string().max(4000).optional().or(z.literal('')),
})

export type FinanceTransactionFormValues = z.infer<typeof financeTransactionSchema>

export const payFinanceTransactionSchema = z.object({
  account_id: z.string().optional().or(z.literal('')),
  paid_at: z.string().min(1, 'Informe a data de liquidação'),
  amount: z.coerce.number().positive('O valor deve ser maior que zero').max(999999999999.99),
})

export type PayFinanceTransactionFormValues = z.infer<typeof payFinanceTransactionSchema>
