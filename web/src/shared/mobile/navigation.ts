import { useCallback } from 'react'
import { useNavigate } from 'react-router'
import { allowNextNavigation } from './backGuard'

/** O React Router numera as entradas; 0 = primeira tela da sessão, sem para onde voltar. */
const canGoBack = () => ((window.history.state as { idx?: number } | null)?.idx ?? 0) > 0

/**
 * Sai da tela atual sem deixá-la no histórico; sem histórico, sobe para `fallback`.
 * `guarded`: saída pedida pela pessoa, sujeita à confirmação de descarte.
 */
export function useLeaveScreen({ guarded = false } = {}) {
  const navigate = useNavigate()

  return useCallback(
    (fallback: string) => {
      if (!guarded) allowNextNavigation()
      if (canGoBack()) navigate(-1)
      else navigate(fallback, { replace: true })
    },
    [navigate, guarded],
  )
}
