import { useState } from 'react'
import { Link } from 'react-router'
import { CalendarClock, Check, MessageCircle, Undo2 } from 'lucide-react'
import {
  Badge,
  Button,
  DataTable,
  EmptyState,
  Field,
  Input,
  Modal,
  Page,
  PageContent,
  PageHeader,
  Pagination,
  SegmentedControl,
  buttonClasses,
  type Column,
} from '@/shared/design-system'
import { useScreenState } from '@/shared/mobile'
import { Permission } from '@/shared/constants/permissions'
import { usePermissions } from '@/shared/hooks/usePermissions'
import { cn } from '@/shared/utils/cn'
import { formatDateTime } from '@/shared/utils/format'
import { endOfToday, useCrmFollowUps, useUpdateCrmFollowUp } from '../hooks/useCrm'
import { whatsappUrl, type CrmFollowUp, type CrmFollowUpsParams } from '../types/crm.types'

type Queue = 'due' | 'upcoming' | 'done'

const EMPTY_TEXT: Record<Queue, { title: string; description: string }> = {
  due: { title: 'Nenhum follow-up para hoje', description: 'Os de hoje e os atrasados aparecem aqui.' },
  upcoming: { title: 'Nenhum follow-up agendado', description: 'Abra um lead e use "Agendar" para marcar o próximo contato.' },
  done: { title: 'Nenhum follow-up concluído', description: 'Os que você concluir aparecem aqui.' },
}

function paramsFor(queue: Queue): CrmFollowUpsParams {
  if (queue === 'done') return { pending: 0 }

  return queue === 'due' ? { pending: 1, due_until: endOfToday() } : { pending: 1, due_from: startOfTomorrow() }
}

function startOfTomorrow(): string {
  const date = new Date()
  date.setHours(24, 0, 0, 0)
  return date.toISOString()
}

const sdrLabel = (item: CrmFollowUp) => (item.is_completed ? 'Pelo SDR' : 'O SDR envia sozinho')

/** Valor de um campo `datetime-local`, no fuso de quem usa. */
function toLocalInput(value: string | null): string {
  if (!value) return ''
  const date = new Date(value)
  return new Date(date.getTime() - date.getTimezoneOffset() * 60_000).toISOString().slice(0, 16)
}

export default function CrmFollowUpsPage() {
  const { can } = usePermissions()
  const canUpdate = can(Permission.CRM_UPDATE)

  const [queue, setQueue] = useScreenState<Queue>('queue', 'due')
  const [page, setPage] = useScreenState('page', 1)
  const [rescheduling, setRescheduling] = useState<CrmFollowUp | null>(null)
  const [dueAt, setDueAt] = useState('')

  const followUps = useCrmFollowUps({ ...paramsFor(queue), page, per_page: 20 })
  const update = useUpdateCrmFollowUp()

  const openReschedule = (item: CrmFollowUp) => {
    setDueAt(toLocalInput(item.due_at))
    setRescheduling(item)
  }

  const renderDue = (item: CrmFollowUp) => {
    const overdue = !item.is_completed && !item.sent_by_sdr && item.due_at !== null && new Date(item.due_at).getTime() < Date.now()

    return (
      <div className="whitespace-nowrap">
        <span className={cn('tabular-nums', overdue ? 'font-medium text-danger' : 'text-foreground')}>
          {formatDateTime(item.due_at)}
        </span>
        <p className={cn('mt-0.5 text-xs', overdue ? 'text-danger' : 'text-muted')}>
          {overdue ? 'Atrasado' : item.sent_by_sdr ? sdrLabel(item) : (item.assignee?.name ?? 'Sem responsável')}
        </p>
      </div>
    )
  }

  const renderTask = (item: CrmFollowUp) => (
    <div className="max-w-lg">
      <p className={item.is_completed ? 'text-muted' : 'text-foreground'}>{item.title}</p>
      {item.notes && <p className="mt-0.5 text-[13px] whitespace-pre-wrap text-muted">{item.notes}</p>}
    </div>
  )

  const renderActions = (item: CrmFollowUp) => (
    <div className="flex items-center gap-2 max-md:flex-wrap md:justify-end">
      {!item.is_completed && item.lead?.whatsapp_number && (
        <a
          href={whatsappUrl(item.lead.whatsapp_number)}
          target="_blank"
          rel="noopener noreferrer"
          className={buttonClasses('secondary', 'sm')}
        >
          <MessageCircle className="size-4" aria-hidden="true" />
          WhatsApp
        </a>
      )}
      {canUpdate && !item.is_completed && (
        <Button variant="secondary" size="sm" onClick={() => openReschedule(item)}>
          <CalendarClock className="size-4" aria-hidden="true" />
          Remarcar
        </Button>
      )}
      {canUpdate && (
        <Button
          variant={item.is_completed ? 'ghost' : 'primary'}
          size="sm"
          disabled={update.isPending}
          onClick={() => update.mutate({ id: item.id, payload: { completed: !item.is_completed } })}
        >
          {item.is_completed ? (
            <Undo2 className="size-4" aria-hidden="true" />
          ) : (
            <Check className="size-4" aria-hidden="true" />
          )}
          {item.is_completed ? 'Reabrir' : 'Concluir'}
        </Button>
      )}
    </div>
  )

  const columns: Array<Column<CrmFollowUp>> = [
    {
      key: 'lead',
      header: 'Lead',
      render: (item) => (
        <div className="min-w-40 max-md:min-w-0">
          {item.lead && (
            <Link to={`/crm/leads/${item.lead.id}`} className="font-medium text-foreground hover:text-primary">
              {item.lead.company_name ?? item.lead.name}
            </Link>
          )}
          {item.lead?.stage && (
            <div className="mt-1">
              <Badge>{item.lead.stage}</Badge>
            </div>
          )}
          {/* No celular a tabela vira lista: tudo fica na mesma célula. */}
          <div className="mt-2.5 space-y-3 md:hidden">
            {renderTask(item)}
            {renderDue(item)}
            {renderActions(item)}
          </div>
        </div>
      ),
    },
    { key: 'task', header: 'O que fazer', mobile: 'hidden', render: renderTask },
    { key: 'due', header: 'Quando', mobile: 'hidden', render: renderDue },
    { key: 'actions', header: '', mobile: 'hidden', render: renderActions },
  ]

  return (
    <Page>
      <PageHeader title="Follow-ups" description="Próximos contatos com os leads. O responsável recebe um aviso na hora marcada. Os do SDR saem sozinhos." />

      <PageContent>
        <SegmentedControl
          className="mb-4 max-w-xl"
          value={queue}
          onChange={(value) => {
            setQueue(value)
            setPage(1)
          }}
          options={[
            { value: 'due', label: 'Para hoje' },
            { value: 'upcoming', label: 'Próximos' },
            { value: 'done', label: 'Concluídos' },
          ]}
        />

        <DataTable
          caption="Follow-ups do CRM"
          columns={columns}
          rows={followUps.data?.data ?? []}
          rowKey={(item) => item.id}
          loading={followUps.isLoading}
          emptyState={
            followUps.isError ? (
              <EmptyState
                icon={CalendarClock}
                title="Não foi possível carregar os follow-ups"
                description="Verifique a conexão e tente de novo."
                action={<Button onClick={() => followUps.refetch()}>Tentar de novo</Button>}
              />
            ) : (
              <EmptyState icon={CalendarClock} {...EMPTY_TEXT[queue]} />
            )
          }
        />

        {followUps.data && <Pagination meta={followUps.data.meta} onPageChange={setPage} className="mt-4" />}
      </PageContent>

      <Modal
        open={rescheduling !== null}
        onClose={() => setRescheduling(null)}
        title="Remarcar follow-up"
        footer={
          <div className="flex justify-end gap-2">
            <Button variant="secondary" onClick={() => setRescheduling(null)} disabled={update.isPending}>
              Cancelar
            </Button>
            <Button
              loading={update.isPending}
              disabled={!dueAt}
              onClick={() =>
                rescheduling &&
                update.mutate(
                  { id: rescheduling.id, payload: { due_at: new Date(dueAt).toISOString() } },
                  { onSuccess: () => setRescheduling(null) },
                )
              }
            >
              Remarcar
            </Button>
          </div>
        }
      >
        <Field label="Data e hora">
          <Input type="datetime-local" value={dueAt} onChange={(e) => setDueAt(e.target.value)} />
        </Field>
      </Modal>
    </Page>
  )
}
