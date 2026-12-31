import { Suspense, useEffect, useLayoutEffect, useRef, type ReactNode } from 'react'
import { Link, ScrollRestoration, useLocation, useNavigationType } from 'react-router'
import { Bell, CloudOff, Columns3, FolderKanban, House, ListChecks, Menu, type LucideIcon } from 'lucide-react'
import { BarContent, barButton } from '@/shared/mobile'
import { PullToRefresh } from '@/shared/mobile/PullToRefresh'
import { screenFor } from '@/shared/mobile/screens'
import { useMobileSlots } from '@/shared/mobile/slots.store'
import { Permission } from '@/shared/constants/permissions'
import { usePermissions } from '@/shared/hooks/usePermissions'
import { useSurfaceStore } from '@/shared/stores/surface.store'
import { cn } from '@/shared/utils/cn'
import { PasskeyOffer } from '@/modules/auth/components/PasskeyOffer'
import { WsToaster } from '@/modules/workspace/ui'
import { useUnreadCount } from '@/modules/workspace/hooks/useWorkspace'
import { useOnline } from '@/shared/pwa/useOnline'
import { ScreenSkeleton } from './ScreenSkeleton'

interface Tab {
  to: string
  label: string
  icon: LucideIcon
  show: boolean
}

/** Aba dona da rota: a raiz da pilha de telas a que ela pertence. */
function tabFor(pathname: string): string {
  let path = pathname
  for (let depth = 0; depth < 4; depth += 1) {
    const { parent } = screenFor(path)
    if (!parent) return path.replace(/\/+$/, '')
    path = parent
  }

  return '/w/menu'
}

function TabBar() {
  const { can } = usePermissions()
  const { pathname } = useLocation()
  const active = tabFor(pathname)

  const tabs: Tab[] = [
    { to: '/w', label: 'Início', icon: House, show: true },
    { to: '/w/tasks', label: 'Tarefas', icon: ListChecks, show: can(Permission.TASK_READ) },
    { to: '/w/board', label: 'Quadro', icon: Columns3, show: can(Permission.BOARD_READ) && can(Permission.TASK_READ) },
    { to: '/w/projects', label: 'Projetos', icon: FolderKanban, show: can(Permission.PROJECT_READ) },
    { to: '/w/menu', label: 'Mais', icon: Menu, show: true },
  ]

  return (
    <nav
      aria-label="Principal"
      // Mesma cor do fundo: o Android pinta com ela a faixa de gestos, e o menu encosta na base.
      className="app-tabbar fixed inset-x-0 bottom-0 z-30 flex h-[var(--tabbar-h)] border-t border-ws-line-strong bg-ws-canvas pb-[env(safe-area-inset-bottom)]"
    >
      {tabs
        .filter((tab) => tab.show)
        .map((tab) => {
          const current = tab.to === active

          return (
            <Link
              key={tab.to}
              to={tab.to}
              aria-current={current ? 'page' : undefined}
              onClick={(event) => {
                // Tocar na aba já aberta volta ao topo, como em apps nativos.
                if (pathname !== tab.to) return
                event.preventDefault()
                window.scrollTo({ top: 0, behavior: 'smooth' })
              }}
              className={cn(
                'flex flex-1 flex-col items-center justify-center gap-0.5 text-[13px] font-medium transition-transform active:scale-95',
                current ? 'text-ws-accent' : 'text-ws-ink-2',
              )}
            >
              <span className={cn('relative flex h-8 w-15 items-center justify-center rounded-full transition-colors', current && 'bg-ws-accent-tint')}>
                <tab.icon className="size-6.5" strokeWidth={current ? 2.2 : 1.8} aria-hidden="true" />
              </span>
              {tab.label}
            </Link>
          )
        })}
    </nav>
  )
}

function NotificationsButton() {
  const unread = useUnreadCount().data?.unread ?? 0

  return (
    <Link to="/w/notifications" aria-label={unread > 0 ? `Notificações (${unread} não lidas)` : 'Notificações'} className={cn(barButton, '-mr-2')}>
      <Bell className="size-5.5" aria-hidden="true" />
      {unread > 0 && (
        <span className="absolute top-1 right-1 min-w-4.5 rounded-full bg-ws-danger px-1 text-center text-[11px] leading-4.5 font-semibold text-white tabular-nums max-md:text-[11px]">
          {unread > 99 ? '99+' : unread}
        </span>
      )}
    </Link>
  )
}

/** Entrada da tela: avança pela direita, volta pela esquerda, abas só esmaecem. */
function useScreenTransition() {
  const { pathname } = useLocation()
  const navigation = useNavigationType()
  const ref = useRef<HTMLElement>(null)
  const previous = useRef(pathname)

  useLayoutEffect(() => {
    const from = previous.current
    previous.current = pathname
    if (from === pathname || !ref.current || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return

    const betweenTabs = !screenFor(pathname).parent && !screenFor(from).parent
    // Seções da mesma tela (ex.: abas do projeto) não são uma nova tela.
    const sameScreen = screenFor(from).title === screenFor(pathname).title && !betweenTabs
    const x = betweenTabs || sameScreen ? 0 : navigation === 'POP' ? -28 : 28
    ref.current.animate(
      [
        { opacity: 0, transform: `translateX(${x}px)` },
        { opacity: 1, transform: 'none' },
      ],
      { duration: x ? 240 : 140, easing: 'cubic-bezier(0.2, 0.8, 0.2, 1)' },
    )
  }, [pathname, navigation])

  return ref
}

/** Estrutura do modo aplicativo, comum ao Workspace e à administração. */
export function MobileShell({ children }: { children: ReactNode }) {
  const { pathname } = useLocation()
  const setHeader = useMobileSlots((state) => state.setHeader)
  const setFab = useMobileSlots((state) => state.setFab)
  const setSurface = useSurfaceStore((state) => state.setSurface)
  const main = useScreenTransition()
  const screen = screenFor(pathname)
  const online = useOnline()

  // O shell traz o próprio toaster, também nas telas administrativas.
  useEffect(() => {
    setSurface('workspace')

    return () => setSurface('admin')
  }, [setSurface])

  return (
    <div className="ws app-shell min-h-dvh">
      <ScrollRestoration />
      <header className="fixed inset-x-0 top-0 z-30 h-[var(--appbar-h)] bg-ws-canvas/92 px-4 pt-[env(safe-area-inset-top)] backdrop-blur-md">
        <div className="flex h-14 items-center gap-1">
          <div ref={setHeader} className="app-header-slot flex min-w-0 flex-1 items-center gap-1 empty:hidden" />
          {/* Enquanto a tela carrega, a barra já mostra o título e o voltar. */}
          <div className="app-header-fallback flex min-w-0 flex-1 items-center gap-1">
            <BarContent title={screen.title} back={screen.parent} />
          </div>
          {!screen.parent && <NotificationsButton />}
        </div>
        {!online && (
          <p role="status" className="app-offline -mx-4 flex h-7 items-center justify-center gap-2 bg-ws-ink text-[13px] text-ws-canvas">
            <CloudOff className="size-3.5" aria-hidden="true" />
            Sem conexão
          </p>
        )}
      </header>
      <PullToRefresh />
      <main ref={main} className="app-main">
        <Suspense fallback={<ScreenSkeleton />}>{children}</Suspense>
      </main>
      <div ref={setFab} className="app-fab fixed right-4 bottom-[calc(var(--tabbar-h)+16px)] z-20 empty:hidden" />
      <TabBar />
      <PasskeyOffer />
      <WsToaster />
    </div>
  )
}
