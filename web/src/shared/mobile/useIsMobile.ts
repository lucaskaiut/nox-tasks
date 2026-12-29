import { useSyncExternalStore } from 'react'

/**
 * Tela estreita ou celular deitado (mesma condição das variantes `md`/`max-md` em index.css).
 * O tamanho é o do aparelho, não o da janela: abrir o teclado encolhe a janela e trocaria o layout.
 * O iOS sempre informa as medidas em pé; por isso largura e altura.
 */
const media = window.matchMedia(
  '(max-width: 767.98px), (pointer: coarse) and (max-device-height: 500px), (pointer: coarse) and (max-device-width: 500px)',
)

function subscribe(onChange: () => void) {
  media.addEventListener('change', onChange)

  return () => media.removeEventListener('change', onChange)
}

export function useIsMobile(): boolean {
  return useSyncExternalStore(subscribe, () => media.matches)
}
