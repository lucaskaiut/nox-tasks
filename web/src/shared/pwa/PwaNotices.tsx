import { useState } from 'react'
import { CloudOff, RefreshCw } from 'lucide-react'
import { applyUpdate, usePwaStore } from './pwa.store'
import { useOnline } from './useOnline'

/** Avisos do aplicativo: sem conexão e nova versão disponível. */
export function PwaNotices() {
  const online = useOnline()
  const waiting = usePwaStore((state) => state.waiting)
  const [dismissed, setDismissed] = useState<ServiceWorker | null>(null)
  const [updating, setUpdating] = useState(false)
  const showUpdate = online && waiting && waiting !== dismissed

  if (online && !showUpdate) return null

  return (
    <div data-kind={online ? 'update' : 'offline'} className="app-notice ws pointer-events-none fixed inset-x-0 bottom-[calc(var(--tabbar-h,0px)+12px)] z-40 flex justify-center !bg-transparent px-4 max-md:justify-start md:bottom-4">
      <div
        role="status"
        className="pointer-events-auto flex min-h-12 items-center gap-3 rounded-ws-lg bg-ws-ink py-1.5 pr-2 pl-4 text-[14.5px] text-ws-canvas shadow-ws-pop max-md:max-w-[calc(100vw-108px)]"
      >
        {!online ? (
          <span className="flex items-center gap-2.5 pr-2">
            <CloudOff className="size-4.5 shrink-0" aria-hidden="true" />
            Sem conexão
          </span>
        ) : (
          <>
            <span className="min-w-0">Nova versão disponível</span>
            <button
              type="button"
              disabled={updating}
              onClick={() => {
                setUpdating(true)
                applyUpdate()
              }}
              className="flex h-10 shrink-0 items-center gap-2 rounded-ws bg-ws-canvas/15 px-3 font-semibold"
            >
              <RefreshCw className={updating ? 'size-4 animate-spin' : 'size-4'} aria-hidden="true" />
              Atualizar
            </button>
            <button type="button" onClick={() => setDismissed(waiting)} className="h-10 shrink-0 px-2 opacity-80 max-md:hidden">
              Depois
            </button>
          </>
        )}
      </div>
    </div>
  )
}
