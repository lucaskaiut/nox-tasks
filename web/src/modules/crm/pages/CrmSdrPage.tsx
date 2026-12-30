import { useState, type FormEvent } from 'react'
import { Link } from 'react-router'
import { BotMessageSquare, ChevronRight, Plus, Trash2 } from 'lucide-react'
import {
  Alert,
  Badge,
  Button,
  Card,
  CardContent,
  CardHeader,
  EmptyState,
  Field,
  Input,
  Page,
  PageContent,
  PageHeader,
  RadioGroup,
  Select,
  Skeleton,
  Switch,
  Textarea,
} from '@/shared/design-system'
import { Permission } from '@/shared/constants/permissions'
import { usePermissions } from '@/shared/hooks/usePermissions'
import { formatRelative } from '@/shared/utils/format'
import { useSdrQueue, useSdrSettings, useUpdateSdrSettings } from '../hooks/useCrm'
import type { CrmSdrOffer, CrmSdrSettings } from '../types/crm.types'

export default function CrmSdrPage() {
  const { can } = usePermissions()
  const canManage = can(Permission.CRM_MANAGE)
  const settings = useSdrSettings(canManage)

  return (
    <Page>
      <PageHeader
        title="SDR"
        description="Conversa com os leads no WhatsApp comercial. Se você responder pelo aplicativo, ele sai da conversa até você retomar."
      />
      <PageContent>
        <Queue />
        {canManage &&
          (settings.isLoading ? (
            <Skeleton className="h-120 max-w-3xl rounded-2xl" />
          ) : settings.data ? (
            <SettingsForm settings={settings.data} />
          ) : (
            <EmptyState
              icon={BotMessageSquare}
              title="Não foi possível carregar"
              description="Verifique a conexão e tente de novo."
              action={<Button onClick={() => settings.refetch()}>Tentar de novo</Button>}
            />
          ))}
      </PageContent>
    </Page>
  )
}

function Queue() {
  const { data: queue, isError, refetch } = useSdrQueue()

  return (
    <Card className="max-w-3xl">
      <CardHeader title="Esperando você" />
      <CardContent>
        {isError ? (
          <div className="flex flex-wrap items-center gap-3 text-sm text-muted">
            Não foi possível carregar as conversas.
            <Button size="sm" variant="secondary" onClick={() => refetch()}>
              Tentar de novo
            </Button>
          </div>
        ) : !queue ? (
          <Skeleton className="h-12" />
        ) : queue.length === 0 ? (
          <p className="text-sm text-muted">Nenhuma conversa esperando. Respostas para aprovar e pedidos de ajuda aparecem aqui.</p>
        ) : (
          <ul className="-my-2 divide-y divide-surface-3">
            {queue.map((item) => (
              <li key={`${item.kind}-${item.lead_id}`}>
                <Link to={`/crm/leads/${item.lead_id}`} className="flex min-h-14 items-center gap-3 py-3 hover:text-primary">
                  <span className="min-w-0 flex-1">
                    <span className="flex flex-wrap items-center gap-2">
                      <span className="font-medium text-foreground">{item.lead_name}</span>
                      <Badge variant={item.kind === 'draft' ? 'primary' : 'warning'}>{item.kind === 'draft' ? 'Aprovar resposta' : 'Precisa de você'}</Badge>
                      <span className="text-xs text-muted">{formatRelative(item.since)}</span>
                    </span>
                    {item.text && <span className="mt-0.5 line-clamp-2 text-sm text-muted">{item.text}</span>}
                  </span>
                  <ChevronRight className="size-4 shrink-0 text-muted" aria-hidden="true" />
                </Link>
              </li>
            ))}
          </ul>
        )}
      </CardContent>
    </Card>
  )
}

type OfferRow = CrmSdrOffer & { key: string }

function SettingsForm({ settings }: { settings: CrmSdrSettings }) {
  const { can } = usePermissions()
  const update = useUpdateSdrSettings()
  const [form, setForm] = useState(settings)
  const [offers, setOffers] = useState<OfferRow[]>(() => settings.offers.map((offer) => ({ ...offer, key: crypto.randomUUID() })))
  const set = (values: Partial<CrmSdrSettings>) => setForm((current) => ({ ...current, ...values }))
  const setOffer = (key: string, values: Partial<CrmSdrOffer>) =>
    setOffers((rows) => rows.map((row) => (row.key === key ? { ...row, ...values } : row)))

  const payload = (values: CrmSdrSettings) => ({
    enabled: values.enabled,
    mode: values.mode,
    follow_ups: values.follow_ups,
    channel_id: values.channel_id,
    instructions: values.instructions,
    offers: offers.map(({ name, price, details }) => ({ name, price, details })),
    max_replies_per_lead: values.max_replies_per_lead,
    max_replies_per_day: values.max_replies_per_day,
  })
  const submit = (event: FormEvent) => {
    event.preventDefault()
    update.mutate(payload(form))
  }

  /** O botão geral age na hora: desligar não pode depender de salvar o resto. */
  const toggle = (enabled: boolean) =>
    update.mutate(
      {
        enabled,
        mode: settings.mode,
        follow_ups: settings.follow_ups,
        channel_id: enabled ? form.channel_id : settings.channel_id,
        instructions: settings.instructions,
        offers: settings.offers,
        max_replies_per_lead: settings.max_replies_per_lead,
        max_replies_per_day: settings.max_replies_per_day,
      },
      { onSuccess: () => set({ enabled }) },
    )

  const channel = form.channels.find((item) => item.id === form.channel_id)

  return (
    <form onSubmit={submit} className="flex max-w-3xl flex-col gap-5 max-md:gap-3">
      <Card>
        <CardHeader
          title={form.enabled ? 'O SDR está ligado' : 'O SDR está desligado'}
          description={form.enabled ? 'Desligar para todas as respostas na hora.' : 'Os leads continuam chegando e você recebe os avisos.'}
          actions={<Switch label="Ligar o SDR" checked={form.enabled} disabled={update.isPending} onCheckedChange={toggle} />}
        />
        <CardContent className="space-y-5">
          <Field label="Canal de IA">
            <Select
              value={form.channel_id ?? ''}
              onChange={(e) => set({ channel_id: e.target.value || null })}
              options={[
                { value: '', label: form.channels.length ? 'Escolha um canal' : 'Nenhum canal cadastrado' },
                ...form.channels.map((item) => ({ value: item.id, label: item.is_active ? item.name : `${item.name} (inativo)` })),
              ]}
            />
          </Field>
          {(form.channels.length === 0 || channel?.is_active === false) && (
            <Alert variant="warning" title={channel ? 'Este canal está inativo' : 'O SDR precisa de um canal de IA'}>
              {can(Permission.AI_MANAGE) ? (
                <Link to="/ai-channels" className="font-medium underline">
                  Abrir canais de IA
                </Link>
              ) : (
                'Peça a um administrador para configurar.'
              )}
            </Alert>
          )}
          <Field label="Envio das respostas">
            <RadioGroup
              aria-label="Envio das respostas"
              name="mode"
              value={form.mode}
              onChange={(mode) => set({ mode: mode as CrmSdrSettings['mode'] })}
              options={[
                { value: 'draft', label: 'Com aprovação', description: 'O SDR escreve e você envia pela página do lead.' },
                { value: 'auto', label: 'Automático', description: 'O SDR responde sozinho e chama você quando precisar.' },
              ]}
            />
          </Field>
          <div className="flex items-start justify-between gap-4">
            <div>
              <p className="text-sm font-medium text-foreground">Retomar quem parou de responder</p>
              <p className="mt-0.5 text-sm text-muted">
                No mesmo dia, em 3 e em 7 dias, ou na data que o lead pedir. Em dias úteis, das 9h às 18h. Depois de 24 horas sem resposta, usa modelos aprovados pela Meta, que são cobrados.
                {form.mode === 'draft' && ' Com aprovação, você recebe o texto para enviar.'}
              </p>
            </div>
            <Switch label="Retomar quem parou de responder" checked={form.follow_ups} onCheckedChange={(follow_ups) => set({ follow_ups })} />
          </div>
        </CardContent>
      </Card>

      <Card>
        <CardHeader title="Instruções" description="Objetivo, tom e o que passar para você. Valem para qualquer canal de IA." />
        <CardContent>
          <Textarea aria-label="Instruções do SDR" rows={14} maxLength={12000} value={form.instructions} onChange={(e) => set({ instructions: e.target.value })} />
        </CardContent>
      </Card>

      <Card>
        <CardHeader title="Ofertas e preços" description="O SDR só informa valores e condições escritos aqui ou nas instruções." />
        <CardContent className="space-y-4">
          {offers.map((offer, index) => (
            <fieldset key={offer.key} className="space-y-3 rounded-xl bg-surface-2/50 p-4">
              <legend className="sr-only">Oferta {index + 1}</legend>
              <div className="grid gap-3 sm:grid-cols-2">
                <Field label="Produto ou serviço" required>
                  <Input className="bg-surface" required maxLength={120} value={offer.name} onChange={(e) => setOffer(offer.key, { name: e.target.value })} />
                </Field>
                <Field label="Preço" required>
                  <Input className="bg-surface" required maxLength={200} placeholder="R$ 697 por mês" value={offer.price} onChange={(e) => setOffer(offer.key, { price: e.target.value })} />
                </Field>
              </div>
              <Field label="O que inclui e condições">
                <Textarea className="bg-surface" rows={3} maxLength={2000} value={offer.details ?? ''} onChange={(e) => setOffer(offer.key, { details: e.target.value || null })} />
              </Field>
              <Button type="button" size="sm" variant="ghost" onClick={() => setOffers((rows) => rows.filter((row) => row.key !== offer.key))}>
                <Trash2 className="size-3.5" aria-hidden="true" />
                Remover oferta
              </Button>
            </fieldset>
          ))}
          {offers.length === 0 && <p className="text-sm text-muted">Sem ofertas, o SDR passa para você toda pergunta de preço.</p>}
          <Button type="button" size="sm" variant="secondary" onClick={() => setOffers((rows) => [...rows, { key: crypto.randomUUID(), name: '', price: '', details: null }])}>
            <Plus className="size-3.5" aria-hidden="true" />
            Adicionar oferta
          </Button>
        </CardContent>
      </Card>

      <Card>
        <CardHeader title="Limites em 24 horas" description="Ao chegar no limite, o SDR passa a conversa para você." />
        <CardContent className="grid gap-4 sm:grid-cols-2">
          <Field label="Respostas por lead">
            <Input type="number" min={1} max={100} required value={form.max_replies_per_lead} onChange={(e) => set({ max_replies_per_lead: Number(e.target.value) })} />
          </Field>
          <Field label="Respostas no total">
            <Input type="number" min={1} max={1000} required value={form.max_replies_per_day} onChange={(e) => set({ max_replies_per_day: Number(e.target.value) })} />
          </Field>
        </CardContent>
      </Card>

      <div>
        <Button type="submit" loading={update.isPending}>
          Salvar
        </Button>
      </div>
    </form>
  )
}
