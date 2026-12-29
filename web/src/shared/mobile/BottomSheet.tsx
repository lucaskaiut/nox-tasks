import { useEffect, useLayoutEffect, useRef, useState, type PointerEvent, type ReactNode } from 'react'
import { createPortal } from 'react-dom'
import { X } from 'lucide-react'
import { cn } from '@/shared/utils/cn'
import { registerSheet } from './backGuard'
import { DiscardSheet } from './DiscardSheet'

const EASE_OUT = 'cubic-bezier(0.2, 0.9, 0.3, 1)'
const FOCUSABLE = 'a[href], button:not(:disabled), input:not(:disabled), select:not(:disabled), textarea:not(:disabled)'
const reducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches

let openSheets = 0

function lockScroll() {
  openSheets += 1
  document.documentElement.classList.add('sheet-open')

  return () => {
    openSheets -= 1
    if (openSheets === 0) document.documentElement.classList.remove('sheet-open')
  }
}

interface CloseWatcherLike {
  onclose: (() => void) | null
  destroy: () => void
}
type CloseWatcherConstructor = new () => CloseWatcherLike

/** Botão/gesto "voltar" do Android fecha a folha em vez de sair da tela; no resto, Esc. */
function watchClose(onClose: () => void) {
  const Watcher = (window as unknown as { CloseWatcher?: CloseWatcherConstructor }).CloseWatcher
  if (Watcher) {
    let watcher: CloseWatcherLike
    // Cada observador serve uma vez; rearma para o caso de a folha continuar aberta.
    const arm = () => {
      watcher = new Watcher()
      watcher.onclose = () => {
        arm()
        onClose()
      }
    }
    arm()

    return () => watcher.destroy()
  }

  const onKeyDown = (event: KeyboardEvent) => event.key === 'Escape' && onClose()
  document.addEventListener('keydown', onKeyDown)

  return () => document.removeEventListener('keydown', onKeyDown)
}

export interface BottomSheetProps {
  open: boolean
  onClose: () => void
  title?: ReactNode
  description?: ReactNode
  children?: ReactNode
  footer?: ReactNode
  /** Ocupa a tela quase inteira — formulários longos. */
  full?: boolean
  dismissable?: boolean
  /** Confirma antes de fechar se algo foi digitado (formulários). */
  guard?: boolean
  role?: 'dialog' | 'alertdialog'
  bodyClassName?: string
}

/** Folha inferior: a única superfície modal do modo aplicativo. */
export function BottomSheet(props: BottomSheetProps) {
  const [mounted, setMounted] = useState(props.open)
  // Durante a saída o conteúdo congela: quem fecha costuma limpar os dados junto.
  const latest = useRef(props)
  if (props.open) latest.current = props

  if (props.open && !mounted) setMounted(true)
  if (!mounted) return null

  return createPortal(
    <SheetSurface {...latest.current} open={props.open} onClose={props.onClose} onExited={() => setMounted(false)} />,
    document.body,
  )
}

function SheetSurface({
  open,
  onClose,
  onExited,
  title,
  description,
  children,
  footer,
  full,
  dismissable = true,
  guard = false,
  role = 'dialog',
  bodyClassName,
}: BottomSheetProps & { onExited: () => void }) {
  const panelRef = useRef<HTMLDivElement>(null)
  const scrimRef = useRef<HTMLDivElement>(null)
  const drag = useRef<{ startY: number; startTime: number; offset: number } | null>(null)
  const dirty = useRef(false)
  const [confirming, setConfirming] = useState(false)
  const requestClose = () => {
    if (guard && dirty.current) setConfirming(true)
    else onClose()
  }
  const callbacks = useRef({ requestClose, onExited })
  useLayoutEffect(() => {
    callbacks.current = { requestClose, onExited }
  })

  useLayoutEffect(() => {
    const panel = panelRef.current
    const scrim = scrimRef.current
    if (!panel || !scrim) return

    if (open) {
      if (reducedMotion()) return
      panel.animate([{ transform: 'translateY(100%)' }, { transform: 'none' }], { duration: 280, easing: EASE_OUT })
      scrim.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 200 })
      return
    }

    if (reducedMotion()) {
      callbacks.current.onExited()
      return
    }
    const exit = panel.animate([{ transform: panel.style.transform || 'none' }, { transform: 'translateY(100%)' }], {
      duration: 200,
      easing: 'cubic-bezier(0.4, 0, 1, 1)',
      fill: 'forwards',
    })
    scrim.animate([{ opacity: scrim.style.opacity || 1 }, { opacity: 0 }], { duration: 200, fill: 'forwards' })
    exit.onfinish = () => callbacks.current.onExited()

    return () => {
      exit.onfinish = null
      exit.cancel()
      scrim.getAnimations().forEach((animation) => animation.cancel())
      panel.style.transform = ''
      scrim.style.opacity = ''
    }
  }, [open])

  useEffect(() => {
    if (!open) return
    const unlock = lockScroll()
    const previous = document.activeElement as HTMLElement | null
    if (!panelRef.current?.contains(document.activeElement)) panelRef.current?.focus({ preventScroll: true })

    return () => {
      unlock()
      previous?.focus?.({ preventScroll: true })
    }
  }, [open])

  useEffect(() => {
    if (!open) return
    dirty.current = false
    const close = () => dismissable && callbacks.current.requestClose()
    const unwatch = dismissable ? watchClose(close) : undefined
    const unregister = registerSheet(close)

    return () => {
      unwatch?.()
      unregister()
    }
  }, [open, dismissable])

  const onPointerDown = (event: PointerEvent<HTMLElement>) => {
    if (!dismissable || (event.target as HTMLElement).closest('button, a, input, select, textarea')) return
    drag.current = { startY: event.clientY, startTime: event.timeStamp, offset: 0 }
    event.currentTarget.setPointerCapture(event.pointerId)
  }

  const onPointerMove = (event: PointerEvent<HTMLElement>) => {
    if (!drag.current || !panelRef.current || !scrimRef.current) return
    const offset = Math.max(0, event.clientY - drag.current.startY)
    drag.current.offset = offset
    panelRef.current.style.transform = `translateY(${offset}px)`
    scrimRef.current.style.opacity = String(Math.max(0.2, 1 - offset / panelRef.current.offsetHeight))
  }

  const onPointerUp = (event: PointerEvent<HTMLElement>) => {
    const current = drag.current
    drag.current = null
    const panel = panelRef.current
    const scrim = scrimRef.current
    if (!current || !panel || !scrim || current.offset === 0) return

    const velocity = current.offset / Math.max(1, event.timeStamp - current.startTime)
    const dismissed = current.offset > panel.offsetHeight * 0.3 || (velocity > 0.6 && current.offset > 30)
    if (dismissed) requestClose()
    if (dismissed && !(guard && dirty.current)) return
    panel.animate([{ transform: panel.style.transform }, { transform: 'none' }], { duration: 200, easing: EASE_OUT })
    panel.style.transform = ''
    scrim.style.opacity = ''
  }

  return (
    <div className="ws fixed inset-0 z-50 !bg-transparent">
      <div ref={scrimRef} className="absolute inset-0 bg-ws-scrim" onClick={dismissable ? requestClose : undefined} aria-hidden="true" />
      <div
        ref={panelRef}
        role={role}
        aria-modal="true"
        aria-label={typeof title === 'string' ? title : undefined}
        tabIndex={-1}
        onKeyDown={(event) => {
          if (event.key !== 'Tab' || !event.currentTarget.contains(event.target as Node)) return
          const items = [...event.currentTarget.querySelectorAll<HTMLElement>(FOCUSABLE)].filter((item) => item.getClientRects().length > 0)
          const edge = event.shiftKey ? items[0] : items.at(-1)
          if (items.length && document.activeElement !== edge && document.activeElement !== event.currentTarget) return
          event.preventDefault()
          ;(event.shiftKey ? items.at(-1) : items[0])?.focus()
        }}
        onInput={(event) => {
          // Eventos de folhas aninhadas também sobem pela árvore do React.
          if (event.currentTarget.contains(event.target as Node)) dirty.current = true
        }}
        className={cn(
          'absolute inset-x-0 bottom-[var(--keyboard-h,0px)] flex flex-col !rounded-t-[20px] !rounded-b-none bg-ws-panel shadow-ws-pop outline-none focus-visible:!outline-none',
          'max-h-[calc(100dvh-var(--keyboard-h,0px)-env(safe-area-inset-top)-12px)]',
          full && 'h-[calc(100dvh-var(--keyboard-h,0px)-env(safe-area-inset-top)-12px)]',
        )}
      >
        <header
          className="shrink-0 touch-none px-5 pt-2.5 pb-2 select-none"
          onPointerDown={onPointerDown}
          onPointerMove={onPointerMove}
          onPointerUp={onPointerUp}
          onPointerCancel={onPointerUp}
        >
          <span aria-hidden="true" className="mx-auto mb-2 block h-1 w-9 rounded-full bg-ws-line-strong" />
          {title && (
            <div className="flex items-start justify-between gap-3">
              <div className="min-w-0 py-1.5">
                <h2 className="line-clamp-2 text-[18px] leading-snug font-semibold text-ws-ink">{title}</h2>
                {description && <div className="mt-1 text-[14.5px] leading-snug text-ws-ink-2">{description}</div>}
              </div>
              {dismissable && role === 'dialog' && (
                <button
                  type="button"
                  aria-label="Fechar"
                  onClick={requestClose}
                  className="-mr-2 flex size-11 shrink-0 items-center justify-center rounded-full text-ws-ink-2 active:bg-ws-hover"
                >
                  <X className="size-5" />
                </button>
              )}
            </div>
          )}
        </header>
        {children && (
          <div
            className={cn(
              'min-h-0 flex-1 overflow-y-auto overscroll-contain px-5 pt-1.5 pb-5',
              !footer && 'pb-[calc(20px+env(safe-area-inset-bottom))]',
              bodyClassName,
            )}
          >
            {children}
          </div>
        )}
        {footer && (
          <footer className="app-sheet-footer shrink-0 border-t border-ws-line px-5 pt-3 pb-[calc(12px+env(safe-area-inset-bottom))]">{footer}</footer>
        )}
      </div>
      {guard && (
        <DiscardSheet
          open={confirming}
          onKeep={() => setConfirming(false)}
          onDiscard={() => {
            setConfirming(false)
            onClose()
          }}
        />
      )}
    </div>
  )
}
