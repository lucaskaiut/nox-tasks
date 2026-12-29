import { useEffect, type ReactNode } from 'react'
import { useThemeStore, resolveTheme } from '@/shared/stores/theme.store'

export function ThemeProvider({ children }: { children: ReactNode }) {
  const theme = useThemeStore((state) => state.theme)

  useEffect(() => {
    const root = document.documentElement
    const apply = () => {
      const dark = resolveTheme(theme) === 'dark'
      root.classList.toggle('dark', dark)
      // Barra de status do celular acompanha o fundo do app.
      document.querySelector('meta[name="theme-color"]')?.setAttribute('content', dark ? '#0b0f17' : '#e7e9ec')
    }

    apply()

    if (theme !== 'system') return

    const media = window.matchMedia('(prefers-color-scheme: dark)')
    media.addEventListener('change', apply)

    return () => media.removeEventListener('change', apply)
  }, [theme])

  return children
}
