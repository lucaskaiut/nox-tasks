import { create } from 'zustand'

interface InstallPromptEvent extends Event {
  prompt: () => Promise<void>
  userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>
}

interface PwaState {
  /** Nova versão baixada, aguardando a pessoa atualizar. */
  waiting: ServiceWorker | null
  installPrompt: InstallPromptEvent | null
  installed: boolean
}

const isStandalone = () =>
  window.matchMedia('(display-mode: standalone)').matches || (navigator as Navigator & { standalone?: boolean }).standalone === true

export const usePwaStore = create<PwaState>()(() => ({ waiting: null, installPrompt: null, installed: isStandalone() }))

/** iPhone/iPad: não há evento de instalação; o caminho é o menu Compartilhar. */
export const isIos = () => /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1)

export async function promptInstall() {
  const event = usePwaStore.getState().installPrompt
  if (!event) return
  await event.prompt()
  await event.userChoice
  // O evento só pode ser usado uma vez.
  usePwaStore.setState({ installPrompt: null })
}

export function applyUpdate() {
  const { waiting } = usePwaStore.getState()
  if (!waiting) return
  const reload = () => window.location.reload()
  // Outra aba já ativou esta versão: basta recarregar.
  if (waiting.state !== 'installed') {
    reload()
    return
  }
  // Só a aba que pediu recarrega; as demais seguem com o que está na tela.
  navigator.serviceWorker.addEventListener('controllerchange', reload, { once: true })
  window.setTimeout(reload, 4000)
  waiting.postMessage('SKIP_WAITING')
}

export function setupPwa() {
  window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault()
    usePwaStore.setState({ installPrompt: event as InstallPromptEvent })
  })
  window.addEventListener('appinstalled', () => usePwaStore.setState({ installed: true, installPrompt: null }))

  // Tela cujo código saiu do ar após um deploy: recarrega uma vez para pegar a versão atual.
  window.addEventListener('vite:preloadError', (event) => {
    const key = 'nox-reloaded-at'
    if (!navigator.onLine || Date.now() - Number(sessionStorage.getItem(key) ?? 0) < 30_000) return
    event.preventDefault()
    sessionStorage.setItem(key, String(Date.now()))
    window.location.reload()
  })

  if (!import.meta.env.PROD || !('serviceWorker' in navigator)) return

  window.addEventListener('load', async () => {
    try {
      const registration = await navigator.serviceWorker.register('/sw.js', { updateViaCache: 'none' })
      const announce = (worker: ServiceWorker | null) => {
        // Sem controlador é a primeira instalação, não uma atualização.
        if (worker?.state === 'installed' && navigator.serviceWorker.controller) usePwaStore.setState({ waiting: worker })
      }
      announce(registration.waiting)
      registration.addEventListener('updatefound', () => {
        const worker = registration.installing
        worker?.addEventListener('statechange', () => announce(worker))
      })
      // App instalado fica dias aberto: confere ao voltar para a frente.
      let checkedAt = Date.now()
      document.addEventListener('visibilitychange', () => {
        if (document.visibilityState !== 'visible' || Date.now() - checkedAt < 10 * 60_000) return
        checkedAt = Date.now()
        void registration.update().catch(() => undefined)
      })
    } catch {
      // Sem service worker o app segue funcionando normalmente pela rede.
    }
  })
}
