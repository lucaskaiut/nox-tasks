import { Fingerprint } from 'lucide-react'
import { Button } from '@/modules/workspace/ui'
import { BottomSheet } from '@/shared/mobile'
import { closePasskeyOffer, useEnablePasskey, usePasskeyOffer } from '../hooks/usePasskeys'

/** Convite do aplicativo após entrar com senha; aparece uma vez por aparelho. */
export function PasskeyOffer() {
  const open = usePasskeyOffer((state) => state.open)
  const enable = useEnablePasskey()

  return (
    <BottomSheet
      open={open}
      onClose={closePasskeyOffer}
      title="Entrar com digital?"
      description="Da próxima vez, use a digital ou o rosto em vez da senha."
      footer={
        <div className="flex gap-2">
          <Button onClick={closePasskeyOffer}>Agora não</Button>
          <Button
            variant="primary"
            loading={enable.isPending}
            icon={<Fingerprint className="size-4.5" aria-hidden="true" />}
            onClick={() => enable.mutate(undefined, { onSettled: closePasskeyOffer })}
          >
            Ativar
          </Button>
        </div>
      }
    >
      <p className="text-[14.5px] text-ws-ink-2">
        Sua digital fica só no aparelho e não é enviada para nós. Para mudar depois, abra Mais e toque em Entrada com digital.
      </p>
    </BottomSheet>
  )
}
