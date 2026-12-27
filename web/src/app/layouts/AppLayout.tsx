import { Suspense } from 'react'
import { Navigate, Outlet } from 'react-router'
import { BarChart3, Building2, Columns3, CreditCard, FolderKanban, Gauge, Kanban, Landmark, LayoutDashboard, KeyRound, LogOut, Menu, MessageCircle, Receipt, ReceiptText, ScrollText, ShieldCheck, Sparkles, Tag, TrendingUp, Users, Wallet, Webhook, Zap } from 'lucide-react'
import { TenantSelector } from '@/modules/auth/components/TenantSelector'
import { useIsOwnerOrAdmin } from '@/modules/owner-panel/hooks/useOwnerPanel'
import { useSessionStore } from '@/shared/stores/session.store'
import { useTenantContextStore } from '@/shared/stores/tenant.store'
import { useUiStore } from '@/shared/stores/ui.store'
import { Permission } from '@/shared/constants/permissions'
import { useIsUmbrellaTenant } from '@/shared/hooks/useIsUmbrellaTenant'
import { usePermissions } from '@/shared/hooks/usePermissions'
import { useLogout } from '@/modules/auth/hooks/useAuth'
import { AssistantWidget } from '@/modules/assistant/components/AssistantWidget'
import {
  Avatar,
  Container,
  Dropdown,
  DropdownItem,
  DropdownSeparator,
  Loading,
  Sidebar,
  SidebarGroup,
  SidebarItem,
  ThemeToggle,
  Topbar,
} from '@/shared/design-system'
import { cn } from '@/shared/utils/cn'

function Brand() {
  const tenant = useSessionStore((state) => state.tenant)
  const isMaster = useSessionStore((state) => state.isMaster)
  const availableTenants = useSessionStore((state) => state.availableTenants)
  const selectedTenantId = useTenantContextStore((state) => state.selectedTenantId)

  const activeName = isMaster
    ? (availableTenants.find((item) => item.id === selectedTenantId)?.name ?? tenant?.name)
    : tenant?.name

  return (
    <div className="flex items-center gap-2.5 px-1">
      <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-primary text-primary-foreground shadow-card">
        <Zap className="size-4.5" aria-hidden="true" />
      </span>
      <span className="min-w-0">
        <span className="block text-sm leading-tight font-semibold text-foreground">Nox</span>
        <span className="block truncate text-xs text-muted">{activeName}</span>
      </span>
    </div>
  )
}

function SidebarNavigation({ onNavigate }: { onNavigate?: () => void }) {
  const { can } = usePermissions()
  const isOwnerOrAdmin = useIsOwnerOrAdmin()
  const isUmbrella = useIsUmbrellaTenant()
  /** Funcionalidades de uso final só no tenant filho (empresa operacional). */
  const isOperatingTenant = !isUmbrella

  const showPlans = isUmbrella && can(Permission.PLAN_READ)
  const showSubscription = isOperatingTenant && can(Permission.SUBSCRIPTION_READ)
  const showInvoices = isOperatingTenant && can(Permission.INVOICE_READ)
  const showBillingGroup = showPlans || showSubscription || showInvoices

  return (
    <Sidebar header={<Brand />}>
      <SidebarGroup label="Geral">
        {isOwnerOrAdmin && (
          <SidebarItem to="/painel" icon={Gauge} label="Painel" onNavigate={onNavigate} />
        )}
        <SidebarItem to="/w" icon={FolderKanban} label="Workspace" onNavigate={onNavigate} />
        <SidebarItem to="/dashboard" icon={LayoutDashboard} label="Dashboard" onNavigate={onNavigate} />
        {can(Permission.ASSISTANT_VIEW) && (
          <SidebarItem to="/assistant" icon={Sparkles} label="Assistente de IA" onNavigate={onNavigate} />
        )}
      </SidebarGroup>

      {can(Permission.CRM_READ) && (
        <SidebarGroup label="CRM">
          <SidebarItem to="/crm" end icon={Kanban} label="Funil" onNavigate={onNavigate} />
          <SidebarItem
            to="/crm/prospects"
            icon={MessageCircle}
            label="Lista de WhatsApp"
            onNavigate={onNavigate}
          />
          <SidebarItem
            to="/crm/reports/funnel"
            icon={TrendingUp}
            label="Relatório de funil"
            onNavigate={onNavigate}
          />
          <SidebarItem to="/crm/tags" icon={Tag} label="Tags" onNavigate={onNavigate} />
          {can(Permission.CRM_MANAGE) && (
            <SidebarItem
              to="/crm/stages"
              icon={Columns3}
              label="Etapas"
              onNavigate={onNavigate}
            />
          )}
        </SidebarGroup>
      )}

      {can(Permission.FINANCE_READ) && (
        <SidebarGroup label="Financeiro">
          <SidebarItem to="/finance" icon={Wallet} label="Fluxo de caixa" onNavigate={onNavigate} />
          <SidebarItem
            to="/finance/transactions"
            icon={ReceiptText}
            label="Lançamentos"
            onNavigate={onNavigate}
          />
          <SidebarItem
            to="/finance/accounts"
            icon={Landmark}
            label="Contas"
            onNavigate={onNavigate}
          />
          <SidebarItem
            to="/finance/categories"
            icon={Tag}
            label="Categorias"
            onNavigate={onNavigate}
          />
          <SidebarItem
            to="/finance/profitability"
            icon={BarChart3}
            label="Rentabilidade"
            onNavigate={onNavigate}
          />
        </SidebarGroup>
      )}

      {showBillingGroup && (
        <SidebarGroup label="Assinaturas">
          {showPlans && (
            <SidebarItem to="/billing/plans" icon={CreditCard} label="Planos" onNavigate={onNavigate} />
          )}
          {showSubscription && (
            <SidebarItem
              to="/billing/subscription"
              icon={CreditCard}
              label="Minha assinatura"
              onNavigate={onNavigate}
            />
          )}
          {showInvoices && (
            <SidebarItem
              to="/billing/invoices"
              icon={Receipt}
              label="Cobranças"
              onNavigate={onNavigate}
            />
          )}
        </SidebarGroup>
      )}

      <SidebarGroup label="Gestão">
        {isUmbrella && can(Permission.TENANT_READ) && (
          <SidebarItem to="/tenants" icon={Building2} label="Empresas" onNavigate={onNavigate} />
        )}
        {can(Permission.USER_READ) && (
          <SidebarItem to="/users" icon={Users} label="Usuários" onNavigate={onNavigate} />
        )}
        {can(Permission.ROLE_READ) && (
          <SidebarItem to="/roles" icon={ShieldCheck} label="Perfis de acesso" onNavigate={onNavigate} />
        )}
        {can(Permission.API_TOKEN_READ) && (
          <SidebarItem to="/api-tokens" icon={KeyRound} label="Tokens de API" onNavigate={onNavigate} />
        )}
        {can(Permission.WEBHOOK_READ) && (
          <SidebarItem to="/webhooks" icon={Webhook} label="Webhooks" onNavigate={onNavigate} />
        )}
        {can(Permission.AUDIT_VIEW) && (
          <SidebarItem to="/audit" icon={ScrollText} label="Auditoria" onNavigate={onNavigate} />
        )}
      </SidebarGroup>

    </Sidebar>
  )
}

function UserMenu() {
  const user = useSessionStore((state) => state.user)
  const logout = useLogout()

  if (!user) return null

  return (
    <Dropdown
      label="Menu do usuário"
      trigger={
        <span className="flex items-center gap-2.5 rounded-lg p-1.5 transition-colors hover:bg-surface-2">
          <Avatar name={user.name} size="sm" />
          <span className="hidden text-left sm:block">
            <span className="block max-w-36 truncate text-[13px] leading-tight font-medium text-foreground">
              {user.name}
            </span>
            <span className="block max-w-36 truncate text-xs text-muted">{user.email}</span>
          </span>
        </span>
      }
    >
      <div className="px-3 py-2 sm:hidden">
        <p className="truncate text-sm font-medium text-foreground">{user.name}</p>
        <p className="truncate text-xs text-muted">{user.email}</p>
      </div>
      <DropdownSeparator />
      <DropdownItem icon={LogOut} danger onSelect={() => logout.mutate()}>
        Sair da conta
      </DropdownItem>
    </Dropdown>
  )
}

export function AppLayout() {
  const { can } = usePermissions()
  const isClientUser = useSessionStore((state) => Boolean(state.user?.client))
  const sidebarOpen = useUiStore((state) => state.sidebarOpen)
  const closeSidebar = useUiStore((state) => state.closeSidebar)
  const openSidebar = useUiStore((state) => state.openSidebar)

  // Usuários de cliente usam apenas a área do cliente no Workspace.
  if (isClientUser) return <Navigate to="/w" replace />

  return (
    <div className="flex h-dvh overflow-hidden">
      <div className="z-20 hidden shrink-0 shadow-card lg:block">
        <SidebarNavigation />
      </div>

      {sidebarOpen && (
        <div
          className="animate-fade-in fixed inset-0 z-40 bg-overlay lg:hidden"
          onClick={closeSidebar}
          aria-hidden="true"
        />
      )}
      <div
        className={cn(
          'fixed inset-y-0 left-0 z-50 shadow-pop transition-transform duration-200 lg:hidden',
          sidebarOpen ? 'translate-x-0' : '-translate-x-full',
        )}
      >
        <SidebarNavigation onNavigate={closeSidebar} />
      </div>

      <div className="flex min-w-0 flex-1 flex-col overflow-y-auto">
        <Topbar>
          <button
            type="button"
            onClick={openSidebar}
            aria-label="Abrir menu"
            className="flex size-9 items-center justify-center rounded-lg text-muted transition-colors hover:bg-surface-2 hover:text-foreground lg:hidden"
          >
            <Menu className="size-5" />
          </button>
          <div className="ml-auto flex items-center gap-1.5">
            <TenantSelector />
            <ThemeToggle />
            <UserMenu />
          </div>
        </Topbar>

        <main className="flex-1">
          <Container className="pt-2">
            <Suspense fallback={<Loading />}>
              <Outlet />
            </Suspense>
          </Container>
        </main>
      </div>

      {can(Permission.ASSISTANT_VIEW) && <AssistantWidget />}
    </div>
  )
}
