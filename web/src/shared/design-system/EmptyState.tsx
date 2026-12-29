import type { ReactNode } from 'react'
import { CloudOff, type LucideIcon } from 'lucide-react'
import { useLoadFailure } from '@/shared/pwa/useLoadFailure'
import { cn } from '@/shared/utils/cn'
import { Button } from './Button'

export function EmptyState({
  icon: Icon,
  title,
  description,
  action,
  className,
  ignoreFailure = false,
}: {
  icon: LucideIcon
  title: string
  description?: string
  action?: ReactNode
  className?: string
  /** Mostra o conteúdo mesmo com falha de carregamento na tela (não é uma lista vazia). */
  ignoreFailure?: boolean
}) {
  const failure = useLoadFailure()
  if (failure.hasFailure && !ignoreFailure) {
    return (
      <EmptyState
        ignoreFailure
        icon={CloudOff}
        title="Não foi possível carregar"
        description="Verifique sua conexão e tente de novo."
        action={
          <Button variant="secondary" onClick={failure.retry}>
            Tentar de novo
          </Button>
        }
        className={className}
      />
    )
  }

  return (
    <div className={cn('flex flex-col items-center justify-center px-6 py-16 text-center max-md:py-9', className)}>
      <span className="flex size-12 items-center justify-center rounded-2xl bg-surface-2 text-muted">
        <Icon className="size-6" aria-hidden="true" />
      </span>
      <h3 className="mt-4 font-semibold text-foreground">{title}</h3>
      {description && <p className="mt-1 max-w-sm text-sm text-muted">{description}</p>}
      {action && <div className="mt-5">{action}</div>}
    </div>
  )
}
