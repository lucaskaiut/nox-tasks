import type { LucideIcon } from 'lucide-react'

/** Ação de tela ou de linha, apresentada conforme a plataforma (botão, FAB ou action sheet). */
export interface AppAction {
  label: string
  icon: LucideIcon
  onSelect?: () => void
  to?: string
  danger?: boolean
  /** Sem permissão ou não aplicável. */
  hidden?: boolean
  disabled?: boolean
}

export const visibleActions = (actions: AppAction[] = []) => actions.filter((action) => !action.hidden)
