import { useEffect, useRef } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { RefreshCw } from 'lucide-react'

const TRIGGER = 64

/** Só inicia no topo da página e fora de áreas com rolagem própria (colunas, listas em folha). */
function canPull(target: EventTarget | null): boolean {
  if (window.scrollY > 0 || document.documentElement.classList.contains('sheet-open')) return false
  for (let node = target as HTMLElement | null; node && node !== document.body; node = node.parentElement) {
    if (node.dataset.noPull !== undefined || node instanceof HTMLTextAreaElement) return false
    if (node.scrollTop > 0) return false
  }

  return true
}

/** Puxar para atualizar: recarrega as consultas visíveis na tela. */
export function PullToRefresh() {
  const queryClient = useQueryClient()
  const indicator = useRef<HTMLDivElement>(null)

  useEffect(() => {
    let start: { x: number; y: number } | null = null
    let pulling = false
    let distance = 0
    let refreshing = false

    const render = (offset: number, animate = false) => {
      const node = indicator.current
      if (!node) return
      node.style.transition = animate ? 'transform 200ms, opacity 200ms' : 'none'
      node.style.transform = `translate(-50%, ${offset - 48}px)`
      node.style.opacity = String(Math.min(1, offset / TRIGGER))
      const icon = node.firstElementChild as HTMLElement
      icon.style.transform = refreshing ? '' : `rotate(${offset * 3}deg)`
      icon.classList.toggle('animate-spin', refreshing)
    }

    const onStart = (event: TouchEvent) => {
      if (refreshing || event.touches.length !== 1 || !canPull(event.target)) return
      start = { x: event.touches[0].clientX, y: event.touches[0].clientY }
      pulling = false
      distance = 0
    }

    const onMove = (event: TouchEvent) => {
      if (!start) return
      const dx = event.touches[0].clientX - start.x
      const dy = event.touches[0].clientY - start.y
      if (!pulling) {
        if (Math.abs(dx) > 10 || dy < -4) {
          start = null
          return
        }
        if (dy < 12) return
        pulling = true
      }
      distance = Math.min(96, (dy - 12) * 0.5)
      render(Math.max(0, distance))
    }

    const onEnd = async () => {
      if (!start || !pulling) {
        start = null
        return
      }
      start = null
      if (distance < TRIGGER) {
        render(0, true)
        return
      }
      refreshing = true
      navigator.vibrate?.(8)
      render(TRIGGER, true)
      await Promise.all([queryClient.refetchQueries({ type: 'active' }), new Promise((resolve) => window.setTimeout(resolve, 500))])
      refreshing = false
      render(0, true)
    }

    document.addEventListener('touchstart', onStart, { passive: true })
    document.addEventListener('touchmove', onMove, { passive: true })
    document.addEventListener('touchend', onEnd)
    document.addEventListener('touchcancel', onEnd)

    return () => {
      document.removeEventListener('touchstart', onStart)
      document.removeEventListener('touchmove', onMove)
      document.removeEventListener('touchend', onEnd)
      document.removeEventListener('touchcancel', onEnd)
    }
  }, [queryClient])

  return (
    <div
      ref={indicator}
      aria-hidden="true"
      className="pointer-events-none fixed top-[var(--appbar-h)] left-1/2 z-20 flex size-10 items-center justify-center rounded-full bg-ws-panel text-ws-accent opacity-0 shadow-ws"
      style={{ transform: 'translate(-50%, -48px)' }}
    >
      <RefreshCw className="size-5" />
    </div>
  )
}
