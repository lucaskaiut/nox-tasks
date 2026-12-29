import { NavLink } from 'react-router'
import { useIsMobile } from '@/shared/mobile/useIsMobile'
import { cn } from '@/shared/utils/cn'

export function TabLinks({ tabs }: { tabs: Array<{ to: string; label: string; end?: boolean; count?: number }> }) {
  const isMobile = useIsMobile()

  return (
    <nav className="ws-scroll-x inline-flex max-w-full gap-1 overflow-x-auto rounded-ws bg-ws-hover p-1 max-md:-mx-4 max-md:flex max-md:max-w-[100vw] max-md:gap-0 max-md:rounded-none max-md:border-b max-md:border-ws-line max-md:bg-ws-canvas max-md:p-0" aria-label="Seções">
      {tabs.map((tab) => (
        <NavLink
          key={tab.to}
          to={tab.to}
          end={tab.end}
          // No celular as abas são seções da mesma tela: não empilham no voltar.
          replace={isMobile}
          className={({ isActive }) =>
            cn(
              'flex h-8 shrink-0 items-center whitespace-nowrap gap-1.5 rounded-ws-sm px-3 text-[13px] transition-colors max-md:h-11.5 max-md:flex-1 max-md:justify-center max-md:rounded-none max-md:border-b-2 max-md:border-transparent max-md:text-[15px]',
              isActive
                ? 'bg-ws-panel font-medium text-ws-ink shadow-ws-xs max-md:border-ws-accent max-md:bg-transparent max-md:text-ws-accent max-md:shadow-none'
                : 'text-ws-ink-2 hover:text-ws-ink',
            )
          }
        >
          {tab.label}
          {tab.count !== undefined && <span className="tabular-nums text-[11px] text-ws-ink-3 max-md:text-[13px]">{tab.count}</span>}
        </NavLink>
      ))}
    </nav>
  )
}
