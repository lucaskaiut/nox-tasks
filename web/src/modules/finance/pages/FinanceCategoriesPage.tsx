import { useState } from 'react'
import { Pencil, Plus, Tag, Trash2 } from 'lucide-react'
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
  Select,
  Switch,
  type Column,
} from '@/shared/design-system'
import { Can } from '@/app/guards/PermissionGuard'
import { Permission } from '@/shared/constants/permissions'
import { usePermissions } from '@/shared/hooks/usePermissions'
import {
  useCreateFinanceCategory,
  useDeleteFinanceCategory,
  useFinanceCategories,
  useUpdateFinanceCategory,
} from '../hooks/useFinance'
import { financeCategorySchema } from '../schemas/finance.schemas'
import {
  TRANSACTION_TYPE_OPTIONS,
  type FinanceCategory,
  type FinanceTransactionType,
} from '../types/finance.types'

interface CategoryFormState {
  name: string
  type: FinanceTransactionType
  color: string
  is_active: boolean
}

const EMPTY_FORM: CategoryFormState = {
  name: '',
  type: 'expense',
  color: '#2563eb',
  is_active: true,
}

export default function FinanceCategoriesPage() {
  const { can } = usePermissions()
  const [typeFilter, setTypeFilter] = useState<string>('')
  const categoriesQuery = useFinanceCategories(typeFilter || undefined)
  const createCategory = useCreateFinanceCategory()
  const updateCategory = useUpdateFinanceCategory()
  const deleteCategory = useDeleteFinanceCategory()

  const [modalOpen, setModalOpen] = useState(false)
  const [editing, setEditing] = useState<FinanceCategory | null>(null)
  const [form, setForm] = useState<CategoryFormState>(EMPTY_FORM)
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [toDelete, setToDelete] = useState<FinanceCategory | null>(null)

  const openCreate = () => {
    setEditing(null)
    setForm(EMPTY_FORM)
    setErrors({})
    setModalOpen(true)
  }

  const openEdit = (category: FinanceCategory) => {
    setEditing(category)
    setForm({
      name: category.name,
      type: category.type,
      color: category.color ?? '#2563eb',
      is_active: category.is_active,
    })
    setErrors({})
    setModalOpen(true)
  }

  const handleSubmit = () => {
    const parsed = financeCategorySchema.safeParse(form)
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
      color: parsed.data.color?.trim() || null,
    }

    if (editing) {
      updateCategory.mutate(
        { id: editing.id, payload },
        { onSuccess: () => setModalOpen(false) },
      )
    } else {
      createCategory.mutate(payload, { onSuccess: () => setModalOpen(false) })
    }
  }

  const columns: Array<Column<FinanceCategory>> = [
    {
      key: 'name',
      header: 'Categoria',
      render: (cat) => (
        <div className="flex items-center gap-2.5">
          <span
            className="size-3 shrink-0 rounded-full"
            style={{ backgroundColor: cat.color ?? '#71717a' }}
            aria-hidden="true"
          />
          <span className="font-medium text-foreground">{cat.name}</span>
        </div>
      ),
    },
    {
      key: 'type',
      header: 'Tipo',
      render: (cat) =>
        cat.type === 'income' ? (
          <Badge variant="success">Receita</Badge>
        ) : (
          <Badge variant="danger">Despesa</Badge>
        ),
    },
    {
      key: 'status',
      header: 'Status',
      render: (cat) =>
        cat.is_active ? <Badge variant="success">Ativa</Badge> : <Badge>Inativa</Badge>,
    },
    {
      key: 'actions',
      header: <span className="sr-only">Ações</span>,
      className: 'w-24 text-right',
      render: (cat) => (
        <div className="flex items-center justify-end gap-1">
          {can(Permission.FINANCE_UPDATE) && (
            <Button
              variant="ghost"
              size="sm"
              onClick={() => openEdit(cat)}
              aria-label={`Editar categoria ${cat.name}`}
            >
              <Pencil className="size-4" />
            </Button>
          )}
          {can(Permission.FINANCE_DELETE) && (
            <Button
              variant="ghost"
              size="sm"
              onClick={() => setToDelete(cat)}
              aria-label={`Remover categoria ${cat.name}`}
              className="text-danger hover:bg-danger-soft hover:text-danger"
            >
              <Trash2 className="size-4" />
            </Button>
          )}
        </div>
      ),
    },
  ]

  const saving = createCategory.isPending || updateCategory.isPending

  return (
    <Page>
      <PageHeader
        title="Categorias financeiras"
        description="Classifique receitas e despesas para o fluxo de caixa e relatórios."
        actions={
          <Can permission={Permission.FINANCE_CREATE}>
            <Button onClick={openCreate}>
              <Plus className="size-4" />
              Nova categoria
            </Button>
          </Can>
        }
      />

      <PageContent>
        <div className="space-y-4">
          <FilterBar>
            <div className="w-48">
              <Select
                value={typeFilter}
                onChange={(e) => setTypeFilter(e.target.value)}
                placeholder="Todos os tipos"
                options={TRANSACTION_TYPE_OPTIONS}
              />
            </div>
          </FilterBar>

          <DataTable
            rows={categoriesQuery.data ?? []}
            columns={columns}
            loading={categoriesQuery.isLoading}
            rowKey={(cat) => cat.id}
            emptyState={
              <EmptyState
                icon={Tag}
                title="Nenhuma categoria cadastrada"
                description="Crie categorias de receita e despesa para organizar seus lançamentos."
                action={
                  <Can permission={Permission.FINANCE_CREATE}>
                    <Button onClick={openCreate}>
                      <Plus className="size-4" />
                      Nova categoria
                    </Button>
                  </Can>
                }
              />
            }
          />
        </div>
      </PageContent>

      <Modal
        open={modalOpen}
        onClose={() => setModalOpen(false)}
        title={editing ? 'Editar categoria' : 'Nova categoria'}
        footer={
          <div className="flex justify-end gap-2">
            <Button variant="secondary" onClick={() => setModalOpen(false)} disabled={saving}>
              Cancelar
            </Button>
            <Button onClick={handleSubmit} loading={saving}>
              {editing ? 'Salvar alterações' : 'Criar categoria'}
            </Button>
          </div>
        }
      >
        <div className="space-y-4">
          <Field label="Nome" required error={errors.name}>
            <Input
              value={form.name}
              onChange={(e) => setForm((f) => ({ ...f, name: e.target.value }))}
              placeholder="Ex.: Infraestrutura Cloud"
              invalid={Boolean(errors.name)}
            />
          </Field>

          <div className="grid gap-4 sm:grid-cols-2">
            <Field label="Tipo" required error={errors.type}>
              <Select
                value={form.type}
                onChange={(e) => setForm((f) => ({ ...f, type: e.target.value as FinanceTransactionType }))}
                options={TRANSACTION_TYPE_OPTIONS}
              />
            </Field>

            <Field label="Cor" error={errors.color}>
              <div className="flex items-center gap-2">
                <input
                  type="color"
                  value={/^#[0-9A-Fa-f]{6}$/.test(form.color) ? form.color : '#2563eb'}
                  onChange={(e) => setForm((f) => ({ ...f, color: e.target.value }))}
                  className="h-10 w-12 cursor-pointer rounded-lg border-0 bg-surface-2 p-1"
                  aria-label="Selecionar cor"
                />
                <Input
                  value={form.color}
                  onChange={(e) => setForm((f) => ({ ...f, color: e.target.value }))}
                  placeholder="#2563eb"
                  invalid={Boolean(errors.color)}
                />
              </div>
            </Field>
          </div>

          <div className="flex items-center justify-between rounded-lg bg-surface-2 px-3.5 py-2.5">
            <span className="text-sm font-medium text-foreground">Categoria ativa</span>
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
          deleteCategory.mutate(toDelete.id, { onSettled: () => setToDelete(null) })
        }}
        loading={deleteCategory.isPending}
        title="Remover categoria"
        description={`Tem certeza que deseja remover a categoria "${toDelete?.name}"?`}
        confirmLabel="Remover"
        variant="danger"
      />
    </Page>
  )
}
