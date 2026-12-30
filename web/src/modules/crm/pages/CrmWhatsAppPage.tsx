import { useState, type FormEvent } from 'react'
import {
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
  Select,
  Skeleton,
} from '@/shared/design-system'
import { Smartphone } from 'lucide-react'
import { formatDateTime } from '@/shared/utils/format'
import { useCrmAssignees, useCrmWhatsAppSettings, useUpdateCrmWhatsAppSettings } from '../hooks/useCrm'
import type { CrmWhatsAppSettings } from '../types/crm.types'

export default function CrmWhatsAppPage() {
  const settings = useCrmWhatsAppSettings()

  return (
    <Page>
      <PageHeader
        title="WhatsApp do CRM"
        description="O número comercial. Quem escreve para ele vira lead, e o que você envia pelo aplicativo marca o lead como contatado."
      />
      <PageContent>
        {settings.isLoading ? (
          <Skeleton className="h-80 max-w-2xl rounded-2xl" />
        ) : settings.data ? (
          <SettingsForm settings={settings.data} />
        ) : (
          <EmptyState
            icon={Smartphone}
            title="Não foi possível carregar"
            description="Verifique a conexão e tente de novo."
            action={<Button onClick={() => settings.refetch()}>Tentar de novo</Button>}
          />
        )}
      </PageContent>
    </Page>
  )
}

function SettingsForm({ settings }: { settings: CrmWhatsAppSettings }) {
  const assignees = useCrmAssignees()
  const update = useUpdateCrmWhatsAppSettings()

  const [phoneNumberId, setPhoneNumberId] = useState(settings.phone_number_id ?? '')
  const [accountId, setAccountId] = useState(settings.falow_account_id ?? '')
  const [token, setToken] = useState('')
  const [notifyUserId, setNotifyUserId] = useState(settings.notify_user_id ?? '')

  const save = (extra: Record<string, unknown> = {}) =>
    update.mutate(
      {
        phone_number_id: phoneNumberId.trim() || null,
        falow_account_id: accountId.trim() || null,
        falow_token: token.trim() || null,
        notify_user_id: notifyUserId || null,
        ...extra,
      },
      { onSuccess: () => setToken('') },
    )

  const submit = (event: FormEvent) => {
    event.preventDefault()
    save()
  }

  const canSync = settings.phone_number_id && settings.falow_account_id && settings.has_falow_token

  return (
    <Card className="max-w-2xl">
      <CardHeader title="Número comercial" />
      <CardContent>
        <form onSubmit={submit} className="space-y-4">
          <Field label="Identificador do número na Meta" hint="Sem ele, as mensagens seguem para a triagem de atendimento.">
            <Input inputMode="numeric" value={phoneNumberId} onChange={(e) => setPhoneNumberId(e.target.value)} />
          </Field>
          <Field label="Identificador da conta no Falow">
            <Input value={accountId} onChange={(e) => setAccountId(e.target.value)} />
          </Field>
          <Field
            label="Token do Falow"
            hint={
              settings.has_falow_token
                ? 'Já existe um token salvo. Preencha só para trocar.'
                : 'Usado para recuperar mensagens cujo aviso se perdeu.'
            }
          >
            <Input type="password" autoComplete="new-password" value={token} onChange={(e) => setToken(e.target.value)} />
          </Field>
          <Field label="Quem recebe os avisos" hint="Vale para leads sem responsável.">
            <Select
              value={notifyUserId}
              onChange={(e) => setNotifyUserId(e.target.value)}
              options={[
                { value: '', label: 'Ninguém' },
                ...(assignees.data ?? []).map((user) => ({ value: user.id, label: user.name })),
              ]}
            />
          </Field>

          <p className={settings.check_error ? 'text-sm text-danger' : 'text-sm text-muted'} role="status">
            {settings.check_error ??
              (canSync
                ? settings.checked_at
                  ? `Última conferência de mensagens: ${formatDateTime(settings.checked_at)}.`
                  : 'A primeira conferência acontece em até 10 minutos.'
                : 'Sem o token e os identificadores, mensagens perdidas não são recuperadas.')}
          </p>

          <div className="flex flex-wrap gap-2">
            <Button type="submit" loading={update.isPending}>
              Salvar
            </Button>
            {settings.has_falow_token && (
              <Button variant="ghost" disabled={update.isPending} onClick={() => save({ falow_token: null, remove_falow_token: true })}>
                Remover token
              </Button>
            )}
          </div>
        </form>
      </CardContent>
    </Card>
  )
}
