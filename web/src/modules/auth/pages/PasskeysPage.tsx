import { useState } from 'react'
import { Fingerprint, ShieldCheck } from 'lucide-react'
import { isApiError } from '@/shared/api/errors'
import { Button, Confirm, Empty, Field, LoadingBlock, PageHeader, Panel, Sheet, TextInput } from '@/modules/workspace/ui'
import { relative } from '@/modules/workspace/lib/format'
import { currentPasskeyId, useEnablePasskey, usePasskeys, usePasskeySupport, useRemovePasskey } from '../hooks/usePasskeys'
import type { Passkey } from '../services/passkey.service'

/** Aparelhos que entram na conta com digital ou rosto. */
export default function PasskeysPage() {
  const supported = usePasskeySupport()
  const passkeys = usePasskeys()
  const enable = useEnablePasskey()
  const remove = useRemovePasskey()
  const [asking, setAsking] = useState(false)
  const [password, setPassword] = useState('')
  const [removing, setRemoving] = useState<Passkey | null>(null)

  const list = passkeys.data ?? []
  const deviceId = currentPasskeyId()
  const active = list.some((passkey) => passkey.credential_id === deviceId)
  const canEnable = supported === true && passkeys.isSuccess && !active

  const closePassword = () => {
    setAsking(false)
    setPassword('')
    enable.reset()
  }

  const activate = (confirmed?: string) =>
    enable.mutate(confirmed, {
      onSuccess: closePassword,
      onError: (error) => {
        if (isApiError(error) && error.status === 423) setAsking(true)
        // Senha aceita, mas a leitura foi cancelada: não precisa pedir de novo.
        else if (!isApiError(error)) closePassword()
      },
    })

  return (
    <div className="ws-rise mx-auto max-w-3xl">
      <PageHeader
        title="Entrada com digital"
        description="Entre com a digital, o rosto ou o bloqueio de tela, sem digitar a senha."
        actions={
          canEnable && (
            <Button variant="primary" loading={enable.isPending && !asking} icon={<Fingerprint className="size-3.5" />} onClick={() => activate()}>
              Ativar neste aparelho
            </Button>
          )
        }
      />

      <div className="mb-6 flex gap-3 rounded-ws bg-ws-panel p-4 shadow-ws max-md:mb-3 max-md:rounded-ws-lg max-md:shadow-ws-xs">
        <ShieldCheck className="size-5 shrink-0 text-ws-accent" aria-hidden="true" />
        <p className="text-[13px] text-ws-ink-2 max-md:text-[14.5px]">
          {supported === false
            ? 'Este aparelho ou navegador não oferece entrada com digital. Confira se o bloqueio de tela está ativado.'
            : 'Sua digital fica só no aparelho e não é enviada para nós. A senha continua funcionando. Perdeu um aparelho? Remova-o aqui.'}
        </p>
      </div>

      {canEnable && (
        <Button
          variant="primary"
          className="mb-3 w-full md:hidden"
          loading={enable.isPending && !asking}
          icon={<Fingerprint className="size-4.5" />}
          onClick={() => activate()}
        >
          Ativar neste aparelho
        </Button>
      )}

      <Panel title="Aparelhos ativados" bodyClassName="p-1.5 pt-0">
        {passkeys.isLoading ? (
          <div className="p-4">
            <LoadingBlock rows={2} />
          </div>
        ) : list.length ? (
          <ul>
            {list.map((passkey) => (
              <li key={passkey.id} className="flex items-center gap-3 px-4 py-3">
                <Fingerprint className="size-4.5 shrink-0 text-ws-ink-3" aria-hidden="true" />
                <div className="min-w-0 flex-1">
                  <p className="truncate text-[13.5px] text-ws-ink max-md:text-[16px]">
                    {passkey.name}
                    {passkey.credential_id === deviceId && <span className="text-ws-ink-3"> · este aparelho</span>}
                  </p>
                  <p className="text-[12px] text-ws-ink-3 max-md:text-[14px]">
                    {passkey.last_used_at ? `Usado ${relative(passkey.last_used_at)}` : `Ativado ${relative(passkey.created_at)}`}
                  </p>
                </div>
                <Button size="sm" variant="danger" className="max-md:h-11" aria-label={`Remover ${passkey.name}`} onClick={() => setRemoving(passkey)}>
                  Remover
                </Button>
              </li>
            ))}
          </ul>
        ) : (
          <div className="p-4">
            <Empty icon={Fingerprint} title="Nenhum aparelho ativado" description="Ative em cada aparelho que você usa para entrar." />
          </div>
        )}
      </Panel>

      <Sheet
        open={asking}
        onClose={closePassword}
        title="Confirme sua senha"
        footer={
          <Button type="submit" form="passkey-password" variant="primary" loading={enable.isPending} disabled={!password}>
            Continuar
          </Button>
        }
      >
        <form
          id="passkey-password"
          onSubmit={(event) => {
            event.preventDefault()
            activate(password)
          }}
        >
          <Field
            label="Senha"
            htmlFor="passkey-password-input"
            hint="Faz um tempo que você entrou. Confirme que é você."
            error={isApiError(enable.error) ? enable.error.fieldErrors.password?.[0] : undefined}
          >
            <TextInput
              id="passkey-password-input"
              type="password"
              autoComplete="current-password"
              autoFocus
              value={password}
              onChange={(event) => setPassword(event.target.value)}
            />
          </Field>
        </form>
      </Sheet>

      <Confirm
        open={Boolean(removing)}
        destructive
        title={`Remover "${removing?.name}"?`}
        description="Este aparelho volta a precisar de e-mail e senha para entrar. Quem já está conectado nele continua até sair."
        confirmLabel="Remover"
        loading={remove.isPending}
        onClose={() => setRemoving(null)}
        onConfirm={() => remove.mutate(removing!, { onSuccess: () => setRemoving(null) })}
      />
    </div>
  )
}
