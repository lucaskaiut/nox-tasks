import { useState } from 'react'
import { Landmark, Pencil, Plus, Trash2 } from 'lucide-react'
import {
  Badge,
  Button,
  ConfirmDialog,
  DataTable,
  EmptyState,
  Field,
  Input,
  Modal,
  Page,
  PageContent,
  PageHeader,
  Select,
  Switch,
  Textarea,
  type Column,
} from '@/shared/design-system'
import { Can } from '@/app/guards/PermissionGuard'
import { Permission } from '@/shared/constants/permissions'
import { usePermissions } from '@/shared/hooks/usePermissions'
import { formatCurrency } from '@/shared/utils/format'
import {
  useCreateFinanceAccount,
  useDeleteFinanceAccount,
  useFinanceAccounts,
  useUpdateFinanceAccount,
} from '../hooks/useFinance'
import { financeAccountSchema } from '../schemas/finance.schemas'
import {
  ACCOUNT_TYPE_OPTIONS,
  type FinanceAccount,
  type FinanceAccountType,
} from '../types/finance.types'

interface AccountFormState {
  name: string
  type: FinanceAccountType
  currency: string
  initial_balance: string
  is_active: boolean
  notes: string
}

const EMPTY_FORM: AccountFormState = {
  name: '',
  type: 'checking',
  currency: 'BRL',
  initial_balance: '0',
  is_active: true,
  notes: '',
}

export default function FinanceAccountsPage() {
  const { can } = usePermissions()
  const accountsQuery = useFinanceAccounts()
  const createAccount = useCreateFinanceAccount()
  const updateAccount = useUpdateFinanceAccount()
  const deleteAccount = useDeleteFinanceAccount()

  const [modalOpen, setModalOpen] = useState(false)
  const [editing, setEditing] = useState<FinanceAccount | null>(null)
  const [form, setForm] = useState<AccountFormState>(EMPTY_FORM)
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [toDelete, setToDelete] = useState<FinanceAccount | null>(null)

  const openCreate = () => {
    setEditing(null)
    setForm(EMPTY_FORM)
    setErrors({})
    setModalOpen(true)
  }

  const openEdit = (account: FinanceAccount) => {
    setEditing(account)
    setForm({
      name: account.name,
      type: account.type,
      currency: account.currency,
      initial_balance: String(account.initial_balance),
      is_active: account.is_active,
      notes: account.notes ?? '',
    })
    setErrors({})
    setModalOpen(true)
  }

  const handleSubmit = () => {
    const parsed = financeAccountSchema.safeParse(form)
    if (!parsed.success) {
      const nextErrors: Record<string, string> = {}
      for (const issue of parsed.error.issues) {
        const key = String(issue.path[0] ?? '')
        if (key && !nextErrors[key]) nextErrors[key] = issue.message
      }
      setErrors(nextErrors)
      return
    }

    const payload = {
      ...parsed.data,
      currency: parsed.data.currency.toUpperCase(),
      notes: parsed.data.notes?.trim() || null,
    }

    if (editing) {
      updateAccount.mutate(
        { id: editing.id, payload },
        { onSuccess: () => setModalOpen(false) },
      )
    } else {
      createAccount.mutate(payload, { onSuccess: () => setModalOpen(false) })
    }
  }

  const columns: Array<Column<FinanceAccount>> = [
    {
      key: 'name',
      header: 'Conta',
      render: (account) => (
        <div className="flex items-center gap-3">
          <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-surface-2 text-muted">
            <Landmark className="size-4" aria-hidden="true" />
          </span>
          <div>
            <span className="font-medium text-foreground">{account.name}</span>
            {account.notes && (
              <span className="mt-0.5 block max-w-72 truncate text-xs text-muted">
                {account.notes}
              </span>
            )}
          </div>
        </div>
      ),
    },
    {
      key: 'type',
      header: 'Tipo',
      render: (account) => <Badge>{account.type_label}</Badge>,
    },
    {
      key: 'initial_balance',
      header: 'Saldo inicial',
      className: 'text-right tabular-nums',
      render: (account) => <span className="text-muted">{formatCurrency(account.initial_balance)}</span>,
    },
    {
      key: 'current_balance',
      header: 'Saldo atual',
      className: 'text-right tabular-nums',
      render: (account) => (
        <span
          className={`font-semibold ${
            account.current_balance >= 0 ? 'text-foreground' : 'text-danger'
          }`}
        >
          {formatCurrency(account.current_balance)}
        </span>
      ),
    },
    {
      key: 'status',
      header: 'Status',
      render: (account) =>
        account.is_active ? <Badge variant="success">Ativa</Badge> : <Badge>Inativa</Badge>,
    },
    {
      key: 'actions',
      header: <span className="sr-only">Ações</span>,
      className: 'w-24 text-right',
      render: (account) => (
        <div className="flex items-center justify-end gap-1">
          {can(Permission.FINANCE_UPDATE) && (
            <Button
              variant="ghost"
              size="sm"
              onClick={() => openEdit(account)}
              aria-label={`Editar conta ${account.name}`}
            >
              <Pencil className="size-4" />
            </Button>
          )}
          {can(Permission.FINANCE_DELETE) && (
            <Button
              variant="ghost"
              size="sm"
              onClick={() => setToDelete(account)}
              aria-label={`Remover conta ${account.name}`}
              className="text-danger hover:bg-danger-soft hover:text-danger"
            >
              <Trash2 className="size-4" />
            </Button>
          )}
        </div>
      ),
    },
  ]

  const saving = createAccount.isPending || updateAccount.isPending

  return (
    <Page>
      <PageHeader
        title="Contas financeiras"
        description="Cadastre contas bancárias, caixa e cartões com acompanhamento de saldo atual."
        actions={
          <Can permission={Permission.FINANCE_CREATE}>
            <Button onClick={openCreate}>
              <Plus className="size-4" />
              Nova conta
            </Button>
          </Can>
        }
      />

      <PageContent>
        <DataTable
          rows={accountsQuery.data ?? []}
          columns={columns}
          loading={accountsQuery.isLoading}
          rowKey={(account) => account.id}
          emptyState={
            <EmptyState
              icon={Landmark}
              title="Nenhuma conta cadastrada"
              description="Crie sua primeira conta financeira para acompanhar saldos e liquidações."
              action={
                <Can permission={Permission.FINANCE_CREATE}>
                  <Button onClick={openCreate}>
                    <Plus className="size-4" />
                    Nova conta
                  </Button>
                </Can>
              }
            />
          }
        />
      </PageContent>

      <Modal
        open={modalOpen}
        onClose={() => setModalOpen(false)}
        title={editing ? 'Editar conta' : 'Nova conta financeira'}
        footer={
          <div className="flex justify-end gap-2">
            <Button variant="secondary" onClick={() => setModalOpen(false)} disabled={saving}>
              Cancelar
            </Button>
            <Button onClick={handleSubmit} loading={saving}>
              {editing ? 'Salvar alterações' : 'Criar conta'}
            </Button>
          </div>
        }
      >
        <div className="space-y-4">
          <Field label="Nome da conta" required error={errors.name}>
            <Input
              value={form.name}
              onChange={(e) => setForm((f) => ({ ...f, name: e.target.value }))}
              placeholder="Ex.: Banco Inter PJ"
              invalid={Boolean(errors.name)}
            />
          </Field>

          <div className="grid gap-4 sm:grid-cols-2">
            <Field label="Tipo" required error={errors.type}>
              <Select
                value={form.type}
                onChange={(e) => setForm((f) => ({ ...f, type: e.target.value as FinanceAccountType }))}
                options={ACCOUNT_TYPE_OPTIONS}
              />
            </Field>

            <Field label="Moeda (ISO)" required error={errors.currency}>
              <Input
                value={form.currency}
                onChange={(e) => setForm((f) => ({ ...f, currency: e.target.value.toUpperCase() }))}
                maxLength={3}
                placeholder="BRL"
                invalid={Boolean(errors.currency)}
              />
            </Field>
          </div>

          <Field label="Saldo inicial" error={errors.initial_balance}>
            <Input
              type="number"
              step="0.01"
              value={form.initial_balance}
              onChange={(e) => setForm((f) => ({ ...f, initial_balance: e.target.value }))}
              invalid={Boolean(errors.initial_balance)}
            />
          </Field>

          <Field label="Observações" error={errors.notes}>
            <Textarea
              rows={3}
              value={form.notes}
              onChange={(e) => setForm((f) => ({ ...f, notes: e.target.value }))}
              placeholder="Agência, chave Pix ou observações internas..."
            />
          </Field>

          <div className="flex items-center justify-between rounded-lg bg-surface-2 px-3.5 py-2.5">
            <span className="text-sm font-medium text-foreground">Conta ativa</span>
            <Switch
              checked={form.is_active}
              onCheckedChange={(checked) => setForm((f) => ({ ...f, is_active: checked }))}
            />
          </div>
        </div>
      </Modal>

      <ConfirmDialog
        open={Boolean(toDelete)}
        onClose={() => setToDelete(null)}
        onConfirm={() => {
          if (!toDelete) return
          deleteAccount.mutate(toDelete.id, { onSettled: () => setToDelete(null) })
        }}
        loading={deleteAccount.isPending}
        title="Remover conta financeira"
        description={`Tem certeza que deseja remover a conta "${toDelete?.name}"?`}
        confirmLabel="Remover"
        variant="danger"
      />
    </Page>
  )
}
