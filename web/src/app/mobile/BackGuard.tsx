import { useEffect } from 'react'
import { useBlocker } from 'react-router'
import { DiscardSheet } from '@/shared/mobile/DiscardSheet'
import { consumeBypass, hasDirtyForm, topSheet } from '@/shared/mobile/backGuard'

/**
 * "Voltar" (botão, gesto ou navegador) fecha a folha aberta em vez de sair da tela
 * e confirma antes de abandonar um formulário preenchido.
 */
export function BackGuard() {
  const blocker = useBlocker(({ historyAction, currentLocation, nextLocation }) => {
    if (consumeBypass()) return false
    if (historyAction === 'POP' && topSheet()) return true

    return hasDirtyForm() && currentLocation.pathname !== nextLocation.pathname
  })
  const closesSheet = blocker.state === 'blocked' && Boolean(topSheet()) && !hasDirtyForm()

  useEffect(() => {
    if (!closesSheet || blocker.state !== 'blocked') return
    const close = topSheet()
    blocker.reset()
    close?.()
  }, [blocker, closesSheet])

  return (
    <DiscardSheet
      open={blocker.state === 'blocked' && !closesSheet}
      onKeep={() => blocker.reset?.()}
      onDiscard={() => blocker.proceed?.()}
    />
  )
}
