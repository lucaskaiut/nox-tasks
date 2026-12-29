import { Link } from 'react-router'
import { ArrowLeft, BarChart3, CheckCircle2, DollarSign, TrendingUp, Users } from 'lucide-react'
import {
  Badge,
  Button,
  Card,
  CardContent,
  CardHeader,
  DataTable,
  EmptyState,
  Page,
  PageContent,
  PageHeader,
  Skeleton,
  type Column,
} from '@/shared/design-system'
import { formatCurrency, formatPercent } from '@/shared/utils/format'
import { useCrmFunnelReport } from '../hooks/useCrm'
import {
  CRM_STAGE_OUTCOME_LABEL,
  getCrmColorHex,
  type CrmFunnelStageStat,
} from '../types/crm.types'

export default function CrmFunnelReportPage() {
  const reportQuery = useCrmFunnelReport()
  const report = reportQuery.data

  const columns: Array<Column<CrmFunnelStageStat>> = [
    {
      key: 'name',
      header: 'Etapa',
      render: (stage) => (
        <div className="flex items-center gap-2.5">
          <span
            className="size-2.5 shrink-0 rounded-full"
            style={{ backgroundColor: getCrmColorHex(stage.color) }}
            aria-hidden="true"
          />
          <span className="font-medium text-foreground">{stage.name}</span>
        </div>
      ),
    },
    {
      key: 'outcome',
      header: 'Resultado',
      render: (stage) => (
        <Badge
          variant={
            stage.outcome === 'won'
              ? 'success'
              : stage.outcome === 'lost'
                ? 'danger'
                : undefined
          }
        >
          {CRM_STAGE_OUTCOME_LABEL[stage.outcome]}
        </Badge>
      ),
    },
    {
      key: 'leads_count',
      header: 'Leads',
      className: 'text-right tabular-nums',
      render: (stage) => <span className="font-semibold text-foreground">{stage.leads_count}</span>,
    },
    {
      key: 'share_rate',
      header: 'Participação',
      className: 'text-right tabular-nums',
      render: (stage) => <span className="text-muted">{formatPercent(stage.share_rate)}</span>,
    },
    {
      key: 'total_value',
      header: 'Valor total',
      className: 'text-right tabular-nums',
      render: (stage) => (
        <span className="font-semibold text-foreground">{formatCurrency(stage.total_value)}</span>
      ),
    },
  ]

  return (
    <Page>
      <PageHeader
        title="Relatório de funil"
        description="Leads, valor em pipeline e taxa de conversão por etapa do CRM."
        actions={
          <Link to="/crm">
            <Button variant="secondary">
              <ArrowLeft className="size-4" />
              Voltar ao funil
            </Button>
          </Link>
        }
      />

      <PageContent>
        {reportQuery.isLoading ? (
          <div className="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
            {[1, 2, 3, 4].map((i) => (
              <Skeleton key={i} className="h-28 rounded-2xl" />
            ))}
          </div>
        ) : !report ? (
          <EmptyState
            icon={BarChart3}
            title="Relatório indisponível"
            description="Não foi possível carregar os dados do funil."
          />
        ) : (
          <div className="space-y-4 sm:space-y-6">
            {/* KPIs */}
            <div className="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
              <Card>
                <CardContent>
                  <div className="flex items-center justify-between text-xs font-medium text-muted">
                    <span>Total de leads</span>
                    <Users className="size-4" aria-hidden="true" />
                  </div>
                  <p className="mt-2 text-2xl font-bold max-sm:text-[19px] tabular-nums text-foreground">
                    {report.summary.total_leads}
                  </p>
                  <p className="mt-1 text-xs text-muted">
                    {report.summary.open_leads} em aberto · {report.summary.lost_leads} {report.summary.lost_leads === 1 ? 'perdido' : 'perdidos'}
                  </p>
                </CardContent>
              </Card>

              <Card>
                <CardContent>
                  <div className="flex items-center justify-between text-xs font-medium text-muted">
                    <span>Valor em pipeline</span>
                    <DollarSign className="size-4" aria-hidden="true" />
                  </div>
                  <p className="mt-2 text-2xl font-bold max-sm:text-[19px] tabular-nums text-foreground">
                    {formatCurrency(report.summary.pipeline_value)}
                  </p>
                  <p className="mt-1 text-xs text-muted">Leads em aberto e qualificados</p>
                </CardContent>
              </Card>

              <Card>
                <CardContent>
                  <div className="flex items-center justify-between text-xs font-medium text-muted">
                    <span>Valor ganho</span>
                    <CheckCircle2 className="size-4 text-success" aria-hidden="true" />
                  </div>
                  <p className="mt-2 text-2xl font-bold max-sm:text-[19px] tabular-nums text-success">
                    {formatCurrency(report.summary.won_value)}
                  </p>
                  <p className="mt-1 text-xs text-muted">
                    {report.summary.won_leads} {report.summary.won_leads === 1 ? 'ganho' : 'ganhos'} · {report.summary.converted_leads} {report.summary.converted_leads === 1 ? 'convertido' : 'convertidos'}
                  </p>
                </CardContent>
              </Card>

              <Card>
                <CardContent>
                  <div className="flex items-center justify-between text-xs font-medium text-muted">
                    <span>Taxa de conversão</span>
                    <TrendingUp className="size-4 text-primary" aria-hidden="true" />
                  </div>
                  <p className="mt-2 text-2xl font-bold max-sm:text-[19px] tabular-nums text-foreground">
                    {formatPercent(report.summary.conversion_rate)}
                  </p>
                  <p className="mt-1 text-xs text-muted">Ganhos sobre o total de leads</p>
                </CardContent>
              </Card>
            </div>

            {/* Barras do funil */}
            {report.stages.length > 0 && (
              <Card>
                <CardHeader title="Distribuição por etapa" />
                <CardContent>
                  <div className="space-y-3">
                    {report.stages.map((stage) => (
                      <div key={stage.stage_id} className="space-y-1">
                        <div className="flex items-center justify-between text-sm">
                          <span className="font-medium text-foreground">{stage.name}</span>
                          <span className="tabular-nums text-xs text-muted">
                            {stage.leads_count} lead(s) · {formatCurrency(stage.total_value)} (
                            {formatPercent(stage.share_rate)})
                          </span>
                        </div>
                        <div className="h-2.5 w-full overflow-hidden rounded-full bg-surface-2">
                          <div
                            className="h-full rounded-full transition-all"
                            style={{
                              width: `${Math.max(stage.share_rate, stage.leads_count > 0 ? 4 : 0)}%`,
                              backgroundColor: getCrmColorHex(stage.color),
                            }}
                          />
                        </div>
                      </div>
                    ))}
                  </div>
                </CardContent>
              </Card>
            )}

            {/* Tabela detalhada */}
            <DataTable
              rows={report.stages}
              columns={columns}
              rowKey={(stage) => stage.stage_id}
              emptyState={
                <EmptyState
                  icon={BarChart3}
                  title="Nenhuma etapa no funil"
                  description="Configure etapas no CRM para acompanhar a conversão."
                />
              }
            />
          </div>
        )}
      </PageContent>
    </Page>
  )
}
