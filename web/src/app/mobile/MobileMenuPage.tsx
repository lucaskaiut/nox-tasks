import { useState } from 'react'
import { Link, Navigate } from 'react-router'
import { ChevronRight, LogOut, Moon, Sun, SunMoon } from 'lucide-react'
import { useMobileMenu } from '@/app/navigation/useAppNavigation'
import { TenantSelector } from '@/modules/auth/components/TenantSelector'
import { useLogout } from '@/modules/auth/hooks/useAuth'
import { useUnreadCount } from '@/modules/workspace/hooks/useWorkspace'
import { Confirm, Initials, Segmented } from '@/modules/workspace/ui'
import { MobileHeader, useIsMobile } from '@/shared/mobile'
import { InstallRow } from '@/shared/pwa/InstallRow'
import { useSessionStore } from '@/shared/stores/session.store'
import { useThemeStore } from '@/shared/stores/theme.store'

function Group({ label, children }: { label: string; children: React.ReactNode }) {
  return (
    <section>
      <h2 className="mb-1.5 px-1 text-[14px] font-semibold text-ws-ink-2">{label}</h2>
      <div className="divide-y divide-ws-line overflow-hidden rounded-ws-lg bg-ws-panel shadow-ws-xs">{children}</div>
    </section>
  )
}

/** Tela "Mais" do aplicativo: conta, demais áreas do sistema e preferências. */
export default function MobileMenuPage() {
  const isMobile = useIsMobile()
  const user = useSessionStore((state) => state.user)
  const tenant = useSessionStore((state) => state.tenant)
  const theme = useThemeStore((state) => state.theme)
  const setTheme = useThemeStore((state) => state.setTheme)
  const unread = useUnreadCount().data?.unread ?? 0
  const logout = useLogout()
  const [leaving, setLeaving] = useState(false)
  const groups = useMobileMenu()

  // No desktop essas áreas já estão na navegação.
  if (!isMobile) return <Navigate to="/w" replace />

  return (
    <div className="flex flex-col gap-5">
      <MobileHeader />

      <div className="flex items-center gap-3 rounded-ws-lg bg-ws-panel p-4 shadow-ws-xs">
        <Initials name={user?.name} size="md" className="size-12 !rounded-full bg-ws-accent-tint text-[16px] text-ws-accent" />
        <div className="min-w-0 flex-1">
          <p className="truncate text-[17px] font-semibold text-ws-ink">{user?.name}</p>
          <p className="truncate text-[14px] text-ws-ink-2">{user?.email}</p>
          <p className="truncate text-[14px] text-ws-ink-2">{user?.client?.name ?? tenant?.name}</p>
        </div>
      </div>

      <div className="empty:hidden [&_select]:w-full [&>div>:last-child]:flex-1">
        <TenantSelector />
      </div>

      <InstallRow />

      {groups.map((group) => (
        <Group key={group.label} label={group.label}>
          {group.items.map((item) => (
            <Link key={item.to} to={item.to} className="flex min-h-13 items-center gap-3.5 px-4 text-[16px] text-ws-ink active:bg-ws-hover">
              <item.icon className="size-5 shrink-0 text-ws-ink-2" aria-hidden="true" />
              <span className="min-w-0 flex-1 truncate">{item.label}</span>
              {(item.to === '/w/notifications' ? unread : (item.count ?? 0)) > 0 && (
                <span className="min-w-6 rounded-full bg-ws-danger px-1.5 text-center text-[13px] leading-6 font-medium text-white tabular-nums">
                  {Math.min(item.to === '/w/notifications' ? unread : (item.count ?? 0), 99)}
                </span>
              )}
              <ChevronRight className="size-4.5 shrink-0 text-ws-ink-3" aria-hidden="true" />
            </Link>
          ))}
        </Group>
      ))}

      <Group label="Aparência">
        <div className="p-3">
          <Segmented
            label="Tema"
            value={theme}
            onChange={setTheme}
            options={[
              { value: 'light', label: 'Claro', icon: <Sun className="size-4" /> },
              { value: 'dark', label: 'Escuro', icon: <Moon className="size-4" /> },
              { value: 'system', label: 'Sistema', icon: <SunMoon className="size-4" /> },
            ]}
          />
        </div>
      </Group>

      <button
        type="button"
        onClick={() => setLeaving(true)}
        disabled={logout.isPending}
        className="flex min-h-13 items-center justify-center gap-2.5 rounded-ws-lg bg-ws-panel text-[16px] font-medium text-ws-danger shadow-ws-xs active:bg-ws-hover disabled:opacity-50"
      >
        <LogOut className="size-5" aria-hidden="true" />
        Sair da conta
      </button>
      <Confirm
        open={leaving}
        title="Sair da conta?"
        description="Você precisará informar e-mail e senha para entrar de novo."
        confirmLabel="Sair"
        loading={logout.isPending}
        onClose={() => setLeaving(false)}
        onConfirm={() => logout.mutate()}
      />
    </div>
  )
}
