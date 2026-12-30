import { useState, type FormEvent } from 'react'
import { BrainCircuit, Pencil, PlugZap, Plus, Trash2 } from 'lucide-react'
import {
  Badge,
  Button,
  Card,
  CardContent,
  ConfirmDialog,
  EmptyState,
  Field,
  Input,
  Modal,
  Page,
  PageContent,
  PageHeader,
  Select,
  Skeleton,
  Switch,
} from '@/shared/design-system'
import { formatDate, formatRelative } from '@/shared/utils/format'
import { useAiChannels, useAiDrivers, useCheckAiChannel, useDeleteAiChannel, useSaveAiChannel } from '../hooks/useAiChannels'
import type { AiChannel, AiDriver } from '../services/ai-channels.service'

const DAY = 86_400_000

export default function AiChannelsPage() {
  const channels = useAiChannels()
  const drivers = useAiDrivers()
  const remove = useDeleteAiChannel()
  const [editing, setEditing] = useState<AiChannel | 'new' | null>(null)
  const [toDelete, setToDelete] = useState<AiChannel | null>(null)

  const options = drivers.data ?? []
  const openNew = () => setEditing('new')
  const isError = channels.isError || drivers.isError

  return (
    <Page>
      <PageHeader
        title="Canais de IA"
        description="Cada canal liga o sistema a um modelo de IA. A credencial fica criptografada e nunca volta para a tela."
        primary={options.length > 0 ? { label: 'Novo canal', icon: Plus, onSelect: openNew } : undefined}
      />
      <PageContent>
        {isError ? (
          <EmptyState
            icon={BrainCircuit}
            title="Não foi possível carregar"
            description="Verifique a conexão e tente de novo."
            action={
              <Button
                onClick={() => {
                  channels.refetch()
                  drivers.refetch()
                }}
              >
                Tentar de novo
              </Button>
            }
          />
        ) : !channels.data || !drivers.data ? (
          <Skeleton className="h-32 max-w-3xl rounded-2xl" />
        ) : channels.data.length === 0 ? (
          <EmptyState
            icon={BrainCircuit}
            title="Nenhum canal de IA"
            description={options.length > 0 ? 'Crie um canal para o SDR poder responder.' : 'Nenhum provedor de IA está disponível para esta empresa.'}
            action={
              options.length > 0 && (
                <Button onClick={openNew}>
                  <Plus className="size-4" aria-hidden="true" />
                  Novo canal
                </Button>
              )
            }
          />
        ) : (
          channels.data.map((channel) => (
            <ChannelCard
              key={channel.id}
              channel={channel}
              driver={options.find((item) => item.driver === channel.driver)}
              onEdit={() => setEditing(channel)}
              onDelete={() => setToDelete(channel)}
            />
          ))
        )}
      </PageContent>

      {editing && options.length > 0 && (
        <ChannelModal channel={editing === 'new' ? null : editing} drivers={options} onClose={() => setEditing(null)} />
      )}
      <ConfirmDialog
        open={toDelete !== null}
        onClose={() => setToDelete(null)}
        onConfirm={() => toDelete && remove.mutate(toDelete.id, { onSettled: () => setToDelete(null) })}
        loading={remove.isPending}
        title={`Excluir o canal ${toDelete?.name ?? ''}?`}
        description="Se o SDR usa este canal, ele para de responder e passa as conversas para você."
        confirmLabel="Excluir canal"
      />
    </Page>
  )
}

function ChannelCard({ channel, driver, onEdit, onDelete }: { channel: AiChannel; driver?: AiDriver; onEdit: () => void; onDelete: () => void }) {
  const check = useCheckAiChannel()
  const daysLeft = channel.credential_expires_at ? Math.ceil((new Date(channel.credential_expires_at).getTime() - Date.now()) / DAY) : null

  return (
    <Card className="max-w-3xl">
      <CardContent className="space-y-3">
        <div className="flex flex-wrap items-center gap-2">
          <h2 className="font-semibold text-foreground">{channel.name}</h2>
          <Badge variant={channel.is_active ? 'success' : 'neutral'}>{channel.is_active ? 'Ativo' : 'Inativo'}</Badge>
        </div>
        <p className="text-sm text-muted">
          {driver?.label ?? channel.driver}, modelo {channel.model}
        </p>
        <p role="status" className={channel.check_ok === false ? 'text-sm text-danger' : 'text-sm text-muted'}>
          {check.isPending
            ? 'Testando. Pode levar até um minuto.'
            : channel.check_message
              ? `${channel.check_message} Conferido ${formatRelative(channel.checked_at)}.`
              : 'A conexão ainda não foi testada.'}
        </p>
        {daysLeft !== null && (
          <p className={daysLeft <= 30 ? 'text-sm text-danger' : 'text-sm text-muted'}>
            {daysLeft <= 0 ? 'A credencial venceu' : 'A credencial vence'} em {formatDate(channel.credential_expires_at)}. {daysLeft <= 30 && 'Gere uma nova e troque aqui.'}
          </p>
        )}
        <div className="flex flex-wrap gap-2 pt-1">
          <Button size="sm" variant="secondary" loading={check.isPending} disabled={!driver} onClick={() => check.mutate(channel.id)}>
            <PlugZap className="size-3.5" aria-hidden="true" />
            Testar conexão
          </Button>
          <Button size="sm" variant="ghost" disabled={!driver} onClick={onEdit}>
            <Pencil className="size-3.5" aria-hidden="true" />
            Editar
          </Button>
          <Button size="sm" variant="ghost" onClick={onDelete}>
            <Trash2 className="size-3.5" aria-hidden="true" />
            Excluir
          </Button>
        </div>
      </CardContent>
    </Card>
  )
}

function ChannelModal({ channel, drivers, onClose }: { channel: AiChannel | null; drivers: AiDriver[]; onClose: () => void }) {
  const save = useSaveAiChannel()
  const [driver, setDriver] = useState(() => drivers.find((item) => item.driver === channel?.driver) ?? drivers[0])
  const [name, setName] = useState(channel?.name ?? driver.label)
  const [model, setModel] = useState(channel?.model ?? driver.default_model)
  const [credential, setCredential] = useState('')
  const [isActive, setIsActive] = useState(channel?.is_active ?? true)
  const keepsCredential = channel?.has_credential === true && channel.driver === driver.driver

  const submit = (event: FormEvent) => {
    event.preventDefault()
    save.mutate(
      { id: channel?.id ?? null, payload: { name, driver: driver.driver, model, credential: credential.trim() || null, is_active: isActive } },
      { onSuccess: onClose },
    )
  }

  return (
    <Modal
      open
      onClose={onClose}
      title={channel ? 'Editar canal' : 'Novo canal'}
      footer={
        <div className="flex justify-end gap-2">
          <Button variant="secondary" onClick={onClose} disabled={save.isPending}>
            Cancelar
          </Button>
          <Button type="submit" form="ai-channel" loading={save.isPending}>
            Salvar
          </Button>
        </div>
      }
    >
      <form id="ai-channel" onSubmit={submit} className="space-y-4">
        <Field label="Nome" required>
          <Input required maxLength={80} value={name} onChange={(e) => setName(e.target.value)} />
        </Field>
        <Field label="Provedor">
          <Select
            value={driver.driver}
            onChange={(e) => {
              const next = drivers.find((item) => item.driver === e.target.value) ?? driver
              setDriver(next)
              setModel(next.default_model)
            }}
            options={drivers.map((item) => ({ value: item.driver, label: item.label }))}
          />
        </Field>
        <Field label="Modelo" required>
          <Input required maxLength={80} list="ai-models" value={model} onChange={(e) => setModel(e.target.value)} />
        </Field>
        <datalist id="ai-models">
          {driver.models.map((item) => (
            <option key={item} value={item} />
          ))}
        </datalist>
        <Field
          label={driver.credential_label}
          required={!keepsCredential}
          hint={keepsCredential ? 'Já existe uma credencial salva. Preencha só para trocar.' : driver.credential_hint}
        >
          <Input type="password" autoComplete="new-password" required={!keepsCredential} value={credential} onChange={(e) => setCredential(e.target.value)} />
        </Field>
        <div className="flex min-h-11 items-center justify-between gap-3">
          <span className="text-sm font-medium text-foreground">Canal ativo</span>
          <Switch label="Canal ativo" checked={isActive} onCheckedChange={setIsActive} />
        </div>
      </form>
    </Modal>
  )
}
