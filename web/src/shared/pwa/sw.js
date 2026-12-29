/*
 * Service worker do Nox Tasks. Processado no build (ver `pwa()` em vite.config.ts),
 * que injeta a versão e a lista de arquivos com hash.
 *
 * Guarda somente a casca do app (HTML, JS, CSS, ícones e fontes). Respostas da API
 * nunca são armazenadas: são dados de clientes e dependem da sessão e da empresa.
 */
const VERSION = '__VERSION__'
const FILES = __FILES__

const SHELL = `nox-shell-${VERSION}`
const ASSETS = 'nox-assets'
const FONTS = 'nox-fonts'
const FONT_HOSTS = ['fonts.googleapis.com', 'fonts.gstatic.com']

self.addEventListener('install', (event) => {
  event.waitUntil(
    (async () => {
      const assets = await caches.open(ASSETS)
      // Nome com hash = conteúdo imutável: só baixa o que mudou desde a última versão.
      await Promise.all(
        FILES.map(async (file) => {
          if (await assets.match(file, { ignoreVary: true })) return
          const response = await fetch(file)
          // Arquivo que já saiu do ar volta como index.html (200): cancela e tenta na próxima visita.
          if (!response.ok || response.headers.get('content-type')?.includes('text/html')) throw new Error(`Indisponível: ${file}`)
          await assets.put(file, response)
        }),
      )
      const shell = await caches.open(SHELL)
      await shell.add(new Request('/', { cache: 'reload' }))
    })(),
  )
})

self.addEventListener('activate', (event) => {
  event.waitUntil(
    (async () => {
      for (const name of await caches.keys()) {
        if (name.startsWith('nox-shell-') && name !== SHELL) await caches.delete(name)
      }
      const assets = await caches.open(ASSETS)
      const current = new Set(FILES)
      for (const request of await assets.keys()) {
        if (!current.has(new URL(request.url).pathname)) await assets.delete(request)
      }
      await self.clients.claim()
    })(),
  )
})

// A troca de versão é decidida pela pessoa ("Atualizar"), para não perder o que está digitando.
self.addEventListener('message', (event) => {
  if (event.data === 'SKIP_WAITING') self.skipWaiting()
})

async function navigation(request) {
  const controller = new AbortController()
  const timer = setTimeout(() => controller.abort(), 5000)
  try {
    return await fetch(request, { signal: controller.signal })
  } catch {
    return (await caches.match('/', { cacheName: SHELL, ignoreVary: true })) ?? Response.error()
  } finally {
    clearTimeout(timer)
  }
}

async function font(event) {
  const cache = await caches.open(FONTS)
  const cached = await cache.match(event.request)
  const refresh = fetch(event.request).then((response) => {
    if (response.ok || response.type === 'opaque') void cache.put(event.request, response.clone())
    return response
  })
  if (!cached) return refresh
  event.waitUntil(refresh.catch(() => undefined))

  return cached
}

self.addEventListener('fetch', (event) => {
  const { request } = event
  if (request.method !== 'GET') return
  const url = new URL(request.url)

  if (FONT_HOSTS.includes(url.hostname)) {
    event.respondWith(font(event))
    return
  }

  if (url.origin !== self.location.origin || /^\/(api|sanctum|mcp|storage)(\/|$)/.test(url.pathname)) return

  if (request.mode === 'navigate') {
    event.respondWith(navigation(request))
    return
  }

  if (FILES.includes(url.pathname)) {
    event.respondWith(caches.match(request, { cacheName: ASSETS, ignoreVary: true }).then((cached) => cached ?? fetch(request)))
  }
})
