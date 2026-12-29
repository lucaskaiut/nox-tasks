/**
 * Publica a altura do teclado virtual em `--keyboard-h` e marca `keyboard-open`
 * no <html>. No iOS o teclado sobrepõe a página sem redimensioná-la, então
 * elementos fixos no rodapé precisam se deslocar manualmente.
 */
export function trackKeyboard() {
  const viewport = window.visualViewport
  if (!viewport) return

  const root = document.documentElement
  const isTyping = () => {
    const active = document.activeElement
    return (
      active instanceof HTMLTextAreaElement ||
      (active instanceof HTMLInputElement && !['checkbox', 'radio', 'button', 'color', 'file', 'range'].includes(active.type)) ||
      (active instanceof HTMLElement && active.isContentEditable)
    )
  }
  let fullHeight = viewport.height

  const update = () => {
    // Com pinça de zoom o viewport visual encolhe sem haver teclado.
    if (viewport.scale > 1.01) return
    const typing = isTyping()
    if (!typing) fullHeight = viewport.height
    const overlay = Math.max(0, window.innerHeight - viewport.height - viewport.offsetTop)
    root.style.setProperty('--keyboard-h', typing && overlay > 80 ? `${overlay}px` : '0px')
    root.classList.toggle('keyboard-open', typing && fullHeight - viewport.height > 120)
  }

  viewport.addEventListener('resize', update)
  viewport.addEventListener('scroll', update)
  document.addEventListener('focusout', () => window.setTimeout(update, 60))
}
