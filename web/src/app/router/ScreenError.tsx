import { useEffect } from 'react'
import { useRouteError } from 'react-router'
import { TriangleAlert } from 'lucide-react'
import { Button } from '@/modules/workspace/ui'
import { useOnline } from '@/shared/pwa/useOnline'

/** Falha ao abrir uma tela (código não baixado ou erro inesperado), dentro do layout. */
export function ScreenError() {
  const error = useRouteError()
  const online = useOnline()
  // O navegador guarda a falha do módulo; só recarregar busca de novo.
  const missingCode = /dynamically imported module|importing a module|preload/i.test(String((error as Error)?.message ?? error))

  useEffect(() => {
    if (!missingCode) return
    const reload = () => window.location.reload()
    window.addEventListener('online', reload)

    return () => window.removeEventListener('online', reload)
  }, [missingCode])

  return (
    <div role="alert" className="ws flex min-h-[60vh] flex-col items-center justify-center gap-2 px-6 text-center !bg-transparent">
      <TriangleAlert className="mb-2 size-10 text-ws-ink-3" aria-hidden="true" />
      <h2 className="text-[20px] font-semibold text-ws-ink">{online ? 'Não foi possível abrir esta tela' : 'Você está sem conexão'}</h2>
      <p className="max-w-xs text-[15px] text-ws-ink-2">
        {online ? 'Tente de novo. Se continuar, volte e abra outra tela.' : 'Esta tela ainda não foi aberta neste aparelho e precisa de internet.'}
      </p>
      <Button variant="primary" className="mt-4 min-w-44" onClick={() => window.location.reload()}>
        Tentar de novo
      </Button>
    </div>
  )
}
