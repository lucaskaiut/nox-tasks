import { useState } from 'react'
import { Link, Navigate } from 'react-router'
import {
  Activity,
  Bot,
  Briefcase,
  CheckCircle2,
  ChevronDown,
  ChevronUp,
  Clock,
  ExternalLink,
  FolderKanban,
  RefreshCw,
  TrendingUp,
  Wallet,
} from 'lucide-react'
import { Alert, Badge, Button, Card, CardContent, CardHeader, EmptyState, PageHeader, SegmentedControl, Skeleton } from '@/shared/design-system'
import { useIsMobile } from '@/shared/mobile'
import { cn } from '@/shared/utils/cn'
import { useIsOwnerOrAdmin, useOwnerPanel } from '../hooks/useOwnerPanel'
import type {
  OwnerPanelAgent,
  OwnerPanelAgentRun,
  OwnerPanelPeriod,
} from '../types/owner-panel.types'

const PERIOD_OPTIONS: Array<{ value: OwnerPanelPeriod; label: string }> = [
  { value: 'today', label: 'Hoje' },
  { value: '7d', label: '7 dias' },
  { value: '30d', label: '30 dias' },
]

function formatCurrency(value: number): string {
  return new Intl.NumberFormat('pt-BR', {
    style: 'currency',
    currency: 'BRL',
  }).format(value)
}

function formatNumber(value: number): string {
  return new Intl.NumberFormat('pt-BR').format(value)
}

function formatDateTime(iso: string | null | undefined): string {
  if (!iso) return '—'
  const date = new Date(iso)
  if (Number.isNaN(date.getTime())) return '—'
  return new Intl.DateTimeFormat('pt-BR', {
    day: '2-digit',
    month: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
  }).format(date)
}

function formatDate(dateStr: string | null | undefined): string {
  if (!dateStr) return 'Sem prazo'
  const date = new Date(`${dateStr}T00:00:00`)
  if (Number.isNaN(date.getTime())) return dateStr
  return new Intl.DateTimeFormat('pt-BR', {
    day: '2-digit',
    month: '2-digit',
  }).format(date)
}

function priorityLabel(priority: string): string {
  switch (priority) {
    case 'urgent':
      return 'Urgente'
    case 'high':
      return 'Alta'
    case 'normal':
      return 'Normal'
    case 'low':
      return 'Baixa'
    default:
      return priority
  }
}

function priorityTone(priority: string): 'danger' | 'warning' | 'primary' | 'neutral' {
  switch (priority) {
    case 'urgent':
      return 'danger'
    case 'high':
      return 'warning'
    case 'normal':
      return 'primary'
    default:
      return 'neutral'
  }
}

function agentStatusTone(status: string): 'success' | 'warning' | 'danger' | 'neutral' {
  switch (status) {
    case 'running':
      return 'success'
    case 'paused':
      return 'warning'
    case 'error':
      return 'danger'
    default:
      return 'neutral'
  }
}

function agentStatusLabel(status: string): string {
  switch (status) {
    case 'running':
      return 'Em execução'
    case 'idle':
      return 'Livre'
    case 'paused':
      return 'Pausado'
    case 'error':
      return 'Erro'
    default:
      return status
  }
}

function runStatusTone(status: string): 'success' | 'warning' | 'danger' | 'primary' | 'neutral' {
  switch (status) {
    case 'succeeded':
      return 'success'
    case 'running':
      return 'primary'
    case 'queued':
      return 'neutral'
    case 'failed':
    case 'timed_out':
      return 'danger'
    case 'cancelled':
      return 'warning'
    default:
      return 'neutral'
  }
}

function RunRow({ run }: { run: OwnerPanelAgentRun }) {
  const [expanded, setExpanded] = useState(false)
  const hasSummary = Boolean(run.summary && run.summary.trim().length > 0)

  return (
    <div className="rounded-lg border border-surface-3 bg-surface/60 p-3">
      <div className="flex flex-wrap items-start justify-between gap-2">
        <div className="min-w-0 flex-1">
          <div className="flex flex-wrap items-center gap-1.5">
            <Badge variant={runStatusTone(run.status)}>{run.status}</Badge>
            <span className="text-xs text-muted">{formatDateTime(run.started_at ?? run.created_at)}</span>
            {(run.input_tokens > 0 || run.output_tokens > 0) && (
              <span className="text-xs text-muted">
                · {formatNumber(run.input_tokens + run.output_tokens)} tokens
              </span>
            )}
          </div>
          <p className="mt-1 text-sm font-medium text-foreground">
            {run.task_identifier ? `${run.task_identifier} · ` : ''}
            {run.task_title || 'Execução sem título'}
          </p>
        </div>

        {hasSummary && (
          <button
            type="button"
            onClick={() => setExpanded((prev) => !prev)}
            className="inline-flex items-center gap-1 rounded-md border border-surface-3 px-2 py-1 text-xs font-medium text-muted hover:bg-surface hover:text-foreground"
          >
            {expanded ? (
              <>
                Ocultar relatório <ChevronUp className="size-3.5" />
              </>
            ) : (
              <>
                Ver relatório <ChevronDown className="size-3.5" />
              </>
            )}
          </button>
        )}
      </div>

      {expanded && hasSummary && (
        <pre className="mt-2.5 max-h-80 overflow-auto rounded-md bg-background p-3 text-xs leading-relaxed whitespace-pre-wrap text-foreground border border-surface-3">
          {run.summary}
        </pre>
      )}
    </div>
  )
}

function AgentCard({ agent }: { agent: OwnerPanelAgent }) {
  const [showRuns, setShowRuns] = useState(agent.runs.length > 0 && agent.runs.length <= 3)

  return (
    <Card className={cn(agent.level > 0 && 'sm:ml-6 border-l-4 border-l-primary/40')}>
      <CardContent className="space-y-4">
        <div className="flex flex-wrap items-start justify-between gap-3">
          <div className="min-w-0">
            <div className="flex flex-wrap items-center gap-2">
              <Bot className="size-4 text-primary shrink-0" />
              <h3 className="text-base font-semibold text-foreground">{agent.name}</h3>
              {agent.title && <span className="text-xs text-muted">· {agent.title}</span>}
              <Badge variant={agentStatusTone(agent.status)}>{agentStatusLabel(agent.status)}</Badge>
            </div>
            {agent.current_task ? (
              <p className="mt-1 text-sm text-foreground">
                <span className="font-medium">Agora:</span>{' '}
                {agent.current_task.task_identifier ? `${agent.current_task.task_identifier} — ` : ''}
                {agent.current_task.task_title || 'Em atividade'}
                {agent.current_task.since && (
                  <span className="text-xs text-muted"> (desde {formatDateTime(agent.current_task.since)})</span>
                )}
              </p>
            ) : (
              <p className="mt-1 text-xs text-muted">
                {agent.next_cycle_hint || 'Livre no momento'}
                {agent.last_seen_at ? ` · visto em ${formatDateTime(agent.last_seen_at)}` : ''}
              </p>
            )}
          </div>

          <div className="grid grid-cols-2 gap-2 text-right text-xs">
            <div className="rounded-md bg-background px-2.5 py-1.5 border border-surface-3">
              <div className="text-muted">Hoje</div>
              <div className="font-semibold text-foreground">
                {agent.usage.today.runs} exec · {formatNumber(agent.usage.today.total_tokens)} tok
              </div>
            </div>
            <div className="rounded-md bg-background px-2.5 py-1.5 border border-surface-3">
              <div className="text-muted">7 dias</div>
              <div className="font-semibold text-foreground">
                {agent.usage.week.runs} exec · {formatNumber(agent.usage.week.total_tokens)} tok
              </div>
            </div>
          </div>
        </div>

        {/* No nox-tasks */}
        <div className="space-y-2">
          <div className="flex flex-wrap items-center gap-2 text-xs">
            <span className="font-medium text-muted">No nox-tasks:</span>
            <Badge variant="neutral">{agent.tasks.created_count} criados</Badge>
            <Badge variant="success">{agent.tasks.completed_count} concluídos</Badge>
            <Badge variant="primary">{agent.tasks.delegated_count} delegados</Badge>
            <Badge variant="warning">{agent.tasks.waiting_count} aguardando</Badge>
          </div>

          {agent.tasks.recent_links.length > 0 && (
            <div className="flex flex-wrap gap-1.5">
              {agent.tasks.recent_links.slice(0, 6).map((task) => (
                <Link
                  key={task.id}
                  to={`/w/tasks/${task.id}`}
                  className="inline-flex items-center gap-1 rounded-md border border-surface-3 bg-background px-2 py-1 text-xs text-foreground hover:border-primary hover:text-primary"
                >
                  <span className="max-w-[200px] truncate">{task.title}</span>
                  <ExternalLink className="size-3 shrink-0 text-muted" />
                </Link>
              ))}
            </div>
          )}
        </div>

        {/* Linha do tempo de execuções */}
        <div>
          <button
            type="button"
            onClick={() => setShowRuns((prev) => !prev)}
            className="flex w-full items-center justify-between rounded-md bg-background px-3 py-2 text-xs font-medium text-foreground border border-surface-3 hover:bg-surface"
          >
            <span>Execuções no período ({agent.runs.length})</span>
            {showRuns ? <ChevronUp className="size-4" /> : <ChevronDown className="size-4" />}
          </button>

          {showRuns && (
            <div className="mt-2 space-y-2">
              {agent.runs.length === 0 ? (
                <p className="px-1 text-xs text-muted">Nenhuma execução registrada neste período.</p>
              ) : (
                agent.runs.map((run) => <RunRow key={run.id} run={run} />)
              )}
            </div>
          )}
        </div>
      </CardContent>
    </Card>
  )
}

export default function OwnerPanelPage() {
  const isOwnerOrAdmin = useIsOwnerOrAdmin()
  const isMobile = useIsMobile()
  const [period, setPeriod] = useState<OwnerPanelPeriod>('7d')
  const { data, isLoading, isError, refetch, isFetching } = useOwnerPanel(period)

  if (!isOwnerOrAdmin) {
    return <Navigate to="/w" replace />
  }

  return (
    <div className="space-y-6 pb-10 max-md:space-y-3 max-md:pb-0">
      <PageHeader
        title="Painel do dono"
        description="Visão executiva da empresa, diretoria, agentes e atividade recente."
        actions={
          <div className="flex flex-wrap items-center gap-2">
            <div className="inline-flex rounded-lg border border-surface-3 bg-surface p-0.5">
              {PERIOD_OPTIONS.map((opt) => (
                <button
                  key={opt.value}
                  type="button"
                  onClick={() => setPeriod(opt.value)}
                  className={cn(
                    'rounded-md px-3 py-1.5 text-xs font-medium transition-colors',
                    period === opt.value
                      ? 'bg-primary text-primary-foreground'
                      : 'text-muted hover:text-foreground',
                  )}
                >
                  {opt.label}
                </button>
              ))}
            </div>
            <Button
              variant="secondary"
              size="sm"
              onClick={() => refetch()}
              disabled={isFetching}
            >
              <RefreshCw className={cn('size-3.5', isFetching && 'animate-spin')} />
              Atualizar
            </Button>
          </div>
        }
      />

      {isMobile && <SegmentedControl value={period} onChange={setPeriod} options={PERIOD_OPTIONS} />}

      {isError && (
        <Alert variant="danger" title="Erro ao carregar o painel">
          Não foi possível carregar os dados do painel. Tente atualizar novamente.
        </Alert>
      )}

      {isLoading || !data ? (
        <div className="space-y-4">
          <Skeleton className="h-36 w-full" />
          <div className="grid gap-4 md:grid-cols-2">
            <Skeleton className="h-44 w-full" />
            <Skeleton className="h-44 w-full" />
          </div>
          <Skeleton className="h-64 w-full" />
        </div>
      ) : (
        <>
          {/* A. EMPRESA */}
          <section className="space-y-4 max-md:space-y-3">
            {/* Precisa de você — sempre primeiro */}
            <Card>
              <CardHeader
                title="Precisa de você"
                description="Cards atribuídos a você, ordenados por urgência e prazo."
                actions={
                  <Badge variant={data.company.needs_attention.length > 0 ? 'warning' : 'success'}>
                    {data.company.needs_attention.length} pendente(s)
                  </Badge>
                }
              />
              <CardContent>
                {data.company.needs_attention.length === 0 ? (
                  <EmptyState
                    icon={CheckCircle2}
                    title="Tudo em dia"
                    description="Nenhum card aberto ou aguardando está atribuído a você."
                  />
                ) : (
                  <div className="divide-y divide-surface-3">
                    {data.company.needs_attention.map((task) => (
                      <Link
                        key={task.id}
                        to={`/w/tasks/${task.id}`}
                        className="flex flex-col gap-1.5 py-3 first:pt-0 last:pb-0 hover:bg-surface/60 sm:flex-row sm:items-center sm:justify-between"
                      >
                        <div className="min-w-0">
                          <div className="flex flex-wrap items-center gap-2">
                            <Badge variant={priorityTone(task.priority)}>{priorityLabel(task.priority)}</Badge>
                            <span className="font-medium text-foreground">{task.title}</span>
                          </div>
                          <div className="mt-0.5 flex flex-wrap items-center gap-2 text-xs text-muted">
                            {task.project && <span>{task.project.name}</span>}
                            <span>· {task.status.name}</span>
                          </div>
                        </div>
                        <div className="flex items-center gap-2 text-xs shrink-0">
                          <span className={cn(task.is_overdue ? 'font-semibold text-danger' : 'text-muted')}>
                            {task.is_overdue ? 'Atrasado · ' : ''}
                            {formatDate(task.due_at)}
                          </span>
                          <ExternalLink className="size-3.5 text-muted" />
                        </div>
                      </Link>
                    ))}
                  </div>
                )}
              </CardContent>
            </Card>

            {/* Caixa + Comercial */}
            <div className="grid gap-4 max-md:gap-3 lg:grid-cols-2">
              <Card>
                <CardHeader
                  title="Caixa"
                  description="Saldos, recebimentos e MRR."
                  actions={<Wallet className="size-4 text-muted" />}
                />
                <CardContent className="space-y-4">
                  <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                    <div className="rounded-lg bg-background p-3 border border-surface-3 max-md:border-0 max-md:bg-surface-2">
                      <div className="text-xs text-muted">Saldo consolidado</div>
                      <div className="mt-1 text-base font-semibold text-foreground">
                        {formatCurrency(data.company.cash.consolidated_balance)}
                      </div>
                    </div>
                    <div className="rounded-lg bg-background p-3 border border-surface-3 max-md:border-0 max-md:bg-surface-2">
                      <div className="text-xs text-muted">Recebido no mês</div>
                      <div className="mt-1 text-base font-semibold text-success">
                        {formatCurrency(data.company.cash.received_this_month)}
                      </div>
                    </div>
                    <div className="rounded-lg bg-background p-3 border border-surface-3 max-md:border-0 max-md:bg-surface-2">
                      <div className="text-xs text-muted">MRR</div>
                      <div className="mt-1 text-base font-semibold text-foreground">
                        {formatCurrency(data.company.cash.mrr)}
                      </div>
                    </div>
                    <div className="rounded-lg bg-background p-3 border border-surface-3 max-md:border-0 max-md:bg-surface-2">
                      <div className="text-xs text-muted">A receber (30d)</div>
                      <div className="mt-1 text-sm font-semibold text-foreground">
                        {formatCurrency(data.company.cash.receivable_next_30d)}
                      </div>
                    </div>
                    <div className="rounded-lg bg-background p-3 border border-surface-3 max-md:border-0 max-md:bg-surface-2 col-span-2">
                      <div className="text-xs text-muted">Atrasado</div>
                      <div className="mt-1 text-sm font-semibold text-danger">
                        Receber: {formatCurrency(data.company.cash.overdue_receivable)} ({data.company.cash.overdue_receivable_count})
                        {' · '}
                        Pagar: {formatCurrency(data.company.cash.overdue_payable)} ({data.company.cash.overdue_payable_count})
                      </div>
                    </div>
                  </div>

                  {data.company.cash.accounts.length > 0 && (
                    <div className="space-y-1.5">
                      <div className="text-xs font-medium text-muted">Saldo por conta</div>
                      <div className="divide-y divide-surface-3 rounded-lg border border-surface-3">
                        {data.company.cash.accounts.map((acc) => (
                          <div key={acc.id} className="flex items-center justify-between px-3 py-2 text-sm">
                            <span className="truncate text-foreground">{acc.name}</span>
                            <span className="font-medium tabular-nums text-foreground">
                              {formatCurrency(acc.current_balance)}
                            </span>
                          </div>
                        ))}
                      </div>
                    </div>
                  )}
                </CardContent>
              </Card>

              <Card>
                <CardHeader
                  title="Comercial"
                  description="Funil do CRM, entradas da semana e conversões."
                  actions={<TrendingUp className="size-4 text-muted" />}
                />
                <CardContent className="space-y-4">
                  <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    <div className="rounded-lg bg-background p-3 border border-surface-3 max-md:border-0 max-md:bg-surface-2">
                      <div className="text-xs text-muted">Em aberto</div>
                      <div className="mt-1 text-base font-semibold text-foreground">
                        {data.company.commercial.summary.open_leads}
                      </div>
                    </div>
                    <div className="rounded-lg bg-background p-3 border border-surface-3 max-md:border-0 max-md:bg-surface-2">
                      <div className="text-xs text-muted">Novos (7d)</div>
                      <div className="mt-1 text-base font-semibold text-foreground">
                        {data.company.commercial.new_this_week}
                      </div>
                    </div>
                    <div className="rounded-lg bg-background p-3 border border-surface-3 max-md:border-0 max-md:bg-surface-2">
                      <div className="text-xs text-muted">Respostas (7d)</div>
                      <div className="mt-1 text-base font-semibold text-foreground">
                        {data.company.commercial.responses_this_week}
                      </div>
                    </div>
                    <div className="rounded-lg bg-background p-3 border border-surface-3 max-md:border-0 max-md:bg-surface-2">
                      <div className="text-xs text-muted">Conversões</div>
                      <div className="mt-1 text-base font-semibold text-success">
                        {data.company.commercial.summary.converted_leads} ({data.company.commercial.summary.conversion_rate}%)
                      </div>
                    </div>
                  </div>

                  {data.company.commercial.stages.length > 0 && (
                    <div className="space-y-1.5">
                      <div className="text-xs font-medium text-muted">Leads por etapa</div>
                      <div className="divide-y divide-surface-3 rounded-lg border border-surface-3">
                        {data.company.commercial.stages.map((stage) => (
                          <div key={stage.stage_id} className="flex items-center justify-between px-3 py-2 text-sm">
                            <span className="truncate text-foreground">{stage.name}</span>
                            <span className="text-xs tabular-nums text-muted">
                              <strong className="text-foreground">{stage.leads_count}</strong> · {formatCurrency(stage.total_value)}
                            </span>
                          </div>
                        ))}
                      </div>
                    </div>
                  )}
                </CardContent>
              </Card>
            </div>

            {/* Clientes + Entregas */}
            <div className="grid gap-4 max-md:gap-3 lg:grid-cols-2">
              <Card>
                <CardHeader
                  title="Clientes e projetos ativos"
                  description="Cards abertos, atrasados e concluídos na semana."
                  actions={<FolderKanban className="size-4 text-muted" />}
                />
                <CardContent>
                  {data.company.clients.length === 0 ? (
                    <p className="text-sm text-muted">Nenhum projeto ativo.</p>
                  ) : (
                    <div className="divide-y divide-surface-3">
                      {data.company.clients.map((proj) => (
                        <Link
                          key={proj.id}
                          to={`/w/projects/${proj.id}`}
                          className="flex flex-wrap items-center justify-between gap-2 py-2.5 first:pt-0 last:pb-0 hover:bg-surface/60"
                        >
                          <div className="min-w-0">
                            <div className="truncate text-sm font-medium text-foreground">{proj.name}</div>
                            {proj.client_name && (
                              <div className="text-xs text-muted">{proj.client_name}</div>
                            )}
                          </div>
                          <div className="flex items-center gap-1.5 text-xs">
                            <Badge variant="neutral">{proj.open_count} abertos</Badge>
                            {proj.overdue_count > 0 && (
                              <Badge variant="danger">{proj.overdue_count} atrasados</Badge>
                            )}
                            <Badge variant="success">{proj.completed_this_week_count} na sem.</Badge>
                          </div>
                        </Link>
                      ))}
                    </div>
                  )}
                </CardContent>
              </Card>

              <Card>
                <CardHeader
                  title="Entregas (últimos 7 dias)"
                  description="Cards concluídos por pessoa ou agente."
                  actions={<Briefcase className="size-4 text-muted" />}
                />
                <CardContent>
                  {data.company.deliveries.length === 0 ? (
                    <p className="text-sm text-muted">Nenhuma entrega concluída nos últimos 7 dias.</p>
                  ) : (
                    <div className="space-y-3">
                      {data.company.deliveries.map((group) => (
                        <div key={group.assignee_id ?? group.assignee_name} className="space-y-1">
                          <div className="flex items-center justify-between text-sm">
                            <span className="font-medium text-foreground">{group.assignee_name}</span>
                            <Badge variant="success">{group.count} concluído(s)</Badge>
                          </div>
                          <div className="flex flex-wrap gap-1.5">
                            {group.tasks.slice(0, 5).map((task) => (
                              <Link
                                key={task.id}
                                to={`/w/tasks/${task.id}`}
                                className="inline-flex items-center gap-1 rounded border border-surface-3 bg-background px-2 py-0.5 text-xs text-muted hover:text-foreground"
                              >
                                <span className="max-w-[200px] truncate">{task.title}</span>
                              </Link>
                            ))}
                          </div>
                        </div>
                      ))}
                    </div>
                  )}
                </CardContent>
              </Card>
            </div>
          </section>

          {/* B. DIRETORIA E EQUIPE */}
          <section className="space-y-3">
            <div className="flex items-center justify-between">
              <div>
                <h2 className="text-lg font-semibold text-foreground">Diretoria e equipe</h2>
                <p className="text-xs text-muted">
                  Estado atual, execuções com relatório expansível, cards no nox-tasks e consumo de tokens.
                </p>
              </div>
              <Badge variant="neutral">{data.team.length} agente(s)</Badge>
            </div>

            {data.team.length === 0 ? (
              <Card>
                <CardContent>
                  <EmptyState
                    icon={Bot}
                    title="Nenhum agente sincronizado ainda"
                    description="Assim que o operador enviar a atividade do Paperclip, cada diretor e agente aparecerá aqui."
                  />
                </CardContent>
              </Card>
            ) : (
              <div className="space-y-3">
                {data.team.map((agent) => (
                  <AgentCard key={agent.paperclip_id} agent={agent} />
                ))}
              </div>
            )}
          </section>

          {/* C. ATIVIDADE RECENTE */}
          <section className="space-y-3">
            <Card>
              <CardHeader
                title="Atividade recente"
                description="Feed cronológico unificado de execuções, cards e lançamentos financeiros."
                actions={<Activity className="size-4 text-muted" />}
              />
              <CardContent>
                {data.recent_activity.length === 0 ? (
                  <EmptyState
                    icon={Clock}
                    title="Sem atividade no período"
                    description="Nenhuma movimentação registrada no período selecionado."
                  />
                ) : (
                  <div className="divide-y divide-surface-3">
                    {data.recent_activity.map((item) => (
                      <div key={item.id} className="flex flex-col gap-1 py-2.5 first:pt-0 last:pb-0 sm:flex-row sm:items-start sm:justify-between">
                        <div className="min-w-0">
                          <div className="flex flex-wrap items-center gap-1.5">
                            <Badge
                              variant={
                                item.type === 'agent_run'
                                  ? 'primary'
                                  : item.type === 'task_completed'
                                    ? 'success'
                                    : item.type === 'finance_transaction'
                                      ? 'warning'
                                      : 'neutral'
                              }
                            >
                              {item.type === 'agent_run'
                                ? 'Agente'
                                : item.type === 'task_completed'
                                  ? 'Entrega'
                                  : item.type === 'finance_transaction'
                                    ? 'Financeiro'
                                    : 'Card'}
                            </Badge>
                            {item.link ? (
                              <Link to={item.link} className="text-sm font-medium text-foreground hover:text-primary">
                                {item.title}
                              </Link>
                            ) : (
                              <span className="text-sm font-medium text-foreground">{item.title}</span>
                            )}
                          </div>
                          {(item.actor || item.subtitle) && (
                            <p className="mt-0.5 text-xs text-muted">
                              {item.actor ? `${item.actor}` : ''}
                              {item.actor && item.subtitle ? ' · ' : ''}
                              {item.subtitle ?? ''}
                            </p>
                          )}
                        </div>
                        <span className="text-xs text-muted shrink-0 tabular-nums">
                          {formatDateTime(item.occurred_at)}
                        </span>
                      </div>
                    ))}
                  </div>
                )}
              </CardContent>
            </Card>
          </section>
        </>
      )}
    </div>
  )
}
