import { useState, type ReactNode } from 'react'
import { useNavigate } from 'react-router'
import { ChevronRight, EllipsisVertical } from 'lucide-react'
import { ActionSheet } from '@/shared/mobile/ActionSheet'
import { visibleActions, type AppAction } from '@/shared/mobile/types'
import { useIsMobile } from '@/shared/mobile/useIsMobile'
import { cn } from '@/shared/utils/cn'
import { Button, ButtonLink } from './Button'
import { Card } from './Card'
import { Skeleton } from './Skeleton'

export interface Column<T> {
  key: string
  header: ReactNode
  render: (row: T) => ReactNode
  className?: string
  /**
   * Papel na lista do modo aplicativo. Padrão: 1ª coluna = `title`, demais = `meta`.
   * `aside` fica à direita do título; `label` mostra "Cabeçalho: valor".
   */
  mobile?: 'title' | 'aside' | 'meta' | 'label' | 'hidden'
}

export interface DataTableProps<T> {
  columns: Array<Column<T>>
  rows: T[]
  rowKey: (row: T) => string | number
  /** Ações da linha: ícones na tabela, action sheet no modo aplicativo. */
  rowActions?: (row: T) => AppAction[]
  /** Nome da linha: título do action sheet e contexto dos botões para leitores de tela. */
  rowLabel?: (row: T) => string
  /** Toque na linha (modo aplicativo). Sem isso, tocar abre as ações. */
  rowTo?: (row: T) => string
  onRowPress?: (row: T) => void
  loading?: boolean
  skeletonRows?: number
  emptyState?: ReactNode
  caption?: string
}

export function DataTable<T>(props: DataTableProps<T>) {
  return useIsMobile() ? <MobileList {...props} /> : <Table {...props} />
}

function MobileList<T>({
  columns,
  rows,
  rowKey,
  rowActions,
  rowLabel,
  rowTo,
  onRowPress,
  loading = false,
  skeletonRows = 6,
  emptyState,
  caption,
}: DataTableProps<T>) {
  const navigate = useNavigate()
  const [selected, setSelected] = useState<T | null>(null)
  const role = (column: Column<T>, index: number) => column.mobile ?? (index === 0 ? 'title' : 'meta')
  const byRole = (...roles: string[]) => columns.filter((column, index) => roles.includes(role(column, index)))
  const titles = byRole('title')
  const asides = byRole('aside')
  const metas = byRole('meta', 'label')

  if (!loading && rows.length === 0) return emptyState ? <Card className="overflow-hidden">{emptyState}</Card> : null

  return (
    <>
      <ul aria-label={caption} aria-busy={loading || undefined} className="app-card divide-y divide-border overflow-hidden rounded-xl bg-surface shadow-card">
        {loading
          ? Array.from({ length: skeletonRows }, (_, index) => (
              <li key={index} className="space-y-2.5 px-4 py-4">
                <Skeleton className="h-4 w-3/5" />
                <Skeleton className="h-3.5 w-2/5" />
              </li>
            ))
          : rows.map((row) => {
              const actions = visibleActions(rowActions?.(row))
              const press = rowTo ? () => navigate(rowTo(row)) : onRowPress ? () => onRowPress(row) : actions.length ? () => setSelected(row) : undefined
              const label = rowLabel?.(row)

              return (
                <li
                  key={rowKey(row)}
                  onClick={(event) => {
                    // Links e botões dentro da linha têm o próprio destino.
                    if (press && !(event.target as HTMLElement).closest('a, button, input, select, label')) press()
                  }}
                  className={cn('relative flex min-h-16 items-center gap-2 py-3 pl-4', press && 'active:bg-surface-2', actions.length || rowTo || onRowPress ? 'pr-1' : 'pr-4')}
                >
                  <div className="min-w-0 flex-1 text-[15.5px]">
                    <div className="flex items-start justify-between gap-3">
                      <div className="min-w-0 flex-1">{titles.map((column) => <div key={column.key}>{column.render(row)}</div>)}</div>
                      {asides.length > 0 && (
                        <div className="shrink-0 text-right tabular-nums">{asides.map((column) => <div key={column.key}>{column.render(row)}</div>)}</div>
                      )}
                    </div>
                    {metas.length > 0 && (
                      <div className="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1.5 text-[14px] text-muted">
                        {metas.map((column) => (
                          <div key={column.key} className="flex max-w-full min-w-0 items-center gap-1">
                            {role(column, columns.indexOf(column)) === 'label' && <span>{column.header}:</span>}
                            <div className="min-w-0 truncate">{column.render(row)}</div>
                          </div>
                        ))}
                      </div>
                    )}
                  </div>
                  {actions.length > 0 ? (
                    <button
                      type="button"
                      aria-haspopup="menu"
                      aria-label={label ? `Ações de ${label}` : 'Ações'}
                      onClick={() => setSelected(row)}
                      className="flex size-11 shrink-0 items-center justify-center rounded-full text-muted active:bg-surface-3"
                    >
                      <EllipsisVertical className="size-5" />
                    </button>
                  ) : (
                    (rowTo || onRowPress) && <ChevronRight className="mr-2 size-4.5 shrink-0 text-subtle" aria-hidden="true" />
                  )}
                </li>
              )
            })}
      </ul>
      <ActionSheet
        open={selected !== null}
        onClose={() => setSelected(null)}
        title={selected ? rowLabel?.(selected) : undefined}
        actions={selected ? (rowActions?.(selected) ?? []) : []}
      />
    </>
  )
}

function RowActions({ actions, label }: { actions: AppAction[]; label?: string }) {
  return (
    <div className="flex items-center justify-end gap-1">
      {visibleActions(actions).map((action) => {
        const name = label ? `${action.label}: ${label}` : action.label

        return action.to ? (
          <ButtonLink key={action.label} to={action.to} variant="ghost" size="sm" aria-label={name} title={action.label}>
            <action.icon className="size-4" />
          </ButtonLink>
        ) : (
          <Button
            key={action.label}
            variant="ghost"
            size="sm"
            disabled={action.disabled}
            onClick={action.onSelect}
            aria-label={name}
            title={action.label}
            className={cn(action.danger && 'text-danger hover:bg-danger-soft hover:text-danger')}
          >
            <action.icon className="size-4" />
          </Button>
        )
      })}
    </div>
  )
}

function Table<T>({ columns, rows, rowKey, rowActions, rowLabel, loading = false, skeletonRows = 5, emptyState, caption }: DataTableProps<T>) {
  const showEmpty = !loading && rows.length === 0

  return (
    <Card className="overflow-hidden">
      <div className="overflow-x-auto">
        <table className="min-w-full text-sm">
          {caption && <caption className="sr-only">{caption}</caption>}
          <thead>
            <tr className="bg-surface-2/60 text-left text-xs tracking-wide text-muted uppercase">
              {columns.map((column) => (
                <th key={column.key} scope="col" className={cn('px-5 py-3 font-medium', column.className)}>
                  {column.header}
                </th>
              ))}
              {rowActions && (
                <th scope="col" className="w-24 px-5 py-3 text-right font-medium">
                  <span className="sr-only">Ações</span>
                </th>
              )}
            </tr>
          </thead>
          <tbody>
            {loading
              ? Array.from({ length: skeletonRows }).map((_, index) => (
                  <tr key={index} className="shadow-[inset_0_1px_0_var(--app-surface-2)]">
                    {columns.map((column) => (
                      <td key={column.key} className="px-5 py-4">
                        <Skeleton className="h-4 w-full max-w-40" />
                      </td>
                    ))}
                    {rowActions && <td className="px-5 py-4" />}
                  </tr>
                ))
              : rows.map((row) => (
                  <tr
                    key={rowKey(row)}
                    className="shadow-[inset_0_1px_0_var(--app-surface-2)] transition-colors hover:bg-surface-2/40"
                  >
                    {columns.map((column) => (
                      <td key={column.key} className={cn('px-5 py-3.5 align-middle', column.className)}>
                        {column.render(row)}
                      </td>
                    ))}
                    {rowActions && (
                      <td className="px-5 py-3.5 text-right align-middle">
                        <RowActions actions={rowActions(row)} label={rowLabel?.(row)} />
                      </td>
                    )}
                  </tr>
                ))}
          </tbody>
        </table>
      </div>
      {showEmpty && emptyState}
    </Card>
  )
}
