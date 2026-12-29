import { useState, type ReactNode } from 'react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { isApiError } from '@/shared/api/errors'
import { Toaster } from '@/shared/design-system'
import { useSurfaceStore } from '@/shared/stores/surface.store'
import { PwaNotices } from '@/shared/pwa/PwaNotices'
import { ThemeProvider } from './ThemeProvider'
import { SessionProvider } from './SessionProvider'

function createQueryClient(): QueryClient {
  return new QueryClient({
    defaultOptions: {
      queries: {
        staleTime: 30_000,
        // Sem rede falha e avisa, em vez de ficar suspensa sem explicação.
        networkMode: 'always',
        refetchOnReconnect: true,
        refetchOnWindowFocus: false,
        retry: (failureCount, error) => {
          if (isApiError(error) && error.status > 0 && error.status < 500) return false

          if (!navigator.onLine) return false

          return failureCount < 2
        },
      },
      // Nunca guardar um envio para depois: a pessoa pode já ter desistido dele.
      mutations: { networkMode: 'always' },
    },
  })
}

/** O Workspace renderiza o próprio toaster com sua identidade visual. */
function AdminToaster() {
  const surface = useSurfaceStore((state) => state.surface)

  return surface === 'admin' ? <Toaster /> : null
}

export function AppProviders({ children }: { children: ReactNode }) {
  const [queryClient] = useState(createQueryClient)

  return (
    <QueryClientProvider client={queryClient}>
      <ThemeProvider>
        <SessionProvider>
          {children}
          <AdminToaster />
          <PwaNotices />
        </SessionProvider>
      </ThemeProvider>
    </QueryClientProvider>
  )
}
