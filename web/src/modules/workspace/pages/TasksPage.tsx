import { useState } from 'react'
import { useSearchParams } from 'react-router'
import { ListChecks, Plus, Search } from 'lucide-react'
import { Permission } from '@/shared/constants/permissions'
import { useDebounce } from '@/shared/hooks/useDebounce'
import { FilterPanel, FilterRow, useIsMobile, useScreenState } from '@/shared/mobile'
import { cn } from '@/shared/utils/cn'
import { Button, Empty, ErrorBlock, LoadingBlock, PageHeader, SelectInput, TextInput } from '../ui'
import { TaskFormSheet } from '../components/TaskForm'
import { TaskRow, TaskTableHead } from '../components/TaskRow'
import { useClients, useMembers, useProfile, useProjects, useTasks } from '../hooks/useWorkspace'
import { PRIORITIES } from '../lib/format'
import { Pager } from './parts/Pager'

const STATES = [
  { value: 'open', label: 'Em aberto' },
  { value: 'waiting', label: 'Aguardando retorno' },
  { value: 'publishing', label: 'Aguardando publicação' },
  { value: 'done', label: 'Concluídas' },
  { value: 'closed', label: 'Encerradas' },
  { value: 'all', label: 'Todas' },
]

export default function TasksPage() {
  const { isClient, can } = useProfile()
  const isMobile = useIsMobile()
  const [params, setParams] = useSearchParams()
  const [creating, setCreating] = useState(false)
  const [search, setSearch] = useScreenState('search', params.get('search') ?? '')
  const debounced = useDebounce(search, 300)
  const state = params.get('state') ?? 'open'

  const filters = {
    search: debounced || undefined,
    project: params.get('project') || undefined,
    client: params.get('client') || undefined,
    assignee: params.get('assignee') || undefined,
    priority: params.get('priority')?.split(',').filter(Boolean),
    state: state === 'all' ? undefined : state,
    overdue: params.get('overdue') === '1' ? 1 : undefined,
    visibility: params.get('visibility') || undefined,
    sort: params.get('sort') || 'due_at',
    direction: params.get('sort') === 'priority' ? 'desc' : 'asc',
    page: Number(params.get('page') ?? 1),
    per_page: 25,
  }

  const tasks = useTasks(filters)
  const projects = useProjects({ per_page: 100, archived: 'include' })
  const clients = useClients({ per_page: 100 }, !isClient)
  const members = useMembers(!isClient)

  const set = (key: string, value: string) => setMany({ [key]: value })

  const setMany = (values: Record<string, string>) => {
    const next = new URLSearchParams(params)
    for (const [key, value] of Object.entries(values)) {
      if (value) next.set(key, value)
      else next.delete(key)
    }
    next.delete('page')
    setParams(next, { replace: true })
  }

  const quick = [
    { label: 'Todas', active: !filters.assignee && !filters.overdue, apply: () => setMany({ assignee: '', overdue: '' }) },
    ...(isClient ? [] : [{ label: 'Comigo', active: filters.assignee === 'me', apply: () => set('assignee', 'me') }]),
    { label: 'Atrasadas', active: Boolean(filters.overdue), apply: () => set('overdue', '1') },
  ]

  const quickFilters = (
    <div className="app-scroll-x mb-3 flex flex-wrap items-center gap-1 max-md:-mx-4 max-md:flex-nowrap max-md:gap-2 max-md:overflow-x-auto max-md:px-4 max-md:py-1">
      {quick.map((item) => (
        <button
          key={item.label}
          type="button"
          onClick={item.apply}
          className={cn(
            'h-7 shrink-0 rounded-full px-3 text-[12.5px] transition-colors max-md:h-10 max-md:px-4',
            item.active ? 'bg-ws-ink text-ws-canvas shadow-ws-sm' : 'bg-ws-panel text-ws-ink-2 shadow-ws-xs hover:text-ws-ink',
          )}
        >
          {item.label}
        </button>
      ))}
    </div>
  )

  return (
    <div className="ws-rise">
      <PageHeader
        eyebrow={isClient ? 'Área do cliente' : 'Execução'}
        title="Tarefas"
        description="Filtre por projeto, cliente, responsável, prioridade e status."
        primary={{ label: isClient ? 'Nova solicitação' : 'Nova tarefa', icon: Plus, onSelect: () => setCreating(true), hidden: !can(Permission.TASK_CREATE) }}
        actions={
          can(Permission.TASK_CREATE) && (
            <Button variant="primary" icon={<Plus className="size-3.5" />} onClick={() => setCreating(true)}>
              {isClient ? 'Nova solicitação' : 'Nova tarefa'}
            </Button>
          )
        }
      />

      <TaskFormSheet
        open={creating}
        onClose={() => setCreating(false)}
        defaultProjectId={projects.data?.data.find((p) => p.id === filters.project && !p.is_archived)?.id}
      />

      {!isMobile && quickFilters}

      <FilterPanel
        search={{ value: search, onChange: setSearch, placeholder: 'Buscar tarefa' }}
        active={[state !== 'open', filters.project, filters.client, filters.assignee && filters.assignee !== 'me', filters.priority?.length].filter(Boolean).length}
        onClear={() => setMany({ state: '', project: '', client: '', assignee: '', priority: '' })}
        desktop={
      <div className="mb-4 flex flex-wrap gap-2">
        <div className="relative col-span-2 md:w-64">
          <Search className="absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-ws-ink-3" aria-hidden="true" />
          <TextInput value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Buscar em títulos e descrições…" className="pl-8" aria-label="Buscar tarefas" />
        </div>
        <SelectInput aria-label="Status" value={state} onChange={(e) => set('state', e.target.value)} className="md:w-40">
          {STATES.map((s) => (
            <option key={s.value} value={s.value}>
              {s.label}
            </option>
          ))}
        </SelectInput>
        <SelectInput aria-label="Projeto" value={filters.project ?? ''} onChange={(e) => set('project', e.target.value)} className="md:w-48">
          <option value="">Todos os projetos</option>
          {projects.data?.data.map((p) => (
            <option key={p.id} value={p.id}>
              {p.name}
            </option>
          ))}
        </SelectInput>
        {!isClient && (
          <>
            <SelectInput aria-label="Cliente" value={filters.client ?? ''} onChange={(e) => set('client', e.target.value)} className="md:w-44">
              <option value="">Todos os clientes</option>
              {clients.data?.data.map((c) => (
                <option key={c.id} value={c.id}>
                  {c.name}
                </option>
              ))}
            </SelectInput>
            <SelectInput aria-label="Responsável" value={filters.assignee ?? ''} onChange={(e) => set('assignee', e.target.value)} className="md:w-44">
              <option value="">Qualquer responsável</option>
              <option value="me">Eu</option>
              <option value="none">Sem responsável</option>
              {members.data?.data.map((m) => (
                <option key={m.id} value={m.id}>
                  {m.name}
                </option>
              ))}
            </SelectInput>
          </>
        )}
        <SelectInput aria-label="Prioridade" value={params.get('priority') ?? ''} onChange={(e) => set('priority', e.target.value)} className="md:w-36">
          <option value="">Prioridade</option>
          <option value="urgent,high">Urgente + alta</option>
          {PRIORITIES.map((p) => (
            <option key={p.value} value={p.value}>
              {p.label}
            </option>
          ))}
        </SelectInput>
        <SelectInput aria-label="Ordenar" value={filters.sort} onChange={(e) => set('sort', e.target.value)} className="md:w-40">
          <option value="due_at">Ordenar: prazo</option>
          <option value="priority">Ordenar: prioridade</option>
          <option value="updated_at">Ordenar: atualização</option>
          <option value="created_at">Ordenar: criação</option>
        </SelectInput>
      </div>
        }
      >
<FilterRow label="Status">
<SelectInput aria-label="Status" value={state} onChange={(e) => set('state', e.target.value)}>
          {STATES.map((s) => (
            <option key={s.value} value={s.value}>
              {s.label}
            </option>
          ))}
        </SelectInput>
</FilterRow>
<FilterRow label="Projeto">
<SelectInput aria-label="Projeto" value={filters.project ?? ''} onChange={(e) => set('project', e.target.value)}>
          <option value="">Todos os projetos</option>
          {projects.data?.data.map((p) => (
            <option key={p.id} value={p.id}>
              {p.name}
            </option>
          ))}
        </SelectInput>
</FilterRow>
{!isClient && (
<FilterRow label="Cliente">
<SelectInput aria-label="Cliente" value={filters.client ?? ''} onChange={(e) => set('client', e.target.value)}>
              <option value="">Todos os clientes</option>
              {clients.data?.data.map((c) => (
                <option key={c.id} value={c.id}>
                  {c.name}
                </option>
              ))}
            </SelectInput>
</FilterRow>
)}
{!isClient && (
<FilterRow label="Responsável">
<SelectInput aria-label="Responsável" value={filters.assignee ?? ''} onChange={(e) => set('assignee', e.target.value)}>
              <option value="">Qualquer responsável</option>
              <option value="me">Eu</option>
              <option value="none">Sem responsável</option>
              {members.data?.data.map((m) => (
                <option key={m.id} value={m.id}>
                  {m.name}
                </option>
              ))}
            </SelectInput>
</FilterRow>
)}
<FilterRow label="Prioridade">
<SelectInput aria-label="Prioridade" value={params.get('priority') ?? ''} onChange={(e) => set('priority', e.target.value)}>
          <option value="">Prioridade</option>
          <option value="urgent,high">Urgente + alta</option>
          {PRIORITIES.map((p) => (
            <option key={p.value} value={p.value}>
              {p.label}
            </option>
          ))}
        </SelectInput>
</FilterRow>
<FilterRow label="Ordenar">
<SelectInput aria-label="Ordenar" value={filters.sort} onChange={(e) => set('sort', e.target.value)}>
          <option value="due_at">Ordenar: prazo</option>
          <option value="priority">Ordenar: prioridade</option>
          <option value="updated_at">Ordenar: atualização</option>
          <option value="created_at">Ordenar: criação</option>
        </SelectInput>
</FilterRow>
      </FilterPanel>

      {isMobile && quickFilters}

      {tasks.isLoading ? (
        <LoadingBlock rows={8} />
      ) : tasks.isError ? (
        <ErrorBlock message="Não foi possível carregar as tarefas." onRetry={() => tasks.refetch()} />
      ) : tasks.data?.data.length ? (
        <>
          <div className="rounded-ws bg-ws-panel p-1.5 shadow-ws max-md:overflow-hidden max-md:rounded-ws-lg max-md:p-0 max-md:shadow-ws-xs">
            <TaskTableHead />
            {tasks.data.data.map((task) => (
              <TaskRow key={task.id} task={task} showVisibility={!isClient} />
            ))}
          </div>
          <Pager meta={tasks.data.meta} onPage={(page) => set('page', String(page))} />
        </>
      ) : (
        <Empty icon={ListChecks} title="Nenhuma tarefa encontrada" description="Ajuste os filtros para ver outras tarefas." />
      )}
    </div>
  )
}
