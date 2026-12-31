import { useCallback, useLayoutEffect, useRef, type RefObject } from 'react'

const DURATION = 220
const EASING = 'cubic-bezier(0.2, 0, 0, 1)'

const onScreen = (rect: DOMRect) => rect.bottom > 0 && rect.top < window.innerHeight && rect.right > 0 && rect.left < window.innerWidth

/**
 * Anima (FLIP) os cards deslocados quando a lista muda: `capture()` fotografa
 * as posições antes do setState e, após o commit, cada card desliza de onde
 * estava até o novo lugar. O alvo é um wrapper interno, para não disputar o
 * `transform` que o dnd-kit aplica no elemento externo.
 */
export function useCardFlip(container: RefObject<HTMLElement | null>, trigger: unknown, skipId: RefObject<string | null>) {
  const before = useRef<Map<string, DOMRect> | null>(null)
  const running = useRef(new Map<string, Animation>())

  const cards = useCallback(
    () => Array.from(container.current?.querySelectorAll<HTMLElement>('[data-card-id]') ?? []),
    [container],
  )

  const capture = useCallback(() => {
    before.current = new Map(cards().map((node) => [node.dataset.cardId!, node.getBoundingClientRect()]))
  }, [cards])

  useLayoutEffect(() => {
    const previous = before.current
    before.current = null
    if (!previous || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return

    const nodes = cards()
    // Encerra as animações em curso antes de medir; o ponto de partida já inclui o deslocamento delas.
    nodes.forEach((node) => running.current.get(node.dataset.cardId!)?.cancel())
    running.current.clear()

    // Mede tudo antes de animar, para não forçar layout a cada card.
    const moves = nodes.map((node) => ({ node, id: node.dataset.cardId!, rect: node.getBoundingClientRect() }))
    for (const { node, id, rect } of moves) {
      const from = previous.get(id)
      if (!from || id === skipId.current) continue
      const dx = from.left - rect.left
      const dy = from.top - rect.top
      if (Math.abs(dx) < 1 && Math.abs(dy) < 1) continue
      // Fora da tela antes e depois: animar só gastaria quadros.
      if (!onScreen(from) && !onScreen(rect)) continue

      // Entre colunas o trajeto seria cortado pelo overflow da coluna: o card surge no destino.
      const start = Math.abs(dx) > rect.width / 2 ? { opacity: 0, transform: 'scale(0.96)' } : { transform: `translate(${dx}px, ${dy}px)` }
      const animation = node.animate([start, { opacity: 1, transform: 'none' }], { duration: DURATION, easing: EASING })
      running.current.set(id, animation)
    }
  }, [trigger, cards, skipId])

  return capture
}
