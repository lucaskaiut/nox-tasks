import { useState } from 'react'
import { CreditCard, Pencil, Plus, Power } from 'lucide-react'
import {
  Badge,
  ButtonLink,
  ConfirmDialog,
  DataTable,
  EmptyState,
  Page,
  PageContent,
  PageHeader,
  type Column,
} from '@/shared/design-system'
import { Permission } from '@/shared/constants/permissions'
import { usePermissions } from '@/shared/hooks/usePermissions'
import { formatCurrency, formatDate } from '@/shared/utils/format'
import type { Plan } from '@/shared/types/models'
import { useDeactivatePlan, usePlansQuery } from '../hooks/useBilling'

const unitLabel: Record<Plan['recurrence_unit'], [string, string]> = {
  days: ['dia', 'dias'],
  weeks: ['semana', 'semanas'],
  months: ['mês', 'meses'],
  years: ['ano', 'anos'],
}

function recurrenceLabel(value: number, unit: Plan['recurrence_unit']): string {
  return `A cada ${value} ${unitLabel[unit][value === 1 ? 0 : 1]}`
}

export default function PlansListPage() {
  const query = usePlansQuery()
  const deactivate = useDeactivatePlan()
  const { can } = usePermissions()
  const [planToDeactivate, setPlanToDeactivate] = useState<Plan | null>(null)

  const columns: Array<Column<Plan>> = [
    {
      key: 'name',
      header: 'Plano',
      render: (plan) => (
        <div>
          <span className="font-medium text-foreground">{plan.name}</span>
          {plan.description && (
            <span className="mt-0.5 block max-w-72 truncate text-xs text-muted">
              {plan.description}
            </span>
          )}
        </div>
      ),
    },
    {
      key: 'price',
      header: 'Preço',
      mobile: 'aside',
      render: (plan) => formatCurrency(plan.price),
    },
    {
      key: 'recurrence',
      header: 'Recorrência',
      render: (plan) => recurrenceLabel(plan.recurrence_value, plan.recurrence_unit),
    },
    {
      key: 'trial',
      header: 'Trial',
      render: (plan) =>
        plan.free_trial_days > 0 ? `${plan.free_trial_days} dias de teste` : 'Sem teste',
    },
    {
      key: 'status',
      header: 'Status',
      render: (plan) =>
        plan.active ? <Badge variant="success" className="max-md:hidden">Ativo</Badge> : <Badge>Inativo</Badge>,
    },
    {
      key: 'created_at',
      header: 'Criado em',
      mobile: 'hidden',
      render: (plan) => (
        <span className="text-muted">{formatDate(plan.created_at)}</span>
      ),
    },
  ]

  return (
    <Page>
      <PageHeader
        title="Planos"
        description="Gerencie os planos de assinatura oferecidos às empresas do grupo."
        primary={{ label: 'Novo plano', icon: Plus, to: '/billing/plans/create', hidden: !can(Permission.PLAN_CREATE) }}
      />

      <PageContent>
        <DataTable
          columns={columns}
          rows={query.data ?? []}
          rowKey={(plan) => plan.id}
          rowLabel={(plan) => plan.name}
          rowTo={can(Permission.PLAN_UPDATE) ? (plan) => `/billing/plans/${plan.id}/edit` : undefined}
          rowActions={(plan) => [
            { label: 'Editar', icon: Pencil, to: `/billing/plans/${plan.id}/edit`, hidden: !can(Permission.PLAN_UPDATE) },
            {
              label: 'Inativar',
              icon: Power,
              danger: true,
              onSelect: () => setPlanToDeactivate(plan),
              hidden: !can(Permission.PLAN_DELETE) || !plan.active,
            },
          ]}
          loading={query.isPending}
          emptyState={
            <EmptyState
              icon={CreditCard}
              title="Nenhum plano cadastrado"
              description="Crie o primeiro plano para começar a cobrar assinaturas."
              action={
                can(Permission.PLAN_CREATE) ? (
                  <ButtonLink to="/billing/plans/create">Criar plano</ButtonLink>
                ) : undefined
              }
            />
          }
        />
      </PageContent>

      <ConfirmDialog
        open={Boolean(planToDeactivate)}
        onClose={() => setPlanToDeactivate(null)}
        title="Inativar plano"
        description={`O plano "${planToDeactivate?.name}" deixará de aparecer no catálogo.`}
        confirmLabel="Inativar"
        variant="danger"
        loading={deactivate.isPending}
        onConfirm={() => {
          if (!planToDeactivate) return
          deactivate.mutate(planToDeactivate.id, {
            onSettled: () => setPlanToDeactivate(null),
          })
        }}
      />
    </Page>
  )
}
