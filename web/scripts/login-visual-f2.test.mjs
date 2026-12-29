import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { describe, it } from 'node:test'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = join(dirname(fileURLToPath(import.meta.url)), '..')
const css = readFileSync(join(root, 'src/index.css'), 'utf8')
const login = readFileSync(join(root, 'src/modules/auth/pages/LoginPage.tsx'), 'utf8')
const layout = readFileSync(join(root, 'src/app/layouts/AuthLayout.tsx'), 'utf8')

describe('Nox Workspace Guide v1 — Fatia 2 auth tokens', () => {
  it('documents --ws-auth-stage as flat night purple stage color', () => {
    assert.match(css, /\.ws\s*\{[^}]*--ws-auth-stage:\s*#22052f;/s)
  })

  it('keeps cold-stone canvas and nox purple accent from Guide v1', () => {
    assert.match(css, /\.ws\s*\{[^}]*--ws-canvas:\s*#e7e9ec;/s)
    assert.match(css, /\.ws\s*\{[^}]*--ws-accent:\s*#820ad1;/s)
  })
})

describe('Fatia 2 — AuthLayout stage contracts', () => {
  it('uses --ws-auth-stage without blur/orb glow', () => {
    assert.match(layout, /var\(--ws-auth-stage\)/)
    assert.doesNotMatch(layout, /blur-3xl/)
    assert.doesNotMatch(layout, /rounded-full bg-\[#c58bf0/)
    assert.doesNotMatch(layout, /bg-\[#22052f\]/)
  })

  it('board preview is sentence case with 3px rail, no ALL-CAPS chrome', () => {
    assert.match(layout, /A fazer/)
    assert.match(layout, /Em andamento/)
    assert.match(layout, /Concluído/)
    assert.match(layout, /w-\[3px\]/)
    assert.doesNotMatch(layout, /uppercase/)
    assert.doesNotMatch(layout, /tracking-wide text-white\/50 uppercase/)
  })

  it('keeps stage brand and theme toggle without recoloring stage via theme classes', () => {
    assert.match(layout, /nox tasks/)
    assert.match(layout, /ThemeSwitch/)
    assert.match(layout, /lg:invisible/)
    assert.match(layout, /hidden[\s\S]*lg:flex/)
    // Stage color comes from the auth token, not .dark overrides on the aside.
    assert.match(layout, /style=\{\{\s*background:\s*'var\(--ws-auth-stage\)'/)
  })
})

describe('Fatia 2 — LoginPage contracts', () => {
  it('drops Acesso eyebrow and keeps invite-only footer', () => {
    assert.doesNotMatch(login, /ws-eyebrow/)
    assert.doesNotMatch(login, /Acesso/)
    assert.match(login, /Entre na sua conta/)
    assert.match(login, /Peça um convite ao administrador/)
    assert.doesNotMatch(login, /Criar conta/)
    assert.doesNotMatch(login, /esqueci|forgot/i)
  })

  it('keeps field vs general error split and accessible password toggle', () => {
    assert.match(login, /role="alert"/)
    assert.match(login, /bg-ws-danger-tint/)
    assert.match(login, /type="email"/)
    assert.match(login, /aria-label=\{showPassword \? 'Ocultar senha' : 'Mostrar senha'\}/)
    assert.match(login, /min-h-10 w-10/)
    assert.match(login, /aria-invalid/)
  })

  it('CTA is full-width h-10; arrow omitted while loading; fields disabled when busy', () => {
    assert.match(login, /h-10 w-full/)
    assert.match(login, /loading=\{busy\}/)
    assert.match(login, /!busy && <ArrowRight/)
    assert.match(login, /disabled=\{busy\}/)
    assert.match(login, /aria-busy=\{busy/)
  })
})
