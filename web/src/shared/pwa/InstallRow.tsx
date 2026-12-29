import { useState } from 'react'
import { Download, Share, SquarePlus } from 'lucide-react'
import { BottomSheet } from '@/shared/mobile'
import { isIos, promptInstall, usePwaStore } from './pwa.store'

/** Linha "Instalar aplicativo" da tela Mais; some quando já instalado ou sem suporte. */
export function InstallRow() {
  const { installPrompt, installed } = usePwaStore()
  const [open, setOpen] = useState(false)
  const ios = isIos()

  if (installed || (!installPrompt && !ios)) return null

  return (
    <>
      <button
        type="button"
        onClick={() => (installPrompt ? void promptInstall() : setOpen(true))}
        className="flex min-h-16 w-full items-center gap-3.5 rounded-ws-lg bg-ws-accent-tint px-4 text-left active:opacity-80"
      >
        <Download className="size-5.5 shrink-0 text-ws-accent" aria-hidden="true" />
        <span>
          <span className="block text-[16px] font-medium text-ws-ink">Instalar aplicativo</span>
          <span className="block text-[14px] text-ws-ink-2">Abra direto da tela inicial, em tela cheia</span>
        </span>
      </button>
      <BottomSheet open={open} onClose={() => setOpen(false)} title="Instalar no iPhone ou iPad">
        <ol className="flex flex-col gap-4 text-[16px] text-ws-ink">
          <li className="flex items-center gap-3">
            <Share className="size-5.5 shrink-0 text-ws-accent" aria-hidden="true" />
            <span>
              Toque em <strong>Compartilhar</strong> no navegador
            </span>
          </li>
          <li className="flex items-center gap-3">
            <SquarePlus className="size-5.5 shrink-0 text-ws-accent" aria-hidden="true" />
            <span>
              Escolha <strong>Adicionar à Tela de Início</strong>
            </span>
          </li>
        </ol>
      </BottomSheet>
    </>
  )
}
