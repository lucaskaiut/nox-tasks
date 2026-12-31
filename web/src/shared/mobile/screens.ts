/** Título e tela-mãe de cada rota no modo aplicativo (`parent: null` = aba raiz). */
interface Screen {
  match: RegExp
  title: string
  parent: string | null
}

const MENU = '/w/menu'

const SCREENS: Screen[] = [
  { match: /^\/w$/, title: 'Início', parent: null },
  { match: /^\/w\/menu$/, title: 'Mais', parent: null },
  { match: /^\/w\/tasks$/, title: 'Tarefas', parent: null },
  { match: /^\/w\/tasks\//, title: 'Tarefa', parent: '/w/tasks' },
  { match: /^\/w\/board$/, title: 'Quadro', parent: null },
  { match: /^\/w\/board\/settings$/, title: 'Configurar quadro', parent: '/w/board' },
  { match: /^\/w\/projects$/, title: 'Projetos', parent: null },
  { match: /^\/w\/projects\//, title: 'Projeto', parent: '/w/projects' },
  { match: /^\/w\/clients$/, title: 'Clientes', parent: MENU },
  { match: /^\/w\/clients\//, title: 'Cliente', parent: '/w/clients' },
  { match: /^\/w\/team$/, title: 'Equipe', parent: MENU },
  { match: /^\/w\/notifications$/, title: 'Notificações', parent: MENU },
  { match: /^\/w\/connections$/, title: 'Conexões de IA', parent: MENU },
  { match: /^\/w\/passkeys$/, title: 'Entrada com digital', parent: MENU },
  { match: /^\/painel$/, title: 'Painel do dono', parent: MENU },
  { match: /^\/dashboard$/, title: 'Dashboard', parent: MENU },
  { match: /^\/users$/, title: 'Usuários', parent: MENU },
  { match: /^\/users\/create$/, title: 'Novo usuário', parent: '/users' },
  { match: /^\/users\//, title: 'Editar usuário', parent: '/users' },
  { match: /^\/roles$/, title: 'Perfis de acesso', parent: MENU },
  { match: /^\/roles\/create$/, title: 'Novo perfil', parent: '/roles' },
  { match: /^\/roles\//, title: 'Editar perfil', parent: '/roles' },
  { match: /^\/api-tokens$/, title: 'Tokens de API', parent: MENU },
  { match: /^\/api-tokens\//, title: 'Novo token', parent: '/api-tokens' },
  { match: /^\/webhooks$/, title: 'Webhooks', parent: MENU },
  { match: /^\/webhooks\/create$/, title: 'Novo webhook', parent: '/webhooks' },
  { match: /^\/webhooks\//, title: 'Editar webhook', parent: '/webhooks' },
  { match: /^\/billing\/plans$/, title: 'Planos', parent: MENU },
  { match: /^\/billing\/plans\/create$/, title: 'Novo plano', parent: '/billing/plans' },
  { match: /^\/billing\/plans\//, title: 'Editar plano', parent: '/billing/plans' },
  { match: /^\/billing\/subscription$/, title: 'Assinatura', parent: MENU },
  { match: /^\/billing\/invoices$/, title: 'Cobranças', parent: MENU },
  { match: /^\/audit$/, title: 'Auditoria', parent: MENU },
  { match: /^\/tenants$/, title: 'Empresas', parent: MENU },
  { match: /^\/tenants\//, title: 'Nova empresa', parent: '/tenants' },
  { match: /^\/finance$/, title: 'Fluxo de caixa', parent: MENU },
  { match: /^\/finance\/transactions$/, title: 'Lançamentos', parent: MENU },
  { match: /^\/finance\/accounts$/, title: 'Contas', parent: MENU },
  { match: /^\/finance\/categories$/, title: 'Categorias', parent: MENU },
  { match: /^\/finance\/profitability$/, title: 'Rentabilidade', parent: MENU },
  { match: /^\/crm$/, title: 'Funil de vendas', parent: MENU },
  { match: /^\/crm\/leads\//, title: 'Lead', parent: '/crm' },
  { match: /^\/crm\/follow-ups$/, title: 'Follow-ups', parent: MENU },
  { match: /^\/crm\/sdr$/, title: 'SDR', parent: MENU },
  { match: /^\/ai-channels$/, title: 'Canais de IA', parent: MENU },
  { match: /^\/crm\/whatsapp$/, title: 'WhatsApp do CRM', parent: MENU },
  { match: /^\/crm\/prospects$/, title: 'Lista de WhatsApp', parent: MENU },
  { match: /^\/crm\/tags$/, title: 'Tags do CRM', parent: MENU },
  { match: /^\/crm\/stages$/, title: 'Etapas do funil', parent: MENU },
  { match: /^\/crm\/reports\/funnel$/, title: 'Relatório de funil', parent: MENU },
  { match: /^\/assistant/, title: 'Assistente', parent: MENU },
]

const FALLBACK = { title: 'Nox Tasks', parent: MENU as string | null }

export function screenFor(pathname: string): { title: string; parent: string | null } {
  const path = pathname.length > 1 ? pathname.replace(/\/+$/, '') : pathname

  return SCREENS.find((screen) => screen.match.test(path)) ?? FALLBACK
}
