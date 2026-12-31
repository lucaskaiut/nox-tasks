import assert from 'node:assert/strict'
import { existsSync, readFileSync } from 'node:fs'
import path from 'node:path'
import { describe, it } from 'node:test'
import { fileURLToPath } from 'node:url'
import vm from 'node:vm'
import { screenFor } from '../src/shared/mobile/screens.ts'

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..')
const read = (file) => readFileSync(path.join(root, file), 'utf8')

describe('modo aplicativo', () => {
  it('toda rota autenticada tem título próprio', () => {
    const router = read('src/app/router/index.tsx')
    const absolute = [...router.matchAll(/path: '(\/[^']+)'/g)].map((match) => match[1])
    const workspace = [...router.matchAll(/path: '((?:projects|tasks|board|clients|team|menu|notifications|connections|passkeys)[^'*]*)'/g)].map((match) => `/w/${match[1]}`)
    const skip = ['/auth/login', '/pagamento', '/w', '/', '/assistant/:id?']
    const routes = [...absolute, ...workspace].filter((route) => !skip.includes(route) && !route.startsWith('/auth'))

    assert.ok(routes.length > 25, `poucas rotas encontradas: ${routes.length}`)
    for (const route of routes) {
      const screen = screenFor(route.replace(/:\w+\??/g, '11111111-1111-1111-1111-111111111111'))
      assert.ok(screen?.title, `sem título em screens.ts: ${route}`)
    }
  })

  it('os dois layouts usam a casca de aplicativo', () => {
    assert.match(read('src/app/layouts/AppLayout.tsx'), /MobileShell/)
    assert.match(read('src/modules/workspace/layout/WorkspaceLayout.tsx'), /MobileShell/)
    assert.match(read('index.html'), /viewport-fit=cover/)
  })
})

describe('pwa', () => {
  it('manifesto válido e com ícones existentes', () => {
    const manifest = JSON.parse(read('public/manifest.webmanifest'))
    assert.equal(manifest.display, 'standalone')
    assert.ok(manifest.icons.some((icon) => icon.purpose === 'maskable'))
    for (const icon of manifest.icons) {
      const file = path.join(root, 'public', icon.src)
      assert.ok(existsSync(file), icon.src)
      const png = readFileSync(file)
      assert.equal(`${png.readUInt32BE(16)}x${png.readUInt32BE(20)}`, icon.sizes)
    }
  })

  it('service worker nunca intercepta a API nem outros domínios', () => {
    const listeners = {}
    const source = read('src/shared/pwa/sw.js').replace("'__VERSION__'", "'t'").replace('__FILES__', "['/assets/a.js']")
    const cache = { match: async () => undefined, put: async () => undefined }
    vm.runInNewContext(source, {
      self: { location: { origin: 'https://app.test' }, addEventListener: (name, fn) => (listeners[name] = fn) },
      caches: { open: async () => cache, match: async () => 'cache' },
      fetch: async () => ({ ok: true, clone: () => ({}) }),
      URL, Response, AbortController, setTimeout, clearTimeout,
    })
    const intercepts = (url, init = {}) => {
      let hit = false
      listeners.fetch({ request: { method: 'GET', mode: 'cors', url, ...init }, respondWith: () => (hit = true), waitUntil: () => undefined })
      return hit
    }

    for (const url of ['/api/tasks', '/sanctum/csrf-cookie', '/mcp/workspace', '/storage/a.png']) {
      assert.equal(intercepts(`https://app.test${url}`), false, url)
      assert.equal(intercepts(`https://app.test${url}`, { mode: 'navigate' }), false, url)
    }
    assert.equal(intercepts('https://api.test/api/tasks'), false)
    assert.equal(intercepts('https://app.test/assets/a.js', { method: 'POST' }), false)
    assert.equal(intercepts('https://app.test/assets/a.js'), true)
    assert.equal(intercepts('https://app.test/api-tokens', { mode: 'navigate' }), true)
  })

  it('não guarda HTML no lugar de um arquivo que saiu do ar', async () => {
    const listeners = {}
    const stored = []
    const source = read('src/shared/pwa/sw.js').replace("'__VERSION__'", "'t'").replace('__FILES__', "['/assets/a.js']")
    vm.runInNewContext(source, {
      self: { location: { origin: 'https://app.test' }, addEventListener: (name, fn) => (listeners[name] = fn) },
      caches: { open: async () => ({ match: async () => undefined, put: async (file) => stored.push(file), add: async () => undefined }) },
      fetch: async () => new Response('<!doctype html>', { headers: { 'content-type': 'text/html' } }),
      URL, Request: class {}, Response, AbortController, setTimeout, clearTimeout,
    })
    let install
    listeners.install({ waitUntil: (promise) => (install = promise) })

    await assert.rejects(install, /Indisponível/)
    assert.deepEqual(stored, [])
  })

  it('texto longo não alarga a tela', () => {
    const css = read('src/index.css')
    assert.match(css, /\.app-main \{\s*overflow-wrap: anywhere;\s*overflow-x: clip;/)
    assert.match(css, /:is\(\.app-main, \[aria-modal\]\) \.grid > \* \{\s*min-width: 0;/)
  })
})
