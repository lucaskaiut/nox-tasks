import { useState } from 'react'
import { ArrowDown, ArrowUp, Columns3, Pencil, Plus, Trash2 } from 'lucide-react'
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
  type Column,
} from '@/shared/design-system'
import { useIsMobile } from '@/shared/mobile'
import {
  useCreateCrmStage,
  useCrmStages,
  useDeleteCrmStage,
  useUpdateCrmStage,
} from '../hooks/useCrm'
import {
  CRM_COLOR_OPTIONS,
  CRM_STAGE_OUTCOME_LABEL,
  CRM_STAGE_OUTCOME_OPTIONS,
  getCrmColorHex,
  type CrmPipelineStage,
  type CrmStageOutcome,
} from '../types/crm.types'

interface StageFormState {
  name: string
  color: string
  outcome: CrmStageOutcome
}

const EMPTY_FORM: StageFormState = {
  name: '',
  color: 'blue',
  outcome: 'open',
}

export default function CrmStagesPage() {
  const stagesQuery = useCrmStages()
  const createStage = useCreateCrmStage()
  const updateStage = useUpdateCrmStage()
  const deleteStage = useDeleteCrmStage()

  const [modalOpen, setModalOpen] = useState(false)
  const [editing, setEditing] = useState<CrmPipelineStage | null>(null)
  const [form, setForm] = useState<StageFormState>(EMPTY_FORM)
  const [error, setError] = useState('')
  const [toDelete, setToDelete] = useState<CrmPipelineStage | null>(null)

  const stages = stagesQuery.data ?? []

  const openCreate = () => {
    setEditing(null)
    setForm(EMPTY_FORM)
    setError('')
    setModalOpen(true)
  }

  const openEdit = (stage: CrmPipelineStage) => {
    setEditing(stage)
    setForm({ name: stage.name, color: stage.color, outcome: stage.outcome })
    setError('')
    setModalOpen(true)
  }

  const handleSubmit = () => {
    const trimmed = form.name.trim()
    if (!trimmed) {
      setError('Informe o nome da etapa.')
      return
    }
    setError('')
    const payload = { name: trimmed, color: form.color, outcome: form.outcome }

    if (editing) {
      updateStage.mutate({ id: editing.id, payload }, { onSuccess: () => setModalOpen(false) })
    } else {
      createStage.mutate(payload, { onSuccess: () => setModalOpen(false) })
    }
  }

  const moveStage = (index: number, direction: -1 | 1) => {
    const targetIndex = index + direction
    if (targetIndex < 0 || targetIndex >= stages.length) return
    const current = stages[index]
    const neighbor = stages[targetIndex]

    updateStage.mutate({ id: current.id, payload: { position: neighbor.position } })
    updateStage.mutate({ id: neighbor.id, payload: { position: current.position } })
  }

  const isMobile = useIsMobile()

  const columns: Array<Column<CrmPipelineStage>> = [
    {
      key: 'position',
      header: 'Ordem',
      mobile: 'hidden',
      className: 'w-28',
      render: (stage) => {
        const index = stages.findIndex((item) => item.id === stage.id)
        return (
          <div className="flex items-center gap-1">
            <Button
              variant="ghost"
              size="sm"
              disabled={index <= 0 || updateStage.isPending}
              onClick={() => moveStage(index, -1)}
              aria-label={`Mover ${stage.name} para cima`}
            >
              <ArrowUp className="size-3.5" />
            </Button>
            <Button
              variant="ghost"
              size="sm"
              disabled={index === stages.length - 1 || updateStage.isPending}
              onClick={() => moveStage(index, 1)}
              aria-label={`Mover ${stage.name} para baixo`}
            >
              <ArrowDown className="size-3.5" />
            </Button>
          </div>
        )
      },
    },
    {
      key: 'name',
      header: 'Etapa',
      mobile: 'title',
      render: (stage) => (
        <div className="flex items-center gap-2.5">
          <span
            className="size-3 shrink-0 rounded-full"
            style={{ backgroundColor: getCrmColorHex(stage.color) }}
            aria-hidden="true"
          />
          <span className="font-medium text-foreground">{stage.name}</span>
        </div>
      ),
    },
    {
      key: 'outcome',
      header: 'Resultado',
      render: (stage) => (
        <Badge
          variant={
            stage.outcome === 'won'
              ? 'success'
              : stage.outcome === 'lost'
                ? 'danger'
                : undefined
          }
        >
          {CRM_STAGE_OUTCOME_LABEL[stage.outcome]}
        </Badge>
      ),
    },
    {
      key: 'leads_count',
      header: 'Leads',
      mobile: 'label',
      className: 'text-right tabular-nums',
      render: (stage) => <span className="text-muted">{stage.leads_count ?? 0}</span>,
    },
  ]

  const saving = createStage.isPending || updateStage.isPending

  return (
    <Page>
      <PageHeader
        title="Etapas do funil"
        description="Configure as colunas, cores, resultados e ordem do funil comercial."
        primary={{ label: 'Nova etapa', icon: Plus, onSelect: openCreate }}
      />

      <PageContent>
        <DataTable
          rows={stages}
          columns={columns}
          loading={stagesQuery.isLoading}
          rowKey={(stage) => stage.id}
          rowLabel={(stage) => stage.name}
          rowActions={(stage) => {
            const index = stages.findIndex((item) => item.id === stage.id)

            return [
              { label: 'Editar', icon: Pencil, onSelect: () => openEdit(stage) },
              // No desktop a ordem tem coluna própria.
              { label: 'Mover para cima', icon: ArrowUp, onSelect: () => moveStage(index, -1), disabled: index <= 0, hidden: !isMobile },
              { label: 'Mover para baixo', icon: ArrowDown, onSelect: () => moveStage(index, 1), disabled: index === stages.length - 1, hidden: !isMobile },
              { label: 'Remover', icon: Trash2, danger: true, onSelect: () => setToDelete(stage) },
            ]
          }}
          emptyState={
            <EmptyState
              icon={Columns3}
              title="Nenhuma etapa cadastrada"
              description="Crie as etapas do seu funil de vendas (ex.: Novo, Qualificação, Proposta, Ganho)."
              action={
                <Button onClick={openCreate}>
                  <Plus className="size-4" />
                  Nova etapa
                </Button>
              }
            />
          }
        />
      </PageContent>

      <Modal
        open={modalOpen}
        onClose={() => setModalOpen(false)}
        title={editing ? 'Editar etapa' : 'Nova etapa'}
        footer={
          <div className="flex justify-end gap-2">
            <Button variant="secondary" onClick={() => setModalOpen(false)} disabled={saving}>
              Cancelar
            </Button>
            <Button onClick={handleSubmit} loading={saving}>
              {editing ? 'Salvar alterações' : 'Criar etapa'}
            </Button>
          </div>
        }
      >
        <div className="space-y-4">
          <Field label="Nome da etapa" required error={error}>
            <Input
              value={form.name}
              onChange={(e) => setForm((f) => ({ ...f, name: e.target.value }))}
              placeholder="Ex.: Proposta enviada"
              invalid={Boolean(error)}
            />
          </Field>

          <div className="grid gap-4 sm:grid-cols-2">
            <Field label="Resultado">
              <Select
                value={form.outcome}
                onChange={(e) => setForm((f) => ({ ...f, outcome: e.target.value as CrmStageOutcome }))}
                options={CRM_STAGE_OUTCOME_OPTIONS}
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
        </div>
      </Modal>

      <ConfirmDialog
        open={Boolean(toDelete)}
        onClose={() => setToDelete(null)}
        onConfirm={() => {
          if (!toDelete) return
          deleteStage.mutate(toDelete.id, { onSettled: () => setToDelete(null) })
        }}
        loading={deleteStage.isPending}
        title="Remover etapa"
        description={`Tem certeza que deseja remover a etapa "${toDelete?.name}"?`}
        confirmLabel="Remover"
        variant="danger"
      />
    </Page>
  )
}
