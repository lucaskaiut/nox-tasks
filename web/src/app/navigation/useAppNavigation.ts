import {
  BarChart3,
  Bell,
  Bot,
  BotMessageSquare,
  BrainCircuit,
  Smartphone,
  CalendarClock,
  Building2,
  Columns3,
  CreditCard,
  Fingerprint,
  FolderKanban,
  Gauge,
  Kanban,
  KeyRound,
  Landmark,
  LayoutDashboard,
  MessageCircle,
  Receipt,
  ReceiptText,
  ScrollText,
  ShieldCheck,
  Sparkles,
  Tag,
  TrendingUp,
  Users,
  Wallet,
  Webhook,
  type LucideIcon,
} from 'lucide-react'
import { useDueFollowUpCount, useSdrQueue } from '@/modules/crm/hooks/useCrm'
import { useIsOwnerOrAdmin } from '@/modules/owner-panel/hooks/useOwnerPanel'
import { Permission } from '@/shared/constants/permissions'
import { useIsUmbrellaTenant } from '@/shared/hooks/useIsUmbrellaTenant'
import { usePermissions } from '@/shared/hooks/usePermissions'
import { useSessionStore } from '@/shared/stores/session.store'

export interface NavItem {
  to: string
  label: string
  icon: LucideIcon
  /** Só destaca na rota exata, não nas filhas. */
  end?: boolean
  show: boolean
  /** Pendências que pedem atenção; zero não aparece. */
  count?: number
}

export interface NavGroup {
  label: string
  items: NavItem[]
}

const visible = (groups: NavGroup[]) =>
  groups.map((group) => ({ ...group, items: group.items.filter((item) => item.show) })).filter((group) => group.items.length > 0)

/** Itens da administração, já filtrados por permissão. */
export function useAdminNavigation(): NavGroup[] {
  const { can } = usePermissions()
  const isOwnerOrAdmin = useIsOwnerOrAdmin()
  const isUmbrella = useIsUmbrellaTenant()
  const dueFollowUps = useDueFollowUpCount()
  const sdrQueue = useSdrQueue()

  return visible([
    {
      label: 'Geral',
      items: [
        { to: '/painel', icon: Gauge, label: 'Painel', show: isOwnerOrAdmin },
        { to: '/w', icon: FolderKanban, label: 'Workspace', show: true },
        { to: '/dashboard', icon: LayoutDashboard, label: 'Dashboard', show: true },
        { to: '/assistant', icon: Sparkles, label: 'Assistente de IA', show: can(Permission.ASSISTANT_VIEW) },
      ],
    },
    {
      label: 'CRM',
      items: [
        { to: '/crm', end: true, icon: Kanban, label: 'Funil', show: can(Permission.CRM_READ) },
        { to: '/crm/follow-ups', icon: CalendarClock, label: 'Follow-ups', show: can(Permission.CRM_READ), count: dueFollowUps },
        { to: '/crm/sdr', icon: BotMessageSquare, label: 'SDR', show: can(Permission.CRM_READ), count: sdrQueue.data?.length },
        { to: '/crm/prospects', icon: MessageCircle, label: 'Lista de WhatsApp', show: can(Permission.CRM_READ) },
        { to: '/crm/reports/funnel', icon: TrendingUp, label: 'Relatório de funil', show: can(Permission.CRM_READ) },
        { to: '/crm/tags', icon: Tag, label: 'Tags', show: can(Permission.CRM_READ) },
        { to: '/crm/whatsapp', icon: Smartphone, label: 'WhatsApp do CRM', show: can(Permission.CRM_MANAGE) },
        { to: '/crm/stages', icon: Columns3, label: 'Etapas', show: can(Permission.CRM_READ) && can(Permission.CRM_MANAGE) },
      ],
    },
    {
      label: 'Financeiro',
      items: [
        { to: '/finance', icon: Wallet, label: 'Fluxo de caixa' },
        { to: '/finance/transactions', icon: ReceiptText, label: 'Lançamentos' },
        { to: '/finance/accounts', icon: Landmark, label: 'Contas' },
        { to: '/finance/categories', icon: Tag, label: 'Categorias' },
        { to: '/finance/profitability', icon: BarChart3, label: 'Rentabilidade' },
      ].map((item) => ({ ...item, show: can(Permission.FINANCE_READ) })),
    },
    {
      // Uso final só no tenant filho (empresa operacional).
      label: 'Assinaturas',
      items: [
        { to: '/billing/plans', icon: CreditCard, label: 'Planos', show: isUmbrella && can(Permission.PLAN_READ) },
        { to: '/billing/subscription', icon: CreditCard, label: 'Minha assinatura', show: !isUmbrella && can(Permission.SUBSCRIPTION_READ) },
        { to: '/billing/invoices', icon: Receipt, label: 'Cobranças', show: !isUmbrella && can(Permission.INVOICE_READ) },
      ],
    },
    {
      label: 'Gestão',
      items: [
        { to: '/tenants', icon: Building2, label: 'Empresas', show: isUmbrella && can(Permission.TENANT_READ) },
        { to: '/users', icon: Users, label: 'Usuários', show: can(Permission.USER_READ) },
        { to: '/roles', icon: ShieldCheck, label: 'Perfis de acesso', show: can(Permission.ROLE_READ) },
        { to: '/ai-channels', icon: BrainCircuit, label: 'Canais de IA', show: can(Permission.AI_MANAGE) },
        { to: '/api-tokens', icon: KeyRound, label: 'Tokens de API', show: can(Permission.API_TOKEN_READ) },
        { to: '/webhooks', icon: Webhook, label: 'Webhooks', show: can(Permission.WEBHOOK_READ) },
        { to: '/audit', icon: ScrollText, label: 'Auditoria', show: can(Permission.AUDIT_VIEW) },
      ],
    },
  ])
}

/** Tudo o que não cabe na barra de abas, para a tela "Mais" do aplicativo. */
export function useMobileMenu(): NavGroup[] {
  const { can } = usePermissions()
  const isClient = useSessionStore((state) => Boolean(state.user?.client))
  const admin = useAdminNavigation()
  const professional = (permission: Permission) => !isClient && can(permission)

  const workspace: NavGroup = {
    label: 'Workspace',
    items: [
      { to: '/w/clients', icon: Building2, label: 'Clientes', show: professional(Permission.CLIENT_READ) },
      { to: '/w/team', icon: Users, label: 'Equipe', show: professional(Permission.TASK_ASSIGN) },
      { to: '/w/notifications', icon: Bell, label: 'Notificações', show: true },
      { to: '/w/connections', icon: Bot, label: 'Conexões de IA', show: can(Permission.MCP_USE) },
      { to: '/w/passkeys', icon: Fingerprint, label: 'Entrada com digital', show: true },
    ],
  }

  // Usuários de cliente não acessam a administração.
  const groups = isClient ? [] : admin.map((group) => ({ ...group, items: group.items.filter((item) => item.to !== '/w') }))

  return visible([workspace, ...groups])
}
