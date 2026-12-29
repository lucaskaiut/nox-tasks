import { useState } from 'react'
import { Link } from 'react-router'
import { Check, ExternalLink, MessageCircle, Search, Undo2, X } from 'lucide-react'
import {
  Badge,
  Button,
  EmptyState,
  Field,
  Input,
  Modal,
  Page,
  PageContent,
  PageHeader,
  Pagination,
  SegmentedControl,
  Select,
  DataTable,
  Textarea,
  buttonClasses,
  type Column,
} from '@/shared/design-system'
import { FilterPanel, FilterRow, useScreenState } from '@/shared/mobile'
import { Permission } from '@/shared/constants/permissions'
import { useDebounce } from '@/shared/hooks/useDebounce'
import { usePermissions } from '@/shared/hooks/usePermissions'
import { formatDateTime } from '@/shared/utils/format'
import {
  useCrmProspects,
  useCrmProspectSummary,
  useDiscardProspect,
  useMarkProspectSent,
  useUndoProspectSent,
  useUpdateCrmLead,
} from '../hooks/useCrm'
import { whatsappUrl, type CrmLead, type CrmProspectQueue } from '../types/crm.types'

const DISCARD_REASONS = ['Número sem WhatsApp', 'Pediu para não receber', 'Já tem site bom', 'Fora do perfil']

const EMPTY_TEXT: Record<CrmProspectQueue, { title: string; description: string }> = {
  pending: {
    title: 'Nenhum contato a enviar',
    description: 'A Selene repõe a lista a cada ciclo (8h, 14h e 20h).',
  },
  sent: { title: 'Nenhuma mensagem enviada', description: 'Os contatos marcados como enviados aparecem aqui.' },
  discarded: { title: 'Nenhum contato descartado', description: 'Quem for descartado não volta para a lista.' },
}

export default function CrmProspectsPage() {
  const { can } = usePermissions()
  const canUpdate = can(Permission.CRM_UPDATE)

  const [queue, setQueue] = useScreenState<CrmProspectQueue>('queue', 'pending')
  const [segment, setSegment] = useScreenState('segment', '')
  const [city, setCity] = useScreenState('city', '')
  const [search, setSearch] = useScreenState('search', '')
  const [page, setPage] = useScreenState('page', 1)
  const [editing, setEditing] = useState<CrmLead | null>(null)
  const [message, setMessage] = useState('')
  const [discarding, setDiscarding] = useState<CrmLead | null>(null)
  const [reason, setReason] = useState(DISCARD_REASONS[0])

  const debouncedSearch = useDebounce(search, 300)
  const summary = useCrmProspectSummary().data
  const prospects = useCrmProspects({
    queue,
    segment,
    city,
    search: debouncedSearch.trim(),
    page,
    per_page: 20,
  })

  const markSent = useMarkProspectSent()
  const undoSent = useUndoProspectSent()
  const discard = useDiscardProspect()
  const updateLead = useUpdateCrmLead()

  const filter = (apply: () => void) => {
    apply()
    setPage(1)
  }

  const openMessage = (lead: CrmLead) => {
    setMessage(lead.whatsapp_message ?? '')
    setEditing(lead)
  }

  const renderActions = (lead: CrmLead) => {
    if (queue === 'discarded') return <span className="text-[13px] text-muted">{lead.lost_reason}</span>

    const openChat = lead.whatsapp_number && (
      <a
        href={whatsappUrl(lead.whatsapp_number, queue === 'pending' ? lead.whatsapp_message : null)}
        target="_blank"
        rel="noopener noreferrer"
        className={buttonClasses(queue === 'pending' ? 'primary' : 'secondary', 'sm')}
      >
        <MessageCircle className="size-4" aria-hidden="true" />
        Abrir
      </a>
    )

    return (
      <div className="flex items-center gap-2 whitespace-nowrap max-md:[&>a]:flex-1">
        {queue === 'sent' && (
          <div className="mr-1">
            {lead.stage && <Badge>{lead.stage.name}</Badge>}
            <p className="mt-1 text-xs text-muted">{formatDateTime(lead.whatsapp_sent_at)}</p>
          </div>
        )}
        {openChat}
        {canUpdate && queue === 'pending' && (
          <Button
            variant="secondary"
            size="sm"
            disabled={markSent.isPending}
            onClick={() => markSent.mutate(lead.id)}
          >
            <Check className="size-4" aria-hidden="true" />
            Enviada
          </Button>
        )}
        {canUpdate && queue === 'sent' && lead.stage?.name === 'Contatado' && (
          <Button
            variant="ghost"
            size="sm"
            disabled={undoSent.isPending}
            onClick={() => undoSent.mutate(lead.id)}
            aria-label={`Desfazer envio para ${lead.company_name ?? lead.name}`}
          >
            <Undo2 className="size-4" aria-hidden="true" />
          </Button>
        )}
        {canUpdate && (
          <Button
            variant="ghost"
            size="sm"
            onClick={() => {
              setReason(DISCARD_REASONS[0])
              setDiscarding(lead)
            }}
            aria-label={`Descartar ${lead.company_name ?? lead.name}`}
          >
            <X className="size-4" aria-hidden="true" />
          </Button>
        )}
      </div>
    )
  }

  const renderPhone = (lead: CrmLead) => (
    <div className="whitespace-nowrap max-md:flex max-md:items-center max-md:justify-between">
      <span className="tabular-nums text-foreground">{lead.phone}</span>
      {lead.source_url && (
        <a
          href={lead.source_url}
          target="_blank"
          rel="noopener noreferrer"
          className="mt-0.5 flex items-center gap-1 text-xs text-muted hover:text-foreground max-md:min-h-9 max-md:text-[14px]"
        >
          Fonte
          <ExternalLink className="size-3" aria-hidden="true" />
        </a>
      )}
    </div>
  )

  const renderMessage = (lead: CrmLead) => (
    <button
      type="button"
      onClick={() => openMessage(lead)}
      className="line-clamp-2 max-w-md cursor-pointer text-left text-[13px] text-muted hover:text-foreground max-md:line-clamp-3 max-md:w-full max-md:rounded-lg max-md:bg-surface-2 max-md:px-3 max-md:py-2.5 max-md:text-[14.5px] md:min-w-48"
    >
      {lead.whatsapp_message || 'Escrever mensagem'}
    </button>
  )

  const columns: Array<Column<CrmLead>> = [
    {
      key: 'company',
      header: 'Estabelecimento',
      render: (lead) => (
        <div className="min-w-44 max-md:min-w-0">
          <Link to={`/crm/leads/${lead.id}`} className="font-medium text-foreground hover:text-primary">
            {lead.company_name ?? lead.name}
          </Link>
          <p className="mt-0.5 text-xs text-muted">{[lead.segment, lead.city].filter(Boolean).join(' · ')}</p>
          {/* No celular a tabela vira lista: telefone, mensagem e ações ficam na mesma célula. */}
          <div className="mt-2.5 space-y-3 md:hidden">
            {renderPhone(lead)}
            {renderMessage(lead)}
            {renderActions(lead)}
          </div>
        </div>
      ),
    },
    {
      key: 'phone',
      header: 'Telefone',
      mobile: 'hidden',
      render: renderPhone,
    },
    {
      key: 'message',
      header: 'Mensagem',
      mobile: 'hidden',
      render: renderMessage,
    },
    {
      key: 'actions',
      header: queue === 'pending' ? 'Enviar' : 'Situação',
      mobile: 'hidden',
      render: renderActions,
    },
  ]

  const count = (value: number | undefined) => (value === undefined ? '' : ` (${value})`)

  return (
    <Page>
      <PageHeader
        title="Lista de WhatsApp"
        description={`Abra a conversa, envie a mensagem e marque como enviada.${
          summary ? ` Enviadas hoje: ${summary.sent_today}.` : ''
        }`}
      />

      <PageContent>
        <SegmentedControl
          className="mb-4 max-w-xl"
          value={queue}
          onChange={(value) => filter(() => setQueue(value))}
          options={[
            { value: 'pending', label: `A enviar${count(summary?.pending)}` },
            { value: 'sent', label: `Enviadas${count(summary?.sent)}` },
            { value: 'discarded', label: `Descartadas${count(summary?.discarded)}` },
          ]}
        />

        <FilterPanel
          search={{ value: search, onChange: (value) => filter(() => setSearch(value)), placeholder: 'Buscar nome ou telefone' }}
          active={[segment, city].filter(Boolean).length}
          onClear={() =>
            filter(() => {
              setSegment('')
              setCity('')
            })
          }
          desktop={
        <div className="mb-5 grid gap-3 sm:grid-cols-3">
          <div className="relative">
            <Search
              className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted"
              aria-hidden="true"
            />
            <Input
              value={search}
              onChange={(e) => filter(() => setSearch(e.target.value))}
              placeholder="Buscar nome ou telefone"
              aria-label="Buscar nome ou telefone"
              className="pl-9"
            />
          </div>
          <Select
            aria-label="Segmento"
            value={segment}
            onChange={(e) => filter(() => setSegment(e.target.value))}
            options={[
              { value: '', label: 'Todos os segmentos' },
              ...(summary?.segments ?? []).map((value) => ({ value, label: value })),
            ]}
          />
          <Select
            aria-label="Cidade"
            value={city}
            onChange={(e) => filter(() => setCity(e.target.value))}
            options={[
              { value: '', label: 'Todas as cidades' },
              ...(summary?.cities ?? []).map((value) => ({ value, label: value })),
            ]}
          />
        </div>
          }
        >
          <FilterRow label="Segmento">
          <Select
            aria-label="Segmento"
            value={segment}
            onChange={(e) => filter(() => setSegment(e.target.value))}
            options={[
              { value: '', label: 'Todos os segmentos' },
              ...(summary?.segments ?? []).map((value) => ({ value, label: value })),
            ]}
          />
          </FilterRow>
          <FilterRow label="Cidade">
          <Select
            aria-label="Cidade"
            value={city}
            onChange={(e) => filter(() => setCity(e.target.value))}
            options={[
              { value: '', label: 'Todas as cidades' },
              ...(summary?.cities ?? []).map((value) => ({ value, label: value })),
            ]}
          />
          </FilterRow>
        </FilterPanel>

        <DataTable
          caption="Contatos para prospecção por WhatsApp"
          columns={columns}
          rows={prospects.data?.data ?? []}
          rowKey={(lead) => lead.id}
          loading={prospects.isLoading}
          emptyState={
            prospects.isError ? (
              <EmptyState
                icon={MessageCircle}
                title="Não foi possível carregar a lista"
                description="Verifique a conexão e tente de novo."
                action={<Button onClick={() => prospects.refetch()}>Tentar de novo</Button>}
              />
            ) : (
              <EmptyState icon={MessageCircle} {...EMPTY_TEXT[queue]} />
            )
          }
        />

        {prospects.data && (
          <Pagination
            meta={prospects.data.meta}
            onPageChange={setPage}
            className="mt-4"
          />
        )}
      </PageContent>

      <Modal
        open={editing !== null}
        onClose={() => setEditing(null)}
        title={editing?.company_name ?? 'Mensagem'}
        footer={
          <div className="flex justify-end gap-2">
            <Button variant="secondary" onClick={() => setEditing(null)} disabled={updateLead.isPending}>
              Fechar
            </Button>
            {canUpdate && (
              <Button
                loading={updateLead.isPending}
                onClick={() =>
                  editing &&
                  updateLead.mutate(
                    { id: editing.id, payload: { whatsapp_message: message.trim() || null } },
                    { onSuccess: () => setEditing(null) },
                  )
                }
              >
                Salvar mensagem
              </Button>
            )}
          </div>
        }
      >
        <div className="space-y-4">
          <Field label="Mensagem">
            <Textarea
              rows={9}
              maxLength={2000}
              value={message}
              readOnly={!canUpdate}
              onChange={(e) => setMessage(e.target.value)}
            />
          </Field>
          {editing?.notes && (
            <div>
              <p className="mb-1 text-xs font-medium text-muted">Observações da Selene</p>
              <p className="text-sm whitespace-pre-wrap text-foreground">{editing.notes}</p>
            </div>
          )}
          {editing?.website && (
            <a
              href={editing.website}
              target="_blank"
              rel="noopener noreferrer"
              className="inline-flex items-center gap-1 text-sm text-primary hover:underline"
            >
              Site atual
              <ExternalLink className="size-3.5" aria-hidden="true" />
            </a>
          )}
        </div>
      </Modal>

      <Modal
        open={discarding !== null}
        onClose={() => setDiscarding(null)}
        title={`Descartar ${discarding?.company_name ?? 'contato'}`}
        footer={
          <div className="flex justify-end gap-2">
            <Button variant="secondary" onClick={() => setDiscarding(null)} disabled={discard.isPending}>
              Cancelar
            </Button>
            <Button
              variant="danger"
              loading={discard.isPending}
              onClick={() =>
                discarding &&
                discard.mutate({ id: discarding.id, reason }, { onSuccess: () => setDiscarding(null) })
              }
            >
              Descartar
            </Button>
          </div>
        }
      >
        <Field label="Motivo">
          <Select
            value={reason}
            onChange={(e) => setReason(e.target.value)}
            options={DISCARD_REASONS.map((value) => ({ value, label: value }))}
          />
        </Field>
      </Modal>
    </Page>
  )
}
