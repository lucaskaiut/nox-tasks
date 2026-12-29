import { createHash } from 'node:crypto'
import { readFileSync } from 'node:fs'
import { defineConfig, type Plugin } from 'vite'
import react from '@vitejs/plugin-react'
import tailwindcss from '@tailwindcss/vite'
import path from 'node:path'

const apiTarget = process.env.VITE_API_PROXY_TARGET ?? 'http://nginx:80'

/** Emite `/sw.js` com a lista de arquivos do build; cada deploy gera um service worker novo. */
function pwa(): Plugin {
  return {
    name: 'nox-pwa',
    apply: 'build',
    generateBundle: {
      order: 'post',
      handler(_options, bundle) {
        const files = Object.keys(bundle)
          .filter((file) => /^assets\/.+\.(js|css|woff2?)$/.test(file))
          .sort()
          .map((file) => `/${file}`)
        const template = readFileSync(path.resolve(__dirname, 'src/shared/pwa/sw.js'), 'utf8')
        const version = createHash('sha256').update(template).update(files.join()).digest('hex').slice(0, 12)
        this.emitFile({
          type: 'asset',
          fileName: 'sw.js',
          source: template.replace("'__VERSION__'", JSON.stringify(version)).replace('__FILES__', JSON.stringify(files)),
        })
      },
    },
  }
}

// https://vite.dev/config/
export default defineConfig({
  plugins: [react(), tailwindcss(), pwa()],
  resolve: {
    alias: {
      '@': path.resolve(__dirname, 'src'),
    },
  },
  server: {
    proxy: {
      // Com barra: `/api-tokens` é rota do app.
      '^/api/': { target: apiTarget, changeOrigin: false },
      '/sanctum': { target: apiTarget, changeOrigin: false },
      '/mcp': { target: apiTarget, changeOrigin: false },
    },
  },
})
