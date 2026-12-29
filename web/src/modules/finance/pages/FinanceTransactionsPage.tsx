import { useMemo, useState } from 'react'
import {
  Ban,
  CheckCircle2,
  Pencil,
  Plus,
  ReceiptText,
  Trash2,
} from 'lucide-react'
import {
  Badge,
  Button,
  ConfirmDialog,
  DataTable,
  EmptyState,
  Field,
  FilterBar,
  Input,
  Modal,
  Page,
  PageContent,
  PageHeader,
  Pagination,
  Select,
  Switch,
  Textarea,
  type Column,
} from '@/shared/design-system'
import { Can } from '@/app/guards/PermissionGuard'
import { FilterPanel, FilterRow, useScreenState } from '@/shared/mobile'
import { Permission } from '@/shared/constants/permissions'
import { useDebounce } from '@/shared/hooks/useDebounce'
import { usePermissions } from '@/shared/hooks/usePermissions'
import { formatCurrency, formatDate, toLocalIsoDate } from '@/shared/utils/format'
import {
  useCancelFinanceTransaction,
  useCreateFinanceTransaction,
  useDeleteFinanceTransaction,
  useFinanceAccounts,
  useFinanceCategories,
  useFinanceClients,
  useFinanceProjects,
  useFinanceTransactions,
  usePayFinanceTransaction,
  useUpdateFinanceTransaction,
} from '../hooks/useFinance'
import {
  financeTransactionSchema,
  payFinanceTransactionSchema,
} from '../schemas/finance.schemas'
import {
  TRANSACTION_STATUS_OPTIONS,
  TRANSACTION_TYPE_OPTIONS,
  type FinanceTransaction,
  type FinanceTransactionStatus,
  type FinanceTransactionType,
} from '../types/finance.types'

interface TransactionFormState {
  type: FinanceTransactionType
  description: string
  amount: string
  due_date: string
  competence_date: string
  account_id: string
  category_id: string
  client_id: string
  project_id: string
  reference: string
  notes: string
}

interface PayFormState {
  account_id: string
  paid_at: string
  amount: string
}

function emptyTxForm(): TransactionFormState {
  return {
    type: 'expense',
    description: '',
    amount: '',
    due_date: toLocalIsoDate(),
    competence_date: '',
    account_id: '',
    category_id: '',
    client_id: '',
    project_id: '',
    reference: '',
    notes: '',
  }
}

export default function FinanceTransactionsPage() {
  const { can } = usePermissions()

  const [page, setPage] = useScreenState('page', 1)
  const [search, setSearch] = useScreenState('search', '')
  const debouncedSearch = useDebounce(search, 300)
  const [typeFilter, setTypeFilter] = useScreenState<FinanceTransactionType | ''>('typeFilter', '')
  const [statusFilter, setStatusFilter] = useScreenState<FinanceTransactionStatus | ''>('statusFilter', '')
  const [overdueOnly, setOverdueOnly] = useScreenState('overdueOnly', false)
  const [accountFilter, setAccountFilter] = useScreenState('accountFilter', '')
  const [dueFrom, setDueFrom] = useScreenState('dueFrom', '')
  const [dueTo, setDueTo] = useScreenState('dueTo', '')

  const transactionsQuery = useFinanceTransactions({
    page,
    per_page: 15,
    search: debouncedSearch || undefined,
    type: typeFilter || undefined,
    status: statusFilter || undefined,
    overdue: overdueOnly || undefined,
    account_id: accountFilter || undefined,
    due_from: dueFrom || undefined,
    due_to: dueTo || undefined,
  })

  const accountsQuery = useFinanceAccounts()
  const categoriesQuery = useFinanceCategories()
  const clientsQuery = useFinanceClients(can(Permission.CLIENT_READ))
  const projectsQuery = useFinanceProjects(can(Permission.PROJECT_READ))

  const createTx = useCreateFinanceTransaction()
  const updateTx = useUpdateFinanceTransaction()
  const payTx = usePayFinanceTransaction()
  const cancelTx = useCancelFinanceTransaction()
  const deleteTx = useDeleteFinanceTransaction()

  const [modalOpen, setModalOpen] = useState(false)
  const [editing, setEditing] = useState<FinanceTransaction | null>(null)
  const [form, setForm] = useState<TransactionFormState>(emptyTxForm)
  const [formErrors, setFormErrors] = useState<Record<string, string>>({})

  const [paying, setPaying] = useState<FinanceTransaction | null>(null)
  const [payForm, setPayForm] = useState<PayFormState>({
    account_id: '',
    paid_at: toLocalIsoDate(),
    amount: '',
  })
  const [payErrors, setPayErrors] = useState<Record<string, string>>({})

  const [toCancel, setToCancel] = useState<FinanceTransaction | null>(null)
  const [toDelete, setToDelete] = useState<FinanceTransaction | null>(null)

  const accountOptions = useMemo(
    () => (accountsQuery.data ?? []).map((a) => ({ value: a.id, label: a.name })),
    [accountsQuery.data],
  )

  const filteredCategoryOptions = useMemo(
    () =>
      (categoriesQuery.data ?? [])
        .filter((c) => c.type === form.type)
        .map((c) => ({ value: c.id, label: c.name })),
    [categoriesQuery.data, form.type],
  )

  const clientOptions = useMemo(
    () => (clientsQuery.data ?? []).map((c) => ({ value: c.id, label: c.name })),
    [clientsQuery.data],
  )

  const projectOptions = useMemo(
    () => (projectsQuery.data ?? []).map((p) => ({ value: p.id, label: p.name })),
    [projectsQuery.data],
  )

  const openCreate = () => {
    setEditing(null)
    setForm(emptyTxForm())
    setFormErrors({})
    setModalOpen(true)
  }

  const openEdit = (tx: FinanceTransaction) => {
    setEditing(tx)
    setForm({
      type: tx.type,
      description: tx.description,
      amount: String(tx.amount),
      due_date: tx.due_date,
      competence_date: tx.competence_date ?? '',
      account_id: tx.account?.id ?? '',
      category_id: tx.category?.id ?? '',
      client_id: tx.client?.id ?? '',
      project_id: tx.project?.id ?? '',
      reference: tx.reference ?? '',
      notes: tx.notes ?? '',
    })
    setFormErrors({})
    setModalOpen(true)
  }

  const openPay = (tx: FinanceTransaction) => {
    setPaying(tx)
    setPayForm({
      account_id: tx.account?.id ?? '',
      paid_at: toLocalIsoDate(),
      amount: String(tx.amount),
    })
    setPayErrors({})
  }

  const handleSave = () => {
    const parsed = financeTransactionSchema.safeParse(form)
    if (!parsed.success) {
      const next: Record<string, string> = {}
      for (const issue of parsed.error.issues) {
        const key = String(issue.path[0] ?? '')
        if (key && !next[key]) next[key] = issue.message
      }
      setFormErrors(next)
      return
    }

    const payload = {
      type: parsed.data.type,
      description: parsed.data.description,
      amount: parsed.data.amount,
      due_date: parsed.data.due_date,
      competence_date: parsed.data.competence_date || null,
      account_id: parsed.data.account_id || null,
      category_id: parsed.data.category_id || null,
      client_id: parsed.data.client_id || null,
      project_id: parsed.data.project_id || null,
      reference: parsed.data.reference?.trim() || null,
      notes: parsed.data.notes?.trim() || null,
    }

    if (editing) {
      updateTx.mutate({ id: editing.id, payload }, { onSuccess: () => setModalOpen(false) })
    } else {
      createTx.mutate(payload, { onSuccess: () => setModalOpen(false) })
    }
  }

  const handlePay = () => {
    if (!paying) return
    const parsed = payFinanceTransactionSchema.safeParse(payForm)
    if (!parsed.success) {
      const next: Record<string, string> = {}
      for (const issue of parsed.error.issues) {
        const key = String(issue.path[0] ?? '')
        if (key && !next[key]) next[key] = issue.message
      }
      setPayErrors(next)
      return
    }
    if (!parsed.data.account_id && !paying.account) {
      setPayErrors({ account_id: 'Escolha em qual conta o valor entrou ou saiu.' })
      return
    }
    setPayErrors({})

    payTx.mutate(
      {
        id: paying.id,
        payload: {
          account_id: parsed.data.account_id || null,
          paid_at: parsed.data.paid_at,
          amount: parsed.data.amount,
        },
      },
      { onSuccess: () => setPaying(null) },
    )
  }

  const todayIso = toLocalIsoDate()

  const columns: Array<Column<FinanceTransaction>> = [
    {
      key: 'description',
      header: 'Descrição',
      render: (tx) => (
        <div className="min-w-0">
          <span className="block truncate font-medium text-foreground">{tx.description}</span>
          <span className="mt-0.5 block truncate text-xs text-muted">
            {[tx.category?.name, tx.client?.name, tx.project?.name, tx.reference]
              .filter(Boolean)
              .join(' · ') || 'Sem vínculo'}
          </span>
        </div>
      ),
    },
    {
      key: 'type',
      header: 'Tipo',
      mobile: 'hidden',
      render: (tx) =>
        tx.type === 'income' ? (
          <Badge variant="success">Receita</Badge>
        ) : (
          <Badge variant="danger">Despesa</Badge>
        ),
    },
    {
      key: 'account',
      header: 'Conta',
      mobile: 'hidden',
      render: (tx) => <span className="text-muted">{tx.account?.name ?? '—'}</span>,
    },
    {
      key: 'due_date',
      header: 'Vencimento',
      render: (tx) => {
        const isOverdue = tx.status === 'pending' && tx.due_date < todayIso
        return (
          <div className="tabular-nums">
            <span className={isOverdue ? 'font-medium text-danger' : 'text-foreground'}>
              {formatDate(tx.due_date)}
            </span>
            {tx.paid_at && (
              <span className="block text-xs text-muted max-md:hidden">Pago: {formatDate(tx.paid_at)}</span>
            )}
          </div>
        )
      },
    },
    {
      key: 'amount',
      header: 'Valor',
      mobile: 'aside',
      className: 'text-right tabular-nums',
      render: (tx) => (
        <span
          className={`font-semibold ${
            tx.type === 'income' ? 'text-success' : 'text-danger'
          }`}
        >
          {tx.type === 'income' ? '+' : '-'} {formatCurrency(tx.amount)}
        </span>
      ),
    },
    {
      key: 'status',
      header: 'Status',
      render: (tx) => {
        if (tx.status === 'paid') return <Badge variant="success">Liquidado</Badge>
        if (tx.status === 'cancelled') return <Badge>Cancelado</Badge>
        if (tx.due_date < todayIso) return <Badge variant="danger">Vencido</Badge>
        return <Badge variant="warning">Pendente</Badge>
      },
    },
  ]

  const saving = createTx.isPending || updateTx.isPending
  const rows = transactionsQuery.data?.data ?? []
  const meta = transactionsQuery.data?.meta

  return (
    <Page>
      <PageHeader
        title="Contas a pagar e receber"
        description="Gerencie lançamentos financeiros, filtros por vencimento e liquidações."
        primary={{ label: 'Novo lançamento', icon: Plus, onSelect: openCreate, hidden: !can(Permission.FINANCE_CREATE) }}
      />

      <PageContent>
        <div className="space-y-4">
          <FilterPanel
            search={{
              value: search,
              onChange: (value) => {
                setSearch(value)
                setPage(1)
              },
              placeholder: 'Buscar lançamento',
            }}
            active={[typeFilter, statusFilter, accountFilter, dueFrom, dueTo, overdueOnly].filter(Boolean).length}
            onClear={() => {
              setTypeFilter('')
              setStatusFilter('')
              setAccountFilter('')
              setDueFrom('')
              setDueTo('')
              setOverdueOnly(false)
              setPage(1)
            }}
            desktop={
          <FilterBar>
            <Input
              value={search}
              onChange={(e) => {
                setSearch(e.target.value)
                setPage(1)
              }}
              placeholder="Buscar descrição ou referência..."
              className="w-64"
            />
            <div className="w-36">
              <Select
                value={typeFilter}
                onChange={(e) => {
                  setTypeFilter(e.target.value as FinanceTransactionType | '')
                  setPage(1)
                }}
                placeholder="Todos tipos"
                options={TRANSACTION_TYPE_OPTIONS}
              />
            </div>
            <div className="w-36">
              <Select
                value={statusFilter}
                onChange={(e) => {
                  setStatusFilter(e.target.value as FinanceTransactionStatus | '')
                  setPage(1)
                }}
                placeholder="Todos status"
                options={TRANSACTION_STATUS_OPTIONS}
              />
            </div>
            <div className="w-44">
              <Select
                value={accountFilter}
                onChange={(e) => {
                  setAccountFilter(e.target.value)
                  setPage(1)
                }}
                placeholder="Todas contas"
                options={accountOptions}
              />
            </div>
            <Input
              type="date"
              aria-label="Vencimento de"
              value={dueFrom}
              onChange={(e) => {
                setDueFrom(e.target.value)
                setPage(1)
              }}
              className="w-38"
            />
            <Input
              type="date"
              aria-label="Vencimento até"
              value={dueTo}
              onChange={(e) => {
                setDueTo(e.target.value)
                setPage(1)
              }}
              className="w-38"
            />
            <Button
              variant={overdueOnly ? 'primary' : 'secondary'}
              size="sm"
              onClick={() => {
                setOverdueOnly((v) => !v)
                setPage(1)
              }}
            >
              Apenas vencidos
            </Button>
          </FilterBar>
            }
          >
            <FilterRow label="Tipo">
              <Select
                value={typeFilter}
                onChange={(e) => {
                  setTypeFilter(e.target.value as FinanceTransactionType | '')
                  setPage(1)
                }}
                placeholder="Todos tipos"
                options={TRANSACTION_TYPE_OPTIONS}
              />
            </FilterRow>
            <FilterRow label="Status">
              <Select
                value={statusFilter}
                onChange={(e) => {
                  setStatusFilter(e.target.value as FinanceTransactionStatus | '')
                  setPage(1)
                }}
                placeholder="Todos status"
                options={TRANSACTION_STATUS_OPTIONS}
              />
            </FilterRow>
            <FilterRow label="Conta">
              <Select
                value={accountFilter}
                onChange={(e) => {
                  setAccountFilter(e.target.value)
                  setPage(1)
                }}
                placeholder="Todas contas"
                options={accountOptions}
              />
            </FilterRow>
            <FilterRow label="Vencimento de">
            <Input
              type="date"
              aria-label="Vencimento de"
              value={dueFrom}
              onChange={(e) => {
                setDueFrom(e.target.value)
                setPage(1)
              }}
            />
            </FilterRow>
            <FilterRow label="Vencimento até">
            <Input
              type="date"
              aria-label="Vencimento até"
              value={dueTo}
              onChange={(e) => {
                setDueTo(e.target.value)
                setPage(1)
              }}
            />
            </FilterRow>
            <label className="flex min-h-12 items-center justify-between text-[16px]">
              Apenas vencidos
              <Switch
                checked={overdueOnly}
                onCheckedChange={(checked) => {
                  setOverdueOnly(checked)
                  setPage(1)
                }}
              />
            </label>
          </FilterPanel>

          <DataTable
            rows={rows}
            columns={columns}
            loading={transactionsQuery.isLoading}
            rowKey={(tx) => tx.id}
            rowLabel={(tx) => tx.description}
            rowActions={(tx) => [
              { label: 'Liquidar', icon: CheckCircle2, onSelect: () => openPay(tx), hidden: !can(Permission.FINANCE_UPDATE) || tx.status !== 'pending' },
              { label: 'Editar', icon: Pencil, onSelect: () => openEdit(tx), hidden: !can(Permission.FINANCE_UPDATE) || tx.status === 'cancelled' },
              { label: 'Cancelar lançamento', icon: Ban, onSelect: () => setToCancel(tx), hidden: !can(Permission.FINANCE_UPDATE) || tx.status !== 'pending' },
              { label: 'Remover', icon: Trash2, danger: true, onSelect: () => setToDelete(tx), hidden: !can(Permission.FINANCE_DELETE) },
            ]}
            emptyState={
              <EmptyState
                icon={ReceiptText}
                title="Nenhum lançamento encontrado"
                description="Ajuste os filtros ou registre uma nova conta a pagar ou receber."
                action={
                  <Can permission={Permission.FINANCE_CREATE}>
                    <Button onClick={openCreate}>
                      <Plus className="size-4" />
                      Novo lançamento
                    </Button>
                  </Can>
                }
              />
            }
          />

          {meta && meta.last_page > 1 && (
            <Pagination meta={meta} onPageChange={setPage} />
          )}
        </div>
      </PageContent>

      {/* Modal criar/editar lançamento */}
      <Modal
        open={modalOpen}
        onClose={() => setModalOpen(false)}
        size="lg"
        title={editing ? 'Editar lançamento' : 'Novo lançamento financeiro'}
        footer={
          <div className="flex justify-end gap-2">
            <Button variant="secondary" onClick={() => setModalOpen(false)} disabled={saving}>
              Cancelar
            </Button>
            <Button onClick={handleSave} loading={saving}>
              {editing ? 'Salvar alterações' : 'Criar lançamento'}
            </Button>
          </div>
        }
      >
        <div className="space-y-4">
          <div className="grid gap-4 sm:grid-cols-3">
            <Field label="Tipo" required error={formErrors.type}>
              <Select
                value={form.type}
                onChange={(e) =>
                  setForm((f) => ({
                    ...f,
                    type: e.target.value as FinanceTransactionType,
                    category_id: '',
                  }))
                }
                options={TRANSACTION_TYPE_OPTIONS}
              />
            </Field>

            <Field label="Valor (R$)" required error={formErrors.amount}>
              <Input
                type="number"
                step="0.01"
                min="0.01"
                value={form.amount}
                onChange={(e) => setForm((f) => ({ ...f, amount: e.target.value }))}
                placeholder="0,00"
                invalid={Boolean(formErrors.amount)}
              />
            </Field>

            <Field label="Vencimento" required error={formErrors.due_date}>
              <Input
                type="date"
                value={form.due_date}
                onChange={(e) => setForm((f) => ({ ...f, due_date: e.target.value }))}
                invalid={Boolean(formErrors.due_date)}
              />
            </Field>
          </div>

          <Field label="Descrição" required error={formErrors.description}>
            <Input
              value={form.description}
              onChange={(e) => setForm((f) => ({ ...f, description: e.target.value }))}
              placeholder="Ex.: Mensalidade servidor Contabo"
              invalid={Boolean(formErrors.description)}
            />
          </Field>

          <div className="grid gap-4 sm:grid-cols-2">
            <Field label="Conta" error={formErrors.account_id}>
              <Select
                value={form.account_id}
                onChange={(e) => setForm((f) => ({ ...f, account_id: e.target.value }))}
                placeholder="Selecionar conta (opcional)"
                options={accountOptions}
              />
            </Field>

            <Field label="Categoria" error={formErrors.category_id}>
              <Select
                value={form.category_id}
                onChange={(e) => setForm((f) => ({ ...f, category_id: e.target.value }))}
                placeholder="Selecionar categoria (opcional)"
                options={filteredCategoryOptions}
              />
            </Field>
          </div>

          <div className="grid gap-4 sm:grid-cols-2">
            <Field label="Cliente" error={formErrors.client_id}>
              <Select
                value={form.client_id}
                onChange={(e) => setForm((f) => ({ ...f, client_id: e.target.value }))}
                placeholder="Vincular a cliente (opcional)"
                options={clientOptions}
              />
            </Field>

            <Field label="Projeto" error={formErrors.project_id}>
              <Select
                value={form.project_id}
                onChange={(e) => setForm((f) => ({ ...f, project_id: e.target.value }))}
                placeholder="Vincular a projeto (opcional)"
                options={projectOptions}
              />
            </Field>
          </div>

          <div className="grid gap-4 sm:grid-cols-2">
            <Field label="Competência" error={formErrors.competence_date}>
              <Input
                type="date"
                value={form.competence_date}
                onChange={(e) => setForm((f) => ({ ...f, competence_date: e.target.value }))}
              />
            </Field>

            <Field label="Referência / Documento" error={formErrors.reference}>
              <Input
                value={form.reference}
                onChange={(e) => setForm((f) => ({ ...f, reference: e.target.value }))}
                placeholder="Ex.: NF-e 1234"
              />
            </Field>
          </div>

          <Field label="Observações" error={formErrors.notes}>
            <Textarea
              rows={2}
              value={form.notes}
              onChange={(e) => setForm((f) => ({ ...f, notes: e.target.value }))}
            />
          </Field>
        </div>
      </Modal>

      {/* Modal de liquidação */}
      <Modal
        open={Boolean(paying)}
        onClose={() => setPaying(null)}
        title="Liquidar lançamento"
        description={paying ? `${paying.description} (${formatCurrency(paying.amount)})` : undefined}
        footer={
          <div className="flex justify-end gap-2">
            <Button variant="secondary" onClick={() => setPaying(null)} disabled={payTx.isPending}>
              Cancelar
            </Button>
            <Button onClick={handlePay} loading={payTx.isPending}>
              Confirmar liquidação
            </Button>
          </div>
        }
      >
        <div className="space-y-4">
          <Field label="Conta" required={!paying?.account} error={payErrors.account_id}>
            <Select
              value={payForm.account_id}
              onChange={(e) => setPayForm((f) => ({ ...f, account_id: e.target.value }))}
              placeholder={paying?.account ? `Manter ${paying.account.name}` : 'Selecionar conta'}
              options={accountOptions}
            />
          </Field>

          <div className="grid gap-4 sm:grid-cols-2">
            <Field label="Data da liquidação" required error={payErrors.paid_at}>
              <Input
                type="date"
                value={payForm.paid_at}
                onChange={(e) => setPayForm((f) => ({ ...f, paid_at: e.target.value }))}
                invalid={Boolean(payErrors.paid_at)}
              />
            </Field>

            <Field label="Valor liquidado (R$)" required error={payErrors.amount}>
              <Input
                type="number"
                step="0.01"
                min="0.01"
                value={payForm.amount}
                onChange={(e) => setPayForm((f) => ({ ...f, amount: e.target.value }))}
                invalid={Boolean(payErrors.amount)}
              />
            </Field>
          </div>
        </div>
      </Modal>

      <ConfirmDialog
        open={Boolean(toCancel)}
        onClose={() => setToCancel(null)}
        onConfirm={() => {
          if (!toCancel) return
          cancelTx.mutate(toCancel.id, { onSettled: () => setToCancel(null) })
        }}
        loading={cancelTx.isPending}
        title="Cancelar lançamento"
        description={`Deseja cancelar o lançamento "${toCancel?.description}"?`}
        confirmLabel="Cancelar lançamento"
        cancelLabel="Voltar"
        variant="danger"
      />

      <ConfirmDialog
        open={Boolean(toDelete)}
        onClose={() => setToDelete(null)}
        onConfirm={() => {
          if (!toDelete) return
          deleteTx.mutate(toDelete.id, { onSettled: () => setToDelete(null) })
        }}
        loading={deleteTx.isPending}
        title="Remover lançamento"
        description={`Tem certeza que deseja remover "${toDelete?.description}"?`}
        confirmLabel="Remover"
        variant="danger"
      />
    </Page>
  )
}
