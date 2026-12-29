import { useEffect, useRef, type ComponentProps, type ReactNode } from 'react'
import { watchForm } from '@/shared/mobile/backGuard'
import { MobileHeader } from '@/shared/mobile/MobileHeader'
import type { AppAction } from '@/shared/mobile/types'
import { useIsMobile } from '@/shared/mobile/useIsMobile'
import { cn } from '@/shared/utils/cn'
import { Breadcrumb, type BreadcrumbItem } from './Breadcrumb'
import { Button, ButtonLink } from './Button'

export function Page({ className, ...props }: ComponentProps<'div'>) {
  return <div className={cn('flex flex-col gap-6 pb-12 max-md:gap-3 max-md:pb-0', className)} {...props} />
}

export function PageHeader({
  title,
  description,
  breadcrumb,
  actions,
  primary,
  menu,
  mobileTitle,
}: {
  title: string
  description?: string
  breadcrumb?: BreadcrumbItem[]
  /** Ações do desktop; se omitidas, `primary` vira o botão do cabeçalho. */
  actions?: ReactNode
  /** Ação principal da tela: botão no desktop, FAB no modo aplicativo. */
  primary?: AppAction
  /** Ações secundárias no menu "mais opções" do modo aplicativo. */
  menu?: AppAction[]
  /** Título curto da barra superior; padrão: o da rota. */
  mobileTitle?: string
}) {
  const isMobile = useIsMobile()

  if (isMobile) return <MobileHeader title={mobileTitle} primary={primary} menu={menu} />

  const desktopActions = actions ?? (primary && !primary.hidden && <PrimaryButton action={primary} />)

  return (
    <header className="flex flex-col gap-3">
      {breadcrumb && <Breadcrumb items={breadcrumb} />}
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div className="min-w-0">
          <h1 className="text-xl font-semibold tracking-tight text-foreground">{title}</h1>
          {description && <p className="mt-1 text-sm text-muted">{description}</p>}
        </div>
        {desktopActions && <div className="flex shrink-0 flex-wrap items-center gap-2">{desktopActions}</div>}
      </div>
    </header>
  )
}

function PrimaryButton({ action }: { action: AppAction }) {
  const content = (
    <>
      <action.icon className="size-4" />
      {action.label}
    </>
  )

  return action.to ? <ButtonLink to={action.to}>{content}</ButtonLink> : <Button onClick={action.onSelect}>{content}</Button>
}

/** Rodapé de formulário de página: no modo aplicativo vira barra fixa, só com a ação de envio. */
export function FormActions({ children }: { children: ReactNode }) {
  const isMobile = useIsMobile()
  const ref = useRef<HTMLDivElement>(null)
  useEffect(() => {
    const form = ref.current?.closest('form')

    return form && isMobile ? watchForm(form) : undefined
  }, [isMobile])

  return (
    <div
      ref={ref}
      data-hide-tabbar
      className={cn(
        'flex flex-col-reverse gap-2 sm:flex-row sm:justify-end',
        'max-md:fixed max-md:inset-x-0 max-md:bottom-0 max-md:z-30 max-md:border-t max-md:border-border max-md:bg-background max-md:px-4 max-md:pt-3 max-md:pb-[calc(12px+env(safe-area-inset-bottom))]',
        // "Cancelar" já é o voltar da barra superior.
        'max-md:[&>*:not([type=submit])]:hidden max-md:[&>[type=submit]]:h-12 max-md:[&>[type=submit]]:text-base',
      )}
    >
      {children}
    </div>
  )
}

export function PageContent({ className, ...props }: ComponentProps<'div'>) {
  return <div className={cn('flex flex-col gap-5 max-md:gap-3', className)} {...props} />
}

export function Container({ className, ...props }: ComponentProps<'div'>) {
  return <div className={cn('mx-auto w-full px-6 lg:px-10', className)} {...props} />
}

export function Section({
  title,
  description,
  children,
  className,
}: {
  title?: string
  description?: string
  children: ReactNode
  className?: string
}) {
  return (
    <section className={cn('space-y-4', className)}>
      {(title || description) && (
        <div>
          {title && <h2 className="text-sm font-semibold text-foreground">{title}</h2>}
          {description && <p className="mt-0.5 text-[13px] text-muted">{description}</p>}
        </div>
      )}
      {children}
    </section>
  )
}
