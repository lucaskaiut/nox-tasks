import { useEffect, useState } from 'react'
import { Button, Field, Input, Modal, Select, Textarea } from '@/shared/design-system'
import {
  getCrmColorHex,
  type CrmAssigneeOption,
  type CrmLead,
  type CrmLeadTag,
  type CrmPipelineStage,
} from '../types/crm.types'

interface LeadFormState {
  name: string
  company_name: string
  email: string
  phone: string
  source: string
  stage_id: string
  assigned_to: string
  estimated_value: string
  notes: string
  tag_ids: string[]
}

interface LeadFormModalProps {
  open: boolean
  onClose: () => void
  lead?: CrmLead | null
  defaultStageId?: string
  stages: CrmPipelineStage[]
  tags: CrmLeadTag[]
  assignees: CrmAssigneeOption[]
  saving: boolean
  onSubmit: (payload: Record<string, unknown>) => void
}

const EMPTY_FORM: LeadFormState = {
  name: '',
  company_name: '',
  email: '',
  phone: '',
  source: '',
  stage_id: '',
  assigned_to: '',
  estimated_value: '',
  notes: '',
  tag_ids: [],
}

export function LeadFormModal({
  open,
  onClose,
  lead,
  defaultStageId,
  stages,
  tags,
  assignees,
  saving,
  onSubmit,
}: LeadFormModalProps) {
  const [form, setForm] = useState<LeadFormState>(EMPTY_FORM)
  const [error, setError] = useState<string>('')

  useEffect(() => {
    if (!open) return
    setError('')
    if (lead) {
      setForm({
        name: lead.name,
        company_name: lead.company_name ?? '',
        email: lead.email ?? '',
        phone: lead.phone ?? '',
        source: lead.source ?? '',
        stage_id: lead.stage?.id ?? '',
        assigned_to: lead.assignee?.id ?? '',
        estimated_value: lead.estimated_value !== null ? String(lead.estimated_value) : '',
        notes: lead.notes ?? '',
        tag_ids: (lead.tags ?? []).map((t) => t.id),
      })
    } else {
      setForm({
        ...EMPTY_FORM,
        stage_id: defaultStageId ?? stages[0]?.id ?? '',
      })
    }
  }, [open, lead, defaultStageId, stages])

  const toggleTag = (tagId: string) => {
    setForm((prev) => ({
      ...prev,
      tag_ids: prev.tag_ids.includes(tagId)
        ? prev.tag_ids.filter((id) => id !== tagId)
        : [...prev.tag_ids, tagId],
    }))
  }

  const handleSubmit = () => {
    const trimmedName = form.name.trim()
    if (!trimmedName) {
      setError('Informe o nome do lead.')
      return
    }
    setError('')

    const parsedValue =
      form.estimated_value.trim() === '' ? null : Number(form.estimated_value.replace(',', '.'))

    onSubmit({
      name: trimmedName,
      company_name: form.company_name.trim() || null,
      email: form.email.trim() || null,
      phone: form.phone.trim() || null,
      source: form.source.trim() || null,
      stage_id: form.stage_id || null,
      assigned_to: form.assigned_to || null,
      estimated_value: parsedValue !== null && !Number.isNaN(parsedValue) ? parsedValue : null,
      notes: form.notes.trim() || null,
      tag_ids: form.tag_ids,
    })
  }

  return (
    <Modal
      open={open}
      onClose={onClose}
      title={lead ? 'Editar lead' : 'Novo lead'}
      size="lg"
      footer={
        <div className="flex justify-end gap-2">
          <Button variant="secondary" onClick={onClose} disabled={saving}>
            Cancelar
          </Button>
          <Button onClick={handleSubmit} loading={saving}>
            {lead ? 'Salvar alterações' : 'Criar lead'}
          </Button>
        </div>
      }
    >
      <div className="space-y-4">
        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="Nome do contato" required error={error}>
            <Input
              value={form.name}
              onChange={(e) => setForm((f) => ({ ...f, name: e.target.value }))}
              placeholder="Ex.: Maria Silva"
              invalid={Boolean(error)}
            />
          </Field>

          <Field label="Empresa">
            <Input
              value={form.company_name}
              onChange={(e) => setForm((f) => ({ ...f, company_name: e.target.value }))}
              placeholder="Ex.: Acme Ltda"
            />
          </Field>
        </div>

        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="E-mail">
            <Input
              type="email"
              value={form.email}
              onChange={(e) => setForm((f) => ({ ...f, email: e.target.value }))}
              placeholder="contato@empresa.com.br"
            />
          </Field>

          <Field label="Telefone">
            <Input
              type="tel"
              value={form.phone}
              onChange={(e) => setForm((f) => ({ ...f, phone: e.target.value }))}
              placeholder="(41) 99999-9999"
            />
          </Field>
        </div>

        <div className="grid gap-4 sm:grid-cols-3">
          <Field label="Origem">
            <Input
              value={form.source}
              onChange={(e) => setForm((f) => ({ ...f, source: e.target.value }))}
              placeholder="Ex.: site, indicação, whatsapp"
            />
          </Field>

          <Field label="Etapa">
            <Select
              value={form.stage_id}
              onChange={(e) => setForm((f) => ({ ...f, stage_id: e.target.value }))}
              options={[
                { value: '', label: 'Sem etapa' },
                ...stages.map((s) => ({ value: s.id, label: s.name })),
              ]}
            />
          </Field>

          <Field label="Valor estimado (R$)">
            <Input
              type="number"
              step="0.01"
              min="0"
              value={form.estimated_value}
              onChange={(e) => setForm((f) => ({ ...f, estimated_value: e.target.value }))}
              placeholder="0,00"
            />
          </Field>
        </div>

        <Field label="Responsável">
          <Select
            value={form.assigned_to}
            onChange={(e) => setForm((f) => ({ ...f, assigned_to: e.target.value }))}
            options={[
              { value: '', label: 'Não atribuído' },
              ...assignees.map((u) => ({ value: u.id, label: u.name })),
            ]}
          />
        </Field>

        {tags.length > 0 && (
          <Field label="Tags">
            <div className="flex flex-wrap gap-2">
              {tags.map((tag) => {
                const selected = form.tag_ids.includes(tag.id)
                const hex = getCrmColorHex(tag.color)
                return (
                  <button
                    key={tag.id}
                    type="button"
                    onClick={() => toggleTag(tag.id)}
                    className={`inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-medium transition-colors ${
                      selected
                        ? 'border-primary bg-primary/10 text-foreground'
                        : 'border-surface-3 bg-surface text-muted hover:text-foreground'
                    }`}
                  >
                    <span
                      className="size-2 rounded-full"
                      style={{ backgroundColor: hex }}
                      aria-hidden="true"
                    />
                    {tag.name}
                  </button>
                )
              })}
            </div>
          </Field>
        )}

        <Field label="Observações">
          <Textarea
            rows={3}
            value={form.notes}
            onChange={(e) => setForm((f) => ({ ...f, notes: e.target.value }))}
            placeholder="Contexto inicial, necessidades ou próximos passos..."
          />
        </Field>
      </div>
    </Modal>
  )
}
