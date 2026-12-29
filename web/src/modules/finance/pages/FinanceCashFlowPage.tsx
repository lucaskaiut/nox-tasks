import { useMemo, useState } from 'react'
import {
  AlertTriangle,
  ArrowDownRight,
  ArrowUpRight,
  Landmark,
  TrendingUp,
  Wallet,
} from 'lucide-react'
import {
  Badge,
  Card,
  CardContent,
  CardHeader,
  DataTable,
  EmptyState,
  Input,
  Loading,
  Page,
  PageContent,
  PageHeader,
  type Column,
} from '@/shared/design-system'
import { FilterPanel, FilterRow } from '@/shared/mobile'
import { formatCurrency, formatDate, toLocalIsoDate } from '@/shared/utils/format'
import { useCashFlowReport } from '../hooks/useFinance'
import type { CashFlowReport } from '../types/finance.types'

function getCurrentMonthRange(): { start: string; end: string } {
  const now = new Date()
  const start = new Date(now.getFullYear(), now.getMonth(), 1)
  const end = new Date(now.getFullYear(), now.getMonth() + 1, 0)
  return { start: toLocalIsoDate(start), end: toLocalIsoDate(end) }
}

export default function FinanceCashFlowPage() {
  const initialRange = useMemo(() => getCurrentMonthRange(), [])
  const [startDate, setStartDate] = useState(initialRange.start)
  const [endDate, setEndDate] = useState(initialRange.end)

  const report = useCashFlowReport({ start_date: startDate, end_date: endDate })
  const data = report.data

  const categoryColumns: Array<Column<CashFlowReport['by_category'][number]>> = [
    {
      key: 'category',
      header: 'Categoria',
      render: (row) => <span className="font-medium text-foreground">{row.category_name}</span>,
    },
    {
      key: 'type',
      header: 'Tipo',
      render: (row) =>
        row.type === 'income' ? (
          <Badge variant="success">Receita</Badge>
        ) : (
          <Badge variant="danger">Despesa</Badge>
        ),
    },
    {
      key: 'count',
      header: 'Lançamentos',
      className: 'text-right tabular-nums',
      render: (row) => <span className="text-muted">{row.count}</span>,
    },
    {
      key: 'total',
      header: 'Total realizado',
      className: 'text-right tabular-nums',
      render: (row) => (
        <span className={row.type === 'income' ? 'font-medium text-success' : 'font-medium text-danger'}>
          {formatCurrency(row.total)}
        </span>
      ),
    },
  ]

  return (
    <Page>
      <PageHeader
        title="Fluxo de caixa"
        description="Acompanhe saldos consolidados, previsto × realizado e títulos vencidos."
        actions={
          <div className="flex flex-wrap items-center gap-2">
            <Input
              type="date"
              aria-label="Data inicial"
              value={startDate}
              onChange={(e) => setStartDate(e.target.value)}
              className="w-40"
            />
            <span className="text-xs text-muted">até</span>
            <Input
              type="date"
              aria-label="Data final"
              value={endDate}
              onChange={(e) => setEndDate(e.target.value)}
              className="w-40"
            />
          </div>
        }
      />

      <PageContent>
        <FilterPanel desktop={null} label={`${formatDate(startDate)} – ${formatDate(endDate)}`}>
          <FilterRow label="Data inicial">
            <Input type="date" value={startDate} onChange={(e) => setStartDate(e.target.value)} />
          </FilterRow>
          <FilterRow label="Data final">
            <Input type="date" value={endDate} onChange={(e) => setEndDate(e.target.value)} />
          </FilterRow>
        </FilterPanel>
        {report.isLoading ? (
          <Loading />
        ) : !data ? (
          <Card>
            <EmptyState
              icon={Wallet}
              title="Sem dados de fluxo de caixa"
              description="Não foi possível carregar o relatório para o período selecionado."
            />
          </Card>
        ) : (
          <div className="space-y-4 sm:space-y-6">
            {/* KPIs principais */}
            <div className="grid gap-3 max-md:grid-cols-2 max-md:[&>:first-child]:col-span-2 max-md:[&>:last-child]:col-span-2 sm:grid-cols-2 sm:gap-4 lg:grid-cols-4">
              <Card>
                <CardContent className="p-5">
                  <div className="flex items-center justify-between text-xs font-medium text-muted">
                    <span>Saldo consolidado</span>
                    <Landmark className="size-4 text-primary" />
                  </div>
                  <p className="mt-2 text-2xl font-semibold max-md:mt-1 max-md:text-xl tabular-nums text-foreground">
                    {formatCurrency(data.consolidated_balance)}
                  </p>
                  <p className="mt-1 text-xs text-muted">
                    {data.accounts.length} {data.accounts.length === 1 ? 'conta ativa' : 'contas ativas'}
                  </p>
                </CardContent>
              </Card>

              <Card>
                <CardContent className="p-5">
                  <div className="flex items-center justify-between text-xs font-medium text-muted">
                    <span>Resultado realizado</span>
                    <TrendingUp className="size-4 text-success" />
                  </div>
                  <p
                    className={`mt-2 text-2xl font-semibold max-md:mt-1 max-md:text-xl tabular-nums ${
                      data.realized.net >= 0 ? 'text-success' : 'text-danger'
                    }`}
                  >
                    {formatCurrency(data.realized.net)}
                  </p>
                  <div className="mt-1 flex items-center gap-3 text-xs text-muted tabular-nums max-md:flex-col max-md:items-start max-md:gap-0.5">
                    <span className="inline-flex items-center gap-0.5 text-success">
                      <ArrowUpRight className="size-3.5" />
                      {formatCurrency(data.realized.income)}
                    </span>
                    <span className="inline-flex items-center gap-0.5 text-danger">
                      <ArrowDownRight className="size-3.5" />
                      {formatCurrency(data.realized.expense)}
                    </span>
                  </div>
                </CardContent>
              </Card>

              <Card>
                <CardContent className="p-5">
                  <div className="flex items-center justify-between text-xs font-medium text-muted">
                    <span>Resultado previsto</span>
                    <Wallet className="size-4 text-primary" />
                  </div>
                  <p
                    className={`mt-2 text-2xl font-semibold max-md:mt-1 max-md:text-xl tabular-nums ${
                      data.projected.net >= 0 ? 'text-foreground' : 'text-danger'
                    }`}
                  >
                    {formatCurrency(data.projected.net)}
                  </p>
                  <div className="mt-1 flex items-center gap-3 text-xs text-muted tabular-nums max-md:flex-col max-md:items-start max-md:gap-0.5">
                    <span className="inline-flex items-center gap-0.5 text-success">
                      <ArrowUpRight className="size-3.5" />
                      {formatCurrency(data.projected.income)}
                    </span>
                    <span className="inline-flex items-center gap-0.5 text-danger">
                      <ArrowDownRight className="size-3.5" />
                      {formatCurrency(data.projected.expense)}
                    </span>
                  </div>
                </CardContent>
              </Card>

              <Card>
                <CardContent className="p-5">
                  <div className="flex items-center justify-between text-xs font-medium text-muted">
                    <span>Títulos vencidos</span>
                    <AlertTriangle className="size-4 text-warning" />
                  </div>
                  <div className="mt-2 space-y-1 text-sm tabular-nums">
                    <div className="flex items-center justify-between">
                      <span className="text-muted">A receber ({data.overdue.receivable_count})</span>
                      <span className="font-semibold text-warning">
                        {formatCurrency(data.overdue.receivable)}
                      </span>
                    </div>
                    <div className="flex items-center justify-between">
                      <span className="text-muted">A pagar ({data.overdue.payable_count})</span>
                      <span className="font-semibold text-danger">
                        {formatCurrency(data.overdue.payable)}
                      </span>
                    </div>
                  </div>
                </CardContent>
              </Card>
            </div>

            {/* Saldos por conta */}
            <Card>
              <CardHeader
                title="Saldos por conta ativa"
                description="Saldo inicial somado aos lançamentos liquidados em cada conta."
              />
              <CardContent>
                {data.accounts.length === 0 ? (
                  <p className="text-sm text-muted">Nenhuma conta ativa cadastrada.</p>
                ) : (
                  <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    {data.accounts.map((acc) => (
                      <div
                        key={acc.id}
                        className="flex items-center justify-between rounded-lg bg-surface-2 px-4 py-3"
                      >
                        <div className="min-w-0">
                          <p className="truncate text-sm font-medium text-foreground">{acc.name}</p>
                          <p className="text-xs text-muted uppercase">{acc.currency}</p>
                        </div>
                        <span
                          className={`text-sm font-semibold tabular-nums ${
                            acc.current_balance >= 0 ? 'text-foreground' : 'text-danger'
                          }`}
                        >
                          {formatCurrency(acc.current_balance)}
                        </span>
                      </div>
                    ))}
                  </div>
                )}
              </CardContent>
            </Card>

            {/* Realizado por categoria */}
            <Card>
              <CardHeader
                title="Realizado por categoria"
                description="Distribuição dos lançamentos liquidados no período."
              />
              <CardContent className="p-0">
                <DataTable
                  rows={data.by_category}
                  columns={categoryColumns}
                  rowKey={(row) => `${row.category_id ?? 'none'}-${row.type}`}
                  emptyState={
                    <EmptyState
                      icon={Wallet}
                      title="Nenhum lançamento liquidado no período"
                      description="Liquide contas a pagar ou receber para visualizar o detalhamento por categoria."
                    />
                  }
                />
              </CardContent>
            </Card>
          </div>
        )}
      </PageContent>
    </Page>
  )
}
