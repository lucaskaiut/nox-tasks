import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { describe, it } from 'node:test'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = join(dirname(fileURLToPath(import.meta.url)), '..')
const css = readFileSync(join(root, 'src/index.css'), 'utf8')

describe('app border token', () => {
  it('defines soft --app-border and --color-border for light and dark', () => {
    assert.match(css, /:root\s*\{[^}]*--app-border:\s*#e4e7eb;/s)
    assert.match(css, /\.dark\s*\{[^}]*--app-border:\s*#2b2d33;/s)
    assert.match(css, /--color-border:\s*var\(--app-border\);/)
  })

  it('painel and crm pages use soft surface-3 borders instead of undefined border-border', () => {
    const files = [
      'src/modules/owner-panel/pages/OwnerPanelPage.tsx',
      'src/modules/crm/pages/CrmFunnelPage.tsx',
      'src/modules/crm/pages/CrmLeadDetailPage.tsx',
      'src/modules/crm/components/LeadFormModal.tsx',
    ]
    for (const rel of files) {
      const src = readFileSync(join(root, rel), 'utf8')
      assert.equal(
        (src.match(/\bborder-border\b|\bdivide-border\b/g) || []).length,
        0,
        `${rel} still references undefined border-border token`,
      )
      assert.ok(
        /\bborder-surface-3\b|\bdivide-surface-3\b/.test(src),
        `${rel} should use surface-3 soft borders`,
      )
    }
  })
})
