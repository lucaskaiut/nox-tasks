import { useEffect, useRef, useState, type ReactNode } from 'react'
import { createPortal } from 'react-dom'
import { X } from 'lucide-react'
import { BottomSheet } from '@/shared/mobile/BottomSheet'
import { useIsMobile } from '@/shared/mobile/useIsMobile'
import { cn } from '@/shared/utils/cn'
import { Button, IconButton } from './Button'

function useEscape(open: boolean, onClose: () => void) {
  useEffect(() => {
    if (!open) return
    const handler = (event: KeyboardEvent) => event.key === 'Escape' && onClose()
    document.addEventListener('keydown', handler)

    return () => document.removeEventListener('keydown', handler)
  }, [open, onClose])
}

/** Portal dentro do escopo `.ws` para herdar os tokens do Workspace. */
function WsPortal({ children }: { children: ReactNode }) {
  return createPortal(<div className="ws">{children}</div>, document.body)
}

/** Painel lateral — usado para formulários e detalhes rápidos. */
export function Sheet({
  open,
  onClose,
  title,
  eyebrow,
  children,
  footer,
  wide,
  guard = true,
}: {
  open: boolean
  onClose: () => void
  title: string
  eyebrow?: string
  children: ReactNode
  footer?: ReactNode
  wide?: boolean
  /** No celular, confirma antes de fechar com algo digitado. */
  guard?: boolean
}) {
  const isMobile = useIsMobile()
  useEscape(open && !isMobile, onClose)

  if (isMobile) {
    return (
      <BottomSheet open={open} onClose={onClose} title={title} full guard={guard} footer={footer && <div className="flex gap-2">{footer}</div>}>
        {children}
      </BottomSheet>
    )
  }

  if (!open) return null

  return (
    <WsPortal>
      <div className="fixed inset-0 z-50 flex justify-end">
        <div className="absolute inset-0 bg-ws-scrim" onClick={onClose} aria-hidden="true" />
        <div
          role="dialog"
          aria-modal="true"
          aria-label={title}
          className={cn(
            'ws-slide-in relative flex h-full w-full flex-col bg-ws-panel shadow-ws-pop md:my-2 md:mr-2 md:h-[calc(100%-1rem)] md:rounded-ws-lg',
            wide ? 'max-w-2xl' : 'max-w-lg',
          )}
        >
          <header className="flex items-start justify-between gap-3 px-5 pt-5 pb-3">
            <div>
              {eyebrow && <p className="ws-eyebrow mb-1">{eyebrow}</p>}
              <h2 className="text-[16px] font-semibold text-ws-ink">{title}</h2>
            </div>
            <IconButton label="Fechar" onClick={onClose}>
              <X className="size-4" />
            </IconButton>
          </header>
          <div className="flex-1 overflow-y-auto px-5 py-5">{children}</div>
          {footer && <footer className="flex justify-end gap-2 bg-ws-sunken px-5 py-3 md:rounded-b-ws-lg">{footer}</footer>}
        </div>
      </div>
    </WsPortal>
  )
}

export function Confirm({
  open,
  title,
  description,
  confirmLabel = 'Confirmar',
  destructive,
  loading,
  onConfirm,
  onClose,
  children,
}: {
  open: boolean
  title: string
  description?: string
  confirmLabel?: string
  destructive?: boolean
  loading?: boolean
  onConfirm: () => void
  onClose: () => void
  children?: ReactNode
}) {
  const isMobile = useIsMobile()
  useEscape(open && !isMobile, onClose)

  if (isMobile) {
    return (
      <BottomSheet
        open={open}
        onClose={onClose}
        role="alertdialog"
        title={title}
        description={description}
        footer={
          <div className="flex gap-2">
            <Button onClick={onClose}>Cancelar</Button>
            <Button
              variant="primary"
              loading={loading}
              onClick={onConfirm}
              className={cn(destructive && 'bg-ws-danger text-white hover:bg-ws-danger')}
            >
              {confirmLabel}
            </Button>
          </div>
        }
      >
        {children}
      </BottomSheet>
    )
  }

  if (!open) return null

  return (
    <WsPortal>
      <div className="fixed inset-0 z-50 flex items-center justify-center p-4">
        <div className="absolute inset-0 bg-ws-scrim" onClick={onClose} aria-hidden="true" />
        <div role="alertdialog" aria-modal="true" aria-label={title} className="ws-rise relative w-full max-w-md overflow-hidden rounded-ws-lg bg-ws-panel shadow-ws-pop">
          <div className="px-5 pt-5 pb-4">
            <h2 className="text-[15px] font-semibold text-ws-ink">{title}</h2>
            {description && <p className="mt-1.5 text-[13px] text-ws-ink-2">{description}</p>}
            {children && <div className="mt-4">{children}</div>}
          </div>
          <div className="flex justify-end gap-2 bg-ws-sunken px-5 py-3">
            <button type="button" onClick={onClose} className="h-8 rounded-ws-sm px-3 text-[13px] text-ws-ink-2 hover:bg-ws-hover">
              Cancelar
            </button>
            <button
              type="button"
              disabled={loading}
              onClick={onConfirm}
              className={cn(
                'h-8 rounded-ws-sm px-3 text-[13px] font-medium shadow-ws-sm disabled:opacity-50',
                destructive ? 'bg-ws-danger text-white hover:opacity-90' : 'bg-ws-accent text-ws-accent-ink hover:bg-ws-accent-hover',
              )}
            >
              {confirmLabel}
            </button>
          </div>
        </div>
      </div>
    </WsPortal>
  )
}

/** Menu suspenso simples (clique fora / Esc fecham). */
export function Menu({
  trigger,
  children,
  align = 'end',
  className,
  title,
}: {
  /** Título da folha no modo aplicativo. */
  title?: string
  trigger: (props: { open: boolean; toggle: () => void }) => ReactNode
  children: (close: () => void) => ReactNode
  align?: 'start' | 'end'
  className?: string
}) {
  const [open, setOpen] = useState(false)
  const ref = useRef<HTMLDivElement>(null)
  const isMobile = useIsMobile()

  useEscape(open && !isMobile, () => setOpen(false))

  useEffect(() => {
    if (!open || isMobile) return
    const handler = (event: MouseEvent) => {
      if (!ref.current?.contains(event.target as Node)) setOpen(false)
    }
    document.addEventListener('mousedown', handler)

    return () => document.removeEventListener('mousedown', handler)
  }, [open, isMobile])

  return (
    <div ref={ref} className="relative">
      {trigger({ open, toggle: () => setOpen((value) => !value) })}
      {isMobile && (
        <BottomSheet open={open} onClose={() => setOpen(false)} title={title}>
          {children(() => setOpen(false))}
        </BottomSheet>
      )}
      {open && !isMobile && (
        <div
          role="menu"
          className={cn(
            'ws-rise absolute top-full z-40 mt-1.5 min-w-48 rounded-ws bg-ws-panel p-1 shadow-ws-pop',
            align === 'end' ? 'right-0' : 'left-0',
            className,
          )}
        >
          {children(() => setOpen(false))}
        </div>
      )}
    </div>
  )
}

export function MenuItem({
  onSelect,
  children,
  danger,
  icon,
}: {
  onSelect: () => void
  children: ReactNode
  danger?: boolean
  icon?: ReactNode
}) {
  return (
    <button
      type="button"
      role="menuitem"
      onClick={onSelect}
      className={cn(
        'flex w-full items-center gap-2 rounded-ws-sm px-2.5 py-1.5 text-left text-[13px] hover:bg-ws-hover max-md:min-h-13 max-md:gap-4 max-md:text-[16px]',
        danger ? 'text-ws-danger' : 'text-ws-ink',
      )}
    >
      {icon}
      {children}
    </button>
  )
}
