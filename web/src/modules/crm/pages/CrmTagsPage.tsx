import { useState } from 'react'
import { Pencil, Plus, Tag, Trash2 } from 'lucide-react'
import {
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
  type Column,
} from '@/shared/design-system'
import { Can } from '@/app/guards/PermissionGuard'
import { Permission } from '@/shared/constants/permissions'
import { usePermissions } from '@/shared/hooks/usePermissions'
import {
  useCreateCrmTag,
  useCrmTags,
  useDeleteCrmTag,
  useUpdateCrmTag,
} from '../hooks/useCrm'
import { CRM_COLOR_OPTIONS, getCrmColorHex, type CrmLeadTag } from '../types/crm.types'

interface TagFormState {
  name: string
  color: string
}

const EMPTY_FORM: TagFormState = {
  name: '',
  color: 'blue',
}

export default function CrmTagsPage() {
  const { can } = usePermissions()
  const tagsQuery = useCrmTags()
  const createTag = useCreateCrmTag()
  const updateTag = useUpdateCrmTag()
  const deleteTag = useDeleteCrmTag()

  const [modalOpen, setModalOpen] = useState(false)
  const [editing, setEditing] = useState<CrmLeadTag | null>(null)
  const [form, setForm] = useState<TagFormState>(EMPTY_FORM)
  const [error, setError] = useState('')
  const [toDelete, setToDelete] = useState<CrmLeadTag | null>(null)

  const openCreate = () => {
    setEditing(null)
    setForm(EMPTY_FORM)
    setError('')
    setModalOpen(true)
  }

  const openEdit = (tag: CrmLeadTag) => {
    setEditing(tag)
    setForm({ name: tag.name, color: tag.color })
    setError('')
    setModalOpen(true)
  }

  const handleSubmit = () => {
    const trimmed = form.name.trim()
    if (!trimmed) {
      setError('Informe o nome da tag.')
      return
    }
    setError('')
    const payload = { name: trimmed, color: form.color }

    if (editing) {
      updateTag.mutate({ id: editing.id, payload }, { onSuccess: () => setModalOpen(false) })
    } else {
      createTag.mutate(payload, { onSuccess: () => setModalOpen(false) })
    }
  }

  const columns: Array<Column<CrmLeadTag>> = [
    {
      key: 'name',
      header: 'Tag',
      render: (tag) => (
        <div className="flex items-center gap-2.5">
          <span
            className="size-3 shrink-0 rounded-full"
            style={{ backgroundColor: getCrmColorHex(tag.color) }}
            aria-hidden="true"
          />
          <span className="font-medium text-foreground">{tag.name}</span>
        </div>
      ),
    },
    {
      key: 'color',
      header: 'Cor',
      render: (tag) => (
        <span className="text-xs text-muted">
          {CRM_COLOR_OPTIONS.find((c) => c.value === tag.color)?.label ?? tag.color}
        </span>
      ),
    },
    {
      key: 'actions',
      header: <span className="sr-only">Ações</span>,
      className: 'w-24 text-right',
      render: (tag) => (
        <div className="flex items-center justify-end gap-1">
          {can(Permission.CRM_MANAGE) && (
            <>
              <Button
                variant="ghost"
                size="sm"
                onClick={() => openEdit(tag)}
                aria-label={`Editar tag ${tag.name}`}
              >
                <Pencil className="size-4" />
              </Button>
              <Button
                variant="ghost"
                size="sm"
                onClick={() => setToDelete(tag)}
                aria-label={`Remover tag ${tag.name}`}
                className="text-danger hover:bg-danger-soft hover:text-danger"
              >
                <Trash2 className="size-4" />
              </Button>
            </>
          )}
        </div>
      ),
    },
  ]

  const saving = createTag.isPending || updateTag.isPending

  return (
    <Page>
      <PageHeader
        title="Tags do CRM"
        description="Categorize leads por segmento, prioridade ou campanha."
        actions={
          <Can permission={Permission.CRM_MANAGE}>
            <Button onClick={openCreate}>
              <Plus className="size-4" />
              Nova tag
            </Button>
          </Can>
        }
      />

      <PageContent>
        <DataTable
          rows={tagsQuery.data ?? []}
          columns={columns}
          loading={tagsQuery.isLoading}
          rowKey={(tag) => tag.id}
          emptyState={
            <EmptyState
              icon={Tag}
              title="Nenhuma tag cadastrada"
              description="Crie tags para segmentar e filtrar leads no funil."
              action={
                <Can permission={Permission.CRM_MANAGE}>
                  <Button onClick={openCreate}>
                    <Plus className="size-4" />
                    Nova tag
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
        title={editing ? 'Editar tag' : 'Nova tag'}
        footer={
          <div className="flex justify-end gap-2">
            <Button variant="secondary" onClick={() => setModalOpen(false)} disabled={saving}>
              Cancelar
            </Button>
            <Button onClick={handleSubmit} loading={saving}>
              {editing ? 'Salvar alterações' : 'Criar tag'}
            </Button>
          </div>
        }
      >
        <div className="space-y-4">
          <Field label="Nome" required error={error}>
            <Input
              value={form.name}
              onChange={(e) => setForm((f) => ({ ...f, name: e.target.value }))}
              placeholder="Ex.: Enterprise, Indicação, Urgente"
              invalid={Boolean(error)}
            />
          </Field>

          <Field label="Cor">
            <Select
              value={form.color}
              onChange={(e) => setForm((f) => ({ ...f, color: e.target.value }))}
              options={CRM_COLOR_OPTIONS.map((c) => ({ value: c.value, label: c.label }))}
            />
          </Field>
        </div>
      </Modal>

      <ConfirmDialog
        open={Boolean(toDelete)}
        onClose={() => setToDelete(null)}
        onConfirm={() => {
          if (!toDelete) return
          deleteTag.mutate(toDelete.id, { onSettled: () => setToDelete(null) })
        }}
        loading={deleteTag.isPending}
        title="Remover tag"
        description={`Tem certeza que deseja remover a tag "${toDelete?.name}"?`}
        confirmLabel="Remover"
        variant="danger"
      />
    </Page>
  )
}
