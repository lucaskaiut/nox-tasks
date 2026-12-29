import { CloudOff } from 'lucide-react'
import { Button } from '@/modules/workspace/ui'
import { useOnline } from './useOnline'

/** O app abriu, mas não foi possível confirmar a sessão (sem rede ou servidor fora do ar). */
export function ConnectionError({ retrying, onRetry }: { retrying: boolean; onRetry: () => void }) {
  const online = useOnline()

  return (
    <div className="ws flex min-h-dvh flex-col items-center justify-center gap-2 px-8 text-center" role="alert">
      <CloudOff className="mb-2 size-10 text-ws-ink-3" aria-hidden="true" />
      <h1 className="text-[20px] font-semibold text-ws-ink">{online ? 'Não foi possível conectar' : 'Você está sem conexão'}</h1>
      <p className="max-w-xs text-[15px] text-ws-ink-2">
        {online ? 'O servidor não respondeu. Tente de novo em alguns instantes.' : 'Assim que a internet voltar, o aplicativo continua de onde parou.'}
      </p>
      <Button variant="primary" className="mt-4 min-w-44" loading={retrying} onClick={onRetry}>
        Tentar de novo
      </Button>
    </div>
  )
}
