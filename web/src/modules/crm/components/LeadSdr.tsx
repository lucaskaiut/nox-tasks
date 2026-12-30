import { useState } from 'react'
import { Pause, Play, Send } from 'lucide-react'
import { Alert, Badge, Button, Field, Textarea } from '@/shared/design-system'
import { Permission } from '@/shared/constants/permissions'
import { usePermissions } from '@/shared/hooks/usePermissions'
import { useLeadSdr, useLeadSdrAction } from '../hooks/useCrm'
import type { CrmSdrDraft, CrmSdrState } from '../types/crm.types'

const STATE: Record<CrmSdrState, { label: string; variant: 'success' | 'neutral' | 'warning' | 'danger' }> = {
  active: { label: 'SDR ativo', variant: 'success' },
  paused: { label: 'SDR pausado', variant: 'neutral' },
  handed_off: { label: 'Esperando você', variant: 'warning' },
  closed: { label: 'Conversa encerrada', variant: 'neutral' },
  opted_out: { label: 'Não contatar', variant: 'danger' },
}

/** Situação do SDR na conversa, com a resposta que espera aprovação. */
export function LeadSdr({ leadId }: { leadId: string }) {
  const { can } = usePermissions()
  const { data: sdr } = useLeadSdr(leadId, true)
  const action = useLeadSdrAction(leadId)

  if (!sdr) return null

  const canEdit = can(Permission.CRM_UPDATE)
  const isActive = sdr.state === 'active'
  const state = isActive && !sdr.enabled ? { label: 'SDR desligado', variant: 'neutral' as const } : STATE[sdr.state]

  return (
    <div className="mt-4 space-y-3 border-t border-surface-3 pt-4">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <Badge variant={state.variant}>{state.label}</Badge>
        {canEdit && sdr.state !== 'opted_out' && (
          <Button
            size="sm"
            variant="secondary"
            loading={action.isPending && ['pause', 'resume'].includes(action.variables.type)}
            disabled={action.isPending}
            onClick={() => action.mutate({ type: isActive ? 'pause' : 'resume' })}
          >
            {isActive ? <Pause className="size-3.5" aria-hidden="true" /> : <Play className="size-3.5" aria-hidden="true" />}
            {isActive ? 'Pausar SDR' : 'Retomar SDR'}
          </Button>
        )}
      </div>

      {sdr.reason && !isActive && <p className="text-sm text-foreground">{sdr.reason}</p>}
      {sdr.summary && (
        <p className="text-sm text-muted">
          <span className="font-medium">Resumo: </span>
          {sdr.summary}
        </p>
      )}
      {sdr.suggestion && (
        <p className="text-sm whitespace-pre-wrap text-muted">
          <span className="font-medium">Sugestão do SDR, não enviada: </span>
          {sdr.suggestion}
        </p>
      )}
      {sdr.draft && canEdit && <Draft key={sdr.draft.id} draft={sdr.draft} action={action} />}
    </div>
  )
}

function Draft({ draft, action }: { draft: CrmSdrDraft; action: ReturnType<typeof useLeadSdrAction> }) {
  const [text, setText] = useState(draft.text)
  const pending = action.isPending ? action.variables.type : null

  return (
    <form
      className="space-y-3 rounded-xl bg-surface-2/60 p-3.5"
      onSubmit={(event) => {
        event.preventDefault()
        action.mutate({ type: 'approve', id: draft.id, text })
      }}
    >
      {draft.warning && <Alert variant="warning" title="Confira antes de enviar">{draft.warning}</Alert>}
      <Field label="Resposta para aprovar" hint={draft.closes ? 'Depois do envio, a conversa é encerrada.' : (draft.reason ?? undefined)}>
        <Textarea className="bg-surface" rows={4} maxLength={4000} value={text} onChange={(event) => setText(event.target.value)} />
      </Field>
      <div className="flex flex-wrap gap-2">
        <Button type="submit" size="sm" loading={pending === 'approve'} disabled={pending !== null || !text.trim()}>
          <Send className="size-3.5" aria-hidden="true" />
          Enviar
        </Button>
        <Button
          size="sm"
          variant="ghost"
          type="button"
          loading={pending === 'discard'}
          disabled={pending !== null}
          onClick={() => action.mutate({ type: 'discard', id: draft.id })}
        >
          Descartar
        </Button>
      </div>
    </form>
  )
}
