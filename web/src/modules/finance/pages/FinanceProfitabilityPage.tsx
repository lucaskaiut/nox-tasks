import { useState } from 'react'
import { BarChart3 } from 'lucide-react'
import {
  Badge,
  Card,
  CardContent,
  CardHeader,
  DataTable,
  EmptyState,
  FilterBar,
  Input,
  Loading,
  Page,
  PageContent,
  PageHeader,
  Select,
  type Column,
} from '@/shared/design-system'
import { formatCurrency } from '@/shared/utils/format'
import { useProfitabilityReport } from '../hooks/useFinance'
import type {
  ProfitabilityClientRow,
  ProfitabilityProjectRow,
} from '../types/finance.types'

const SCOPE_OPTIONS = [
  { value: 'paid', label: 'Apenas liquidados' },
  { value: 'all', label: 'Liquidados + pendentes' },
]

function renderMarginPercent(value: number | null) {
  if (value === null) return <span className="text-muted">—</span>
  const variant = value >= 30 ? 'success' : value >= 0 ? 'warning' : 'danger'
  return <Badge variant={variant}>{value.toFixed(1)}%</Badge>
}

export default function FinanceProfitabilityPage() {
  const [startDate, setStartDate] = useState('')
  const [endDate, setEndDate] = useState('')
  const [scope, setScope] = useState<'paid' | 'all'>('paid')

  const report = useProfitabilityReport({
    start_date: startDate || undefined,
    end_date: endDate || undefined,
    scope,
  })

  const clientColumns: Array<Column<ProfitabilityClientRow>> = [
    {
      key: 'client',
      header: 'Cliente',
      render: (row) => <span className="font-medium text-foreground">{row.client_name}</span>,
    },
    {
      key: 'count',
      header: 'Lançamentos',
      className: 'text-right tabular-nums',
      render: (row) => <span className="text-muted">{row.transactions_count}</span>,
    },
    {
      key: 'revenue',
      header: 'Receita',
      className: 'text-right tabular-nums',
      render: (row) => <span className="text-success">{formatCurrency(row.revenue)}</span>,
    },
    {
      key: 'cost',
      header: 'Custo',
      className: 'text-right tabular-nums',
      render: (row) => <span className="text-danger">{formatCurrency(row.cost)}</span>,
    },
    {
      key: 'margin',
      header: 'Margem',
      className: 'text-right tabular-nums',
      render: (row) => (
        <span className={`font-semibold ${row.margin >= 0 ? 'text-foreground' : 'text-danger'}`}>
          {formatCurrency(row.margin)}
        </span>
      ),
    },
    {
      key: 'margin_percent',
      header: 'Margem %',
      className: 'text-right',
      render: (row) => renderMarginPercent(row.margin_percent),
    },
  ]

  const projectColumns: Array<Column<ProfitabilityProjectRow>> = [
    {
      key: 'project',
      header: 'Projeto',
      render: (row) => (
        <div>
          <span className="block font-medium text-foreground">{row.project_name}</span>
          {row.client_name && (
            <span className="text-xs text-muted">{row.client_name}</span>
          )}
        </div>
      ),
    },
    {
      key: 'count',
      header: 'Lançamentos',
      className: 'text-right tabular-nums',
      render: (row) => <span className="text-muted">{row.transactions_count}</span>,
    },
    {
      key: 'revenue',
      header: 'Receita',
      className: 'text-right tabular-nums',
      render: (row) => <span className="text-success">{formatCurrency(row.revenue)}</span>,
    },
    {
      key: 'cost',
      header: 'Custo',
      className: 'text-right tabular-nums',
      render: (row) => <span className="text-danger">{formatCurrency(row.cost)}</span>,
    },
    {
      key: 'margin',
      header: 'Margem',
      className: 'text-right tabular-nums',
      render: (row) => (
        <span className={`font-semibold ${row.margin >= 0 ? 'text-foreground' : 'text-danger'}`}>
          {formatCurrency(row.margin)}
        </span>
      ),
    },
    {
      key: 'margin_percent',
      header: 'Margem %',
      className: 'text-right',
      render: (row) => renderMarginPercent(row.margin_percent),
    },
  ]

  return (
    <Page>
      <PageHeader
        title="Rentabilidade"
        description="Receitas, custos e margem líquida consolidados por cliente e por projeto."
      />

      <PageContent>
        <div className="space-y-6">
          <FilterBar>
            <div className="w-52">
              <Select
                value={scope}
                onChange={(e) => setScope(e.target.value as 'paid' | 'all')}
                options={SCOPE_OPTIONS}
              />
            </div>
            <Input
              type="date"
              aria-label="Data inicial"
              value={startDate}
              onChange={(e) => setStartDate(e.target.value)}
              className="w-40"
            />
            <Input
              type="date"
              aria-label="Data final"
              value={endDate}
              onChange={(e) => setEndDate(e.target.value)}
              className="w-40"
            />
          </FilterBar>

          {report.isLoading ? (
            <Loading />
          ) : (
            <>
              <Card>
                <CardHeader
                  title="Por cliente"
                  description="Lançamentos vinculados diretamente a clientes."
                />
                <CardContent className="p-0">
                  <DataTable
                    rows={report.data?.by_client ?? []}
                    columns={clientColumns}
                    rowKey={(row) => row.client_id}
                    emptyState={
                      <EmptyState
                        icon={BarChart3}
                        title="Sem dados por cliente"
                        description="Vincule lançamentos a clientes para acompanhar a margem por cliente."
                      />
                    }
                  />
                </CardContent>
              </Card>

              <Card>
                <CardHeader
                  title="Por projeto"
                  description="Lançamentos vinculados a projetos específicos."
                />
                <CardContent className="p-0">
                  <DataTable
                    rows={report.data?.by_project ?? []}
                    columns={projectColumns}
                    rowKey={(row) => row.project_id}
                    emptyState={
                      <EmptyState
                        icon={BarChart3}
                        title="Sem dados por projeto"
                        description="Vincule lançamentos a projetos para acompanhar a margem por projeto."
                      />
                    }
                  />
                </CardContent>
              </Card>
            </>
          )}
        </div>
      </PageContent>
    </Page>
  )
}
