import { useState, type ReactNode } from 'react'
import { createPortal } from 'react-dom'
import { Link, useLocation } from 'react-router'
import { ChevronLeft, EllipsisVertical } from 'lucide-react'
import { cn } from '@/shared/utils/cn'
import { ActionSheet } from './ActionSheet'
import { useLeaveScreen } from './navigation'
import { screenFor } from './screens'
import { useMobileSlots } from './slots.store'
import { useIsMobile } from './useIsMobile'
import { visibleActions, type AppAction } from './types'

export const barButton =
  'relative flex size-11 shrink-0 items-center justify-center rounded-full text-ws-ink-2 transition-transform active:scale-90 active:bg-ws-hover'

export function BackButton({ to }: { to: string }) {
  const leave = useLeaveScreen({ guarded: true })

  return (
    <button
      type="button"
      aria-label="Voltar"
      // Aberto direto por link/notificação não há histórico: sobe para a tela-mãe.
      onClick={() => leave(to)}
      className={cn(barButton, '-ml-2.5 text-ws-ink')}
    >
      <ChevronLeft className="size-6" />
    </button>
  )
}

/** Linha da barra superior: voltar (telas internas), título e ações. */
export function BarContent({ title, back, children }: { title: ReactNode; back: string | null; children?: ReactNode }) {
  return (
    <>
      {back && <BackButton to={back} />}
      <h1 className={cn('min-w-0 flex-1 truncate font-semibold tracking-[-0.01em] text-ws-ink', back ? 'text-[17px]' : 'text-[22px]')}>{title}</h1>
      {children}
    </>
  )
}

const fabClass =
  'flex size-14 items-center justify-center rounded-[18px] bg-ws-accent text-ws-accent-ink shadow-ws-pop transition-transform active:scale-90'

function Fab({ action }: { action: AppAction }) {
  return action.to ? (
    <Link to={action.to} aria-label={action.label} className={fabClass}>
      <action.icon className="size-6" />
    </Link>
  ) : (
    <button type="button" aria-label={action.label} onClick={action.onSelect} className={fabClass}>
      <action.icon className="size-6" />
    </button>
  )
}

/**
 * Cabeçalho da tela no modo aplicativo. Projeta título e ações na barra superior
 * e a ação principal no botão flutuante; no desktop não renderiza nada.
 */
export function MobileHeader({
  title,
  primary,
  menu,
  children,
}: {
  /** Padrão: título da rota (ver `screens.ts`). */
  title?: ReactNode
  primary?: AppAction
  menu?: AppAction[]
  /** Botões extras da barra (ícones de 44px). */
  children?: ReactNode
}) {
  const isMobile = useIsMobile()
  const screen = screenFor(useLocation().pathname)
  const { header, fab } = useMobileSlots()
  const [menuOpen, setMenuOpen] = useState(false)
  const items = visibleActions(menu)

  if (!isMobile) return null

  return (
    <>
      {header &&
        createPortal(
          <BarContent title={title ?? screen.title} back={screen.parent}>
            {children}
            {items.length > 0 && (
              <button type="button" aria-label="Mais opções" aria-haspopup="menu" onClick={() => setMenuOpen(true)} className={cn(barButton, '-mr-2.5')}>
                <EllipsisVertical className="size-5" />
              </button>
            )}
          </BarContent>,
          header,
        )}
      {fab && primary && !primary.hidden && createPortal(<Fab action={primary} />, fab)}
      <ActionSheet open={menuOpen} onClose={() => setMenuOpen(false)} actions={items} />
    </>
  )
}
