import { useEffect, useLayoutEffect, useRef, useState, type RefObject } from 'react'
import { Check } from 'lucide-react'
import { cn } from '@/shared/utils/cn'
import { useScreenState } from './useScreenState'
import { BottomSheet } from './BottomSheet'

export interface LaneInfo {
  id: string
  label: string
  color: string
  count?: number
}

/** Abas das colunas de um quadro, sincronizadas com a coluna visível no scroller horizontal. */
export function LaneTabs({
  lanes,
  scroller,
  className,
  ...props
}: {
  lanes: LaneInfo[]
  scroller: RefObject<HTMLElement | null>
  className?: string
  'aria-label': string
}) {
  const [active, setActive] = useScreenState(`lane:${props['aria-label']}`, 0)
  const initial = useRef(active)
  const nav = useRef<HTMLElement>(null)

  useEffect(() => {
    const element = scroller.current
    if (!element) return
    const update = () => {
      const lane = element.firstElementChild as HTMLElement | null
      if (!lane) return
      const step = lane.offsetWidth + (parseFloat(getComputedStyle(element).columnGap) || 0)
      const atEnd = element.scrollLeft + element.clientWidth >= element.scrollWidth - 4
      const last = element.childElementCount - 1
      setActive(atEnd && element.scrollLeft > 0 ? last : Math.min(last, Math.round(element.scrollLeft / step)))
    }
    const saved = element.children[initial.current] as HTMLElement | undefined
    if (initial.current > 0 && saved) element.scrollLeft = saved.offsetLeft - 16
    initial.current = 0
    update()
    element.addEventListener('scroll', update, { passive: true })

    return () => element.removeEventListener('scroll', update)
  }, [scroller, lanes.length, setActive])

  useEffect(() => {
    const chip = nav.current?.children[active] as HTMLElement | undefined
    if (chip && nav.current) nav.current.scrollTo({ left: chip.offsetLeft - (nav.current.clientWidth - chip.offsetWidth) / 2, behavior: 'smooth' })
  }, [active])

  return (
    <nav ref={nav} {...props} className={cn('app-scroll-x relative -mx-4 mb-2 flex shrink-0 gap-2 overflow-x-auto px-4 py-1', className)}>
      {lanes.map((lane, index) => (
        <button
          key={lane.id}
          type="button"
          aria-current={index === active || undefined}
          onClick={() => {
            const element = scroller.current
            const target = element?.children[index] as HTMLElement | undefined
            if (element && target) element.scrollTo({ left: target.offsetLeft - 16, behavior: 'smooth' })
          }}
          className={cn(
            'inline-flex h-10 shrink-0 items-center gap-2 rounded-full px-3.5 text-[14.5px] transition-colors',
            index === active ? 'bg-ws-ink font-medium text-ws-canvas' : 'bg-ws-panel text-ws-ink-2 shadow-ws-xs',
          )}
        >
          <span className="size-2 shrink-0 rounded-full" style={{ background: lane.color }} aria-hidden="true" />
          <span className="max-w-[10rem] truncate">{lane.label}</span>
          {lane.count !== undefined && <span className="text-[13px] tabular-nums opacity-70">{lane.count}</span>}
        </button>
      ))}
    </nav>
  )
}

/** Altura que sobra da posição do elemento até a barra de abas, para quadros de tela cheia. */
export function useFillHeight(ref: RefObject<HTMLElement | null>, enabled: boolean): string | undefined {
  const [top, setTop] = useState<number | null>(null)

  useLayoutEffect(() => {
    const element = ref.current
    if (!enabled || !element) return
    const measure = () => setTop(Math.round(element.getBoundingClientRect().top + window.scrollY))
    measure()
    const observer = new ResizeObserver(measure)
    // Muda quando algo acima cresce (filtros, aviso) — o pai muda junto.
    if (element.parentElement) observer.observe(element.parentElement)
    window.addEventListener('resize', measure)

    return () => {
      observer.disconnect()
      window.removeEventListener('resize', measure)
    }
  }, [ref, enabled])

  return enabled && top !== null ? `max(min(320px, calc(100dvh - var(--appbar-h) - var(--tabbar-h) - 8px)), calc(100dvh - ${top}px - var(--tabbar-h)))` : undefined
}

/** Alternativa ao arrastar: escolher a coluna de destino em uma folha. */
export function MoveSheet({
  open,
  onClose,
  itemName,
  lanes,
  currentId,
  onMove,
}: {
  open: boolean
  onClose: () => void
  itemName?: string
  lanes: LaneInfo[]
  currentId?: string
  onMove: (laneId: string) => void
}) {
  return (
    <BottomSheet open={open} onClose={onClose} title="Mover para" description={itemName} bodyClassName="px-2">
      <div role="menu">
        {lanes.map((lane) => {
          const current = lane.id === currentId

          return (
            <button
              key={lane.id}
              type="button"
              role="menuitemradio"
              aria-checked={current}
              onClick={() => {
                onClose()
                if (!current) onMove(lane.id)
              }}
              className="flex min-h-13 w-full items-center gap-4 rounded-ws-lg px-3 text-left text-[16px] text-ws-ink active:bg-ws-hover"
            >
              <span className="size-3 shrink-0 rounded-full" style={{ background: lane.color }} aria-hidden="true" />
              <span className={cn('min-w-0 flex-1 truncate', current && 'font-semibold')}>{lane.label}</span>
              {current && <Check className="size-5 text-ws-accent" aria-hidden="true" />}
            </button>
          )
        })}
      </div>
    </BottomSheet>
  )
}
