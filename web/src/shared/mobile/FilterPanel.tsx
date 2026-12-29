import { cloneElement, isValidElement, useId, useState, type ReactElement, type ReactNode } from 'react'
import { Search, SlidersHorizontal, X } from 'lucide-react'
import { cn } from '@/shared/utils/cn'
import { BottomSheet } from './BottomSheet'
import { useIsMobile } from './useIsMobile'

/**
 * Filtros de listagem. No desktop renderiza os controles como estão; no modo
 * aplicativo, busca em destaque e o restante em uma folha inferior.
 */
export function FilterPanel({
  search,
  active = 0,
  onClear,
  label = 'Filtros',
  children,
  desktop,
}: {
  search?: { value: string; onChange: (value: string) => void; placeholder: string }
  /** Quantos filtros (fora a busca) estão aplicados. */
  active?: number
  onClear?: () => void
  /** Texto do botão quando não há busca (ex.: o período escolhido). */
  label?: string
  /** Controles empilhados na folha; cada filho direto ocupa uma linha. */
  children?: ReactNode
  /** Barra de filtros do desktop. */
  desktop: ReactNode
}) {
  const isMobile = useIsMobile()
  const [open, setOpen] = useState(false)

  if (!isMobile) return desktop

  return (
    <div className="app-filter mb-3 flex items-center gap-2">
      {search && (
        <div className="relative min-w-0 flex-1">
          <Search className="pointer-events-none absolute top-1/2 left-3.5 size-4.5 -translate-y-1/2 text-ws-ink-3" aria-hidden="true" />
          <input
            type="search"
            enterKeyHint="search"
            value={search.value}
            onChange={(event) => search.onChange(event.target.value)}
            onKeyDown={(event) => event.key === 'Enter' && event.currentTarget.blur()}
            placeholder={search.placeholder}
            aria-label={search.placeholder}
            className="h-11 w-full rounded-full bg-ws-panel pr-11 pl-10.5 text-ws-ink shadow-ws-xs outline-none placeholder:text-ws-ink-3"
          />
          {search.value && (
            <button
              type="button"
              aria-label="Limpar busca"
              onClick={() => search.onChange('')}
              className="absolute top-0 right-0 flex size-11 items-center justify-center text-ws-ink-3"
            >
              <X className="size-4.5" />
            </button>
          )}
        </div>
      )}
      {children && (
        <button
          type="button"
          onClick={() => setOpen(true)}
          aria-label={active ? `Filtros (${active} ativos)` : 'Filtros'}
          className={cn(
            'relative flex h-11 shrink-0 items-center justify-center gap-2 rounded-full bg-ws-panel text-[15px] text-ws-ink-2 shadow-ws-xs active:bg-ws-hover',
            search ? 'w-11' : 'px-4',
          )}
        >
          <SlidersHorizontal className="size-4.5" aria-hidden="true" />
          {!search && label}
          {active > 0 && (
            <span className={cn('flex size-5 items-center justify-center rounded-full bg-ws-accent text-[11px] font-semibold text-ws-accent-ink', search && 'absolute -top-1 -right-1')}>
              {active}
            </span>
          )}
        </button>
      )}
      <BottomSheet
        open={open}
        onClose={() => setOpen(false)}
        title="Filtros"
        footer={
          <div className="flex gap-2">
            {onClear && active > 0 && (
              <button type="button" onClick={onClear} className="h-12 flex-1 rounded-ws-lg bg-ws-hover text-[16px] font-medium text-ws-ink">
                Limpar
              </button>
            )}
            <button type="button" onClick={() => setOpen(false)} className="h-12 flex-1 rounded-ws-lg bg-ws-accent text-[16px] font-medium text-ws-accent-ink">
              Ver resultados
            </button>
          </div>
        }
      >
        <div className="flex flex-col gap-4">{children}</div>
      </BottomSheet>
    </div>
  )
}

/** Linha rotulada dentro da folha de filtros. */
export function FilterRow({ label, children }: { label: string; children: ReactNode }) {
  const id = useId()
  const control = isValidElement(children) && typeof children.type !== 'string' ? (children as ReactElement<{ id?: string }>) : null

  return (
    <div className="flex flex-col gap-1.5">
      <label htmlFor={control ? id : undefined} className="text-[14px] font-medium text-ws-ink-2">
        {label}
      </label>
      {control ? cloneElement(control, { id }) : children}
    </div>
  )
}
