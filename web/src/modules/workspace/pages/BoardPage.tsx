import { useState } from 'react'
import { Link } from 'react-router'
import { closestCenter, DndContext, KeyboardSensor, MouseSensor, TouchSensor, useSensor, useSensors, type DragEndEvent } from '@dnd-kit/core'
import { arrayMove, SortableContext, sortableKeyboardCoordinates, useSortable, verticalListSortingStrategy } from '@dnd-kit/sortable'
import { CSS } from '@dnd-kit/utilities'
import { ArrowLeft, Check, ChevronRight, GripVertical, Pencil, Plus, Settings2, Trash2 } from 'lucide-react'
import { FilterPanel, FilterRow, MobileHeader, useIsMobile, useScreenState } from '@/shared/mobile'
import { cn } from '@/shared/utils/cn'
import { Permission } from '@/shared/constants/permissions'
import { Button, ButtonLink, Confirm, Dot, ErrorBlock, Field, IconButton, LoadingBlock, PageHeader, Panel, Segmented, SelectInput, Sheet, TextArea, TextInput } from '../ui'
import { useMoveTask } from '../hooks/useMoveTask'
import { useBoard, useBoardConfig, useProfile, useProjects, useWsMutation } from '../hooks/useWorkspace'
import { COLUMN_COLORS, COLUMN_KINDS } from '../lib/format'
import type { BoardColumn, ColumnKind } from '../lib/types'
import { wsApi } from '../services/workspace.api'
import { BoardColumnSkeleton, KanbanBoard } from '../components/KanbanBoard'
import { TaskFormSheet } from '../components/TaskForm'

/**
 * Quadro Kanban geral: um único quadro com as tarefas de todos os projetos
 * visíveis ao usuário. O filtro por projeto apenas restringe a visão.
 */
export default function BoardPage() {
  const { canManage, can, isClient } = useProfile()
  const isMobile = useIsMobile()
  const [project, setProject] = useScreenState('project', '')
  const [scope, setScope] = useScreenState<'all' | 'me'>('scope', 'all')
  const [newTaskColumn, setNewTaskColumn] = useState<string | null>(null)

  const params: Record<string, unknown> = {}
  if (project) params.project = project
  if (scope === 'me') params.assignee = 'me'

  const board = useBoard(params)
  const projects = useProjects({ per_page: 100 })
  const move = useMoveTask()

  const clearFilters = () => {
    setProject('')
    setScope('all')
  }

  if (board.isLoading) {
    return (
      <div className="ws-rise flex h-[calc(100dvh-176px)] min-h-[420px] flex-col md:h-[calc(100dvh-128px)]">
        <div className="mb-3 flex h-9 items-center gap-3 max-md:hidden">
          <span className="h-5 w-40 animate-pulse rounded bg-ws-line" />
          <span className="h-3 w-16 animate-pulse rounded bg-ws-line" />
        </div>
        <BoardColumnSkeleton />
      </div>
    )
  }
  if (board.isError || !board.data) return <ErrorBlock message="Não foi possível carregar o quadro." onRetry={() => board.refetch()} />

  const selected = projects.data?.data.find((item) => item.id === project)
  const canMove = canManage(Permission.TASK_MOVE)
  const canAdd = Boolean(selected) && !selected?.is_archived && can(Permission.TASK_CREATE) && canMove
  const filterActive = Boolean(project) || scope === 'me'
  const filterEmpty = board.data.tasks.length === 0 && filterActive

  return (
    // Ocupa a altura útil da viewport (descontados cabeçalho e respiros do layout)
    // para que cada coluna tenha altura fixa e role internamente.
    <div className="ws-rise flex flex-col md:h-[calc(100dvh-128px)] md:min-h-[420px]">
      {isMobile && (
        <>
          <MobileHeader
            title={board.data.board.name}
            primary={{
              label: isClient ? 'Nova solicitação' : 'Nova tarefa',
              icon: Plus,
              onSelect: () => setNewTaskColumn(''),
              hidden: !can(Permission.TASK_CREATE) || selected?.is_archived,
            }}
            menu={[{ label: 'Configurar quadro', icon: Settings2, to: '/w/board/settings', hidden: !canManage(Permission.BOARD_MANAGE) }]}
          />
          <div className="flex items-start gap-2">
            {!isClient && (
              <div className="min-w-0 flex-1">
                <Segmented
                  label="Responsável"
                  value={scope}
                  onChange={setScope}
                  options={[
                    { value: 'all', label: 'Todas' },
                    { value: 'me', label: 'Minhas' },
                  ]}
                />
              </div>
            )}
            <FilterPanel desktop={null} active={project ? 1 : 0} onClear={() => setProject('')}>
              <FilterRow label="Projeto">
                <SelectInput aria-label="Projeto" value={project} onChange={(e) => setProject(e.target.value)}>
                  <option value="">Todos os projetos</option>
                  {projects.data?.data.map((item) => (
                    <option key={item.id} value={item.id}>
                      {item.name}
                    </option>
                  ))}
                </SelectInput>
              </FilterRow>
            </FilterPanel>
          </div>
          {!canMove && <p className="mb-2 text-[12px] text-ws-ink-3">Somente leitura</p>}
        </>
      )}
      <div className="sticky top-0 z-20 mb-3 hidden md:flex min-h-9 shrink-0 flex-wrap items-center gap-x-3 gap-y-2 bg-ws-canvas/95 py-0.5 backdrop-blur-sm md:flex-nowrap">
        <h1 className="max-w-[min(100%,18rem)] truncate text-[18px] leading-tight font-semibold tracking-[-0.01em] text-ws-ink md:max-w-xs">
          {board.data.board.name}
        </h1>
        <span className="ws-mono shrink-0 text-[12px] text-ws-ink-3">{board.data.tasks.length} tarefa(s)</span>
        <div className="flex min-w-0 flex-1 flex-wrap items-center gap-2 md:flex-nowrap md:justify-end">
          <SelectInput aria-label="Filtrar por projeto" value={project} onChange={(e) => setProject(e.target.value)} className="h-8 w-auto min-w-44 max-w-full">
            <option value="">Todos os projetos</option>
            {projects.data?.data.map((item) => (
              <option key={item.id} value={item.id}>
                {item.name}
              </option>
            ))}
          </SelectInput>
          {!isClient && (
            <Segmented
              label="Responsável"
              value={scope}
              onChange={setScope}
              options={[
                { value: 'all', label: 'Todas' },
                { value: 'me', label: 'Minhas' },
              ]}
            />
          )}
          {!canMove && <span className="shrink-0 text-[12px] text-ws-ink-3">Somente leitura</span>}
          {canMove && !canAdd && can(Permission.TASK_CREATE) && (
            <span className="shrink-0 text-[12px] text-ws-ink-3">Selecione um projeto para criar</span>
          )}
          {canManage(Permission.BOARD_MANAGE) && (
            <ButtonLink to="/w/board/settings" icon={<Settings2 className="size-3.5" />} className="shrink-0">
              Configurar
            </ButtonLink>
          )}
        </div>
      </div>

      {filterEmpty ? (
        <div className="mb-3 rounded-ws bg-ws-panel px-4 py-3 text-[13px] text-ws-ink-2 shadow-ws-sm">
          <p className="font-medium text-ws-ink">Nenhuma tarefa neste filtro</p>
          <button type="button" onClick={clearFilters} className="mt-1 text-[12.5px] text-ws-accent underline-offset-2 hover:underline">
            Limpar filtro
          </button>
        </div>
      ) : null}

      <KanbanBoard
        columns={board.data.board.columns ?? []}
        tasks={board.data.tasks}
        canMove={canMove}
        showProject={!project}
        className="min-h-0 flex-1 md:pb-2"
        onMove={(id, columnId, afterId) => move.mutate({ id, columnId, afterId })}
        onAdd={canAdd ? (columnId) => setNewTaskColumn(canManage(Permission.TASK_UPDATE) ? columnId : '') : undefined}
      />

      <TaskFormSheet
        open={newTaskColumn !== null}
        onClose={() => setNewTaskColumn(null)}
        projectId={project || undefined}
        columns={board.data.board.columns}
        defaultColumnId={newTaskColumn || undefined}
      />
    </div>
  )
}

function ColumnRow({ column, onDelete }: { column: BoardColumn; onDelete: (column: BoardColumn) => void }) {
  const { attributes, listeners, setNodeRef, transform, transition, isDragging } = useSortable({ id: column.id })
  const [name, setName] = useState(column.name)
  const update = useWsMutation((body: Record<string, unknown>) => wsApi.board.updateColumn(column.id, body))
  const isMobile = useIsMobile()
  const [open, setOpen] = useState(false)
  const saveName = () => name.trim() && name.trim() !== column.name && update.mutate({ name: name.trim() })

  if (isMobile) {
    return (
      <li
        ref={setNodeRef}
        style={{ transform: CSS.Transform.toString(transform), transition }}
        className={cn('flex items-center border-b border-ws-line bg-ws-panel last:border-b-0', isDragging && 'relative z-10 rounded-ws shadow-ws-pop')}
      >
        <button type="button" className="flex h-15 w-11 shrink-0 touch-none items-center justify-center text-ws-ink-3" aria-label={`Reordenar ${column.name}`} {...attributes} {...listeners}>
          <GripVertical className="size-5" />
        </button>
        <button type="button" onClick={() => setOpen(true)} className="flex min-h-15 min-w-0 flex-1 items-center gap-3 pr-3 text-left active:bg-ws-hover">
          <Dot color={column.color} className="size-3" />
          <span className="min-w-0 flex-1">
            <span className="block truncate text-[16px] font-medium text-ws-ink">{column.name}</span>
            <span className="block text-[13.5px] text-ws-ink-3">{COLUMN_KINDS.find((kind) => kind.value === column.kind)?.label}</span>
          </span>
          <ChevronRight className="size-4.5 shrink-0 text-ws-ink-3" aria-hidden="true" />
        </button>
        <Sheet
          open={open}
          onClose={() => {
            saveName()
            setOpen(false)
          }}
          title="Editar coluna"
          guard={false}
          footer={
            <Button
              variant="primary"
              onClick={() => {
                saveName()
                setOpen(false)
              }}
            >
              Concluir
            </Button>
          }
        >
          <div className="flex flex-col gap-5">
            <Field label="Nome" htmlFor={`col-${column.id}`}>
              <TextInput id={`col-${column.id}`} value={name} onChange={(e) => setName(e.target.value)} />
            </Field>
            <Field label="Tipo" hint={COLUMN_KINDS.find((kind) => kind.value === column.kind)?.hint}>
              <SelectInput aria-label="Tipo da coluna" value={column.kind} onChange={(e) => update.mutate({ kind: e.target.value as ColumnKind })}>
                {COLUMN_KINDS.map((kind) => (
                  <option key={kind.value} value={kind.value}>
                    {kind.label}
                  </option>
                ))}
              </SelectInput>
            </Field>
            <div>
              <p className="mb-1 text-[14px] text-ws-ink-2">Cor</p>
              <div className="grid grid-cols-6 gap-1" role="radiogroup" aria-label="Cor">
                {COLUMN_COLORS.map((color) => (
                  <button
                    key={color}
                    type="button"
                    role="radio"
                    aria-checked={column.color === color}
                    aria-label={`Cor ${color}`}
                    onClick={() => update.mutate({ color })}
                    className="flex h-12 items-center justify-center"
                  >
                    <span className="flex size-8 items-center justify-center rounded-full text-white" style={{ background: color }}>
                      {column.color === color && <Check className="size-4.5" aria-hidden="true" />}
                    </span>
                  </button>
                ))}
              </div>
            </div>
            <button
              type="button"
              onClick={() => {
                setOpen(false)
                onDelete(column)
              }}
              className="flex min-h-12 items-center gap-3 text-[16px] font-medium text-ws-danger"
            >
              <Trash2 className="size-5" aria-hidden="true" />
              Excluir coluna
            </button>
          </div>
        </Sheet>
      </li>
    )
  }

  return (
    <li
      ref={setNodeRef}
      style={{ transform: CSS.Transform.toString(transform), transition }}
      className={cn('grid items-center gap-3 rounded-ws-sm bg-ws-panel px-3 py-2.5 grid-cols-[auto_minmax(0,1fr)_200px_auto_auto]', isDragging && 'relative z-10 rounded-ws shadow-ws-pop')}
    >
      <button type="button" className="cursor-grab touch-none text-ws-ink-3 hover:text-ws-ink" aria-label={`Reordenar ${column.name}`} {...attributes} {...listeners}>
        <GripVertical className="size-4" />
      </button>
      <div className="flex items-center gap-2">
        <Dot color={column.color} className="size-3" />
        <TextInput
          value={name}
          onChange={(e) => setName(e.target.value)}
          onBlur={saveName}
          aria-label="Nome da coluna"
          className="h-8 bg-transparent shadow-none hover:bg-ws-sunken hover:shadow-none"
        />
      </div>
      <SelectInput
        aria-label="Tipo da coluna"
        value={column.kind}
        onChange={(e) => update.mutate({ kind: e.target.value as ColumnKind })}
        className="h-8"
      >
        {COLUMN_KINDS.map((kind) => (
          <option key={kind.value} value={kind.value}>
            {kind.label}
          </option>
        ))}
      </SelectInput>
      <div className="flex gap-1" role="radiogroup" aria-label="Cor">
        {COLUMN_COLORS.map((color) => (
          <button
            key={color}
            type="button"
            role="radio"
            aria-checked={column.color === color}
            aria-label={`Cor ${color}`}
            onClick={() => update.mutate({ color })}
            className={cn('size-4 rounded-full transition-transform', column.color === color ? 'scale-125 shadow-ws-sm' : 'opacity-70 hover:opacity-100')}
            style={{ background: color }}
          />
        ))}
      </div>
      <IconButton label={`Excluir coluna ${column.name}`} onClick={() => onDelete(column)}>
        <Trash2 className="size-3.5" />
      </IconButton>
    </li>
  )
}

/** Configuração do quadro geral: nome, colunas, cores e significado de cada etapa. */
export function BoardSettingsPage() {
  const board = useBoardConfig()
  const [order, setOrder] = useState<string[] | null>(null)
  const [deleting, setDeleting] = useState<BoardColumn | null>(null)
  const [moveTo, setMoveTo] = useState('')
  const [details, setDetails] = useState<{ name: string; description: string } | null>(null)

  const add = useWsMutation((body: { name: string; kind: ColumnKind }) => wsApi.board.addColumn(body), 'Coluna criada')
  const [draft, setDraft] = useState<{ name: string; kind: ColumnKind } | null>(null)
  const reorder = useWsMutation((args: { columnId: string; position: number }) => wsApi.board.moveColumn(args.columnId, args.position))
  const removeColumn = useWsMutation((args: { columnId: string; moveTo?: string }) => wsApi.board.removeColumn(args.columnId, args.moveTo), 'Coluna removida')
  const updateBoard = useWsMutation((body: Record<string, unknown>) => wsApi.board.update(body), 'Quadro atualizado')

  const sensors = useSensors(
    useSensor(MouseSensor, { activationConstraint: { distance: 4 } }),
    useSensor(TouchSensor, { activationConstraint: { delay: 180, tolerance: 6 } }),
    useSensor(KeyboardSensor, { coordinateGetter: sortableKeyboardCoordinates }),
  )

  if (board.isLoading) return <LoadingBlock />
  if (board.isError || !board.data) return <ErrorBlock message="Não foi possível carregar o quadro." onRetry={() => board.refetch()} />

  const info = board.data
  const columns = info.columns ?? []
  const ids = order ?? columns.map((c) => c.id)
  const byId = new Map(columns.map((c) => [c.id, c]))

  const onDragEnd = async ({ active, over }: DragEndEvent) => {
    if (!over || active.id === over.id) return
    const next = arrayMove(ids, ids.indexOf(String(active.id)), ids.indexOf(String(over.id)))
    setOrder(next)
    try {
      await reorder.mutateAsync({ columnId: String(active.id), position: next.indexOf(String(active.id)) })
    } finally {
      setOrder(null)
    }
  }

  return (
    <div className="ws-rise">
      <Link to="/w/board" className="mb-3 hidden items-center gap-1.5 text-[12.5px] text-ws-ink-2 hover:text-ws-ink md:inline-flex">
        <ArrowLeft className="size-3.5" />
        Voltar ao quadro
      </Link>
      <PageHeader
        eyebrow="Configuração do quadro"
        title={info.name}
        description={info.description ?? 'Quadro único, compartilhado por todos os projetos. As colunas valem para todas as tarefas.'}
        primary={{ label: 'Nova coluna', icon: Plus, onSelect: () => setDraft({ name: '', kind: 'open' }) }}
        menu={[{ label: 'Editar nome e descrição', icon: Pencil, onSelect: () => setDetails({ name: info.name, description: info.description ?? '' }) }]}
        actions={<Button onClick={() => setDetails({ name: info.name, description: info.description ?? '' })}>Editar nome e descrição</Button>}
      />

      <Panel
        eyebrow="Fluxo"
        title="Colunas"
        bodyClassName="p-1.5 pt-0"
        actions={
          <Button size="sm" className="max-md:hidden" icon={<Plus className="size-3.5" />} loading={add.isPending} onClick={() => add.mutate({ name: 'Nova coluna', kind: 'open' })}>
            Coluna
          </Button>
        }
      >
        <DndContext sensors={sensors} collisionDetection={closestCenter} onDragEnd={onDragEnd}>
          <SortableContext items={ids} strategy={verticalListSortingStrategy}>
            <ul>
              {ids.map((columnId) => {
                const column = byId.get(columnId)
                return column ? <ColumnRow key={column.id} column={column} onDelete={setDeleting} /> : null
              })}
            </ul>
          </SortableContext>
        </DndContext>
      </Panel>

      <dl className="mt-4 grid gap-3 text-[12.5px] max-md:hidden sm:grid-cols-2 lg:grid-cols-4">
        {COLUMN_KINDS.map((kind) => (
          <div key={kind.value} className="rounded-ws bg-ws-panel px-3 py-2.5 shadow-ws-sm">
            <dt className="font-medium text-ws-ink">{kind.label}</dt>
            <dd className="text-ws-ink-3">{kind.hint}</dd>
          </div>
        ))}
      </dl>

      <Confirm
        open={Boolean(deleting)}
        destructive
        title={`Excluir a coluna "${deleting?.name}"?`}
        description="Se houver tarefas nela, escolha para onde movê-las."
        confirmLabel="Excluir coluna"
        loading={removeColumn.isPending}
        onClose={() => {
          setDeleting(null)
          setMoveTo('')
        }}
        onConfirm={async () => {
          await removeColumn.mutateAsync({ columnId: deleting!.id, moveTo: moveTo || undefined })
          setDeleting(null)
          setMoveTo('')
        }}
      >
        <Field label="Mover tarefas para">
          <SelectInput value={moveTo} onChange={(e) => setMoveTo(e.target.value)}>
            <option value="">(a coluna está vazia)</option>
            {columns
              .filter((c) => c.id !== deleting?.id)
              .map((c) => (
                <option key={c.id} value={c.id}>
                  {c.name}
                </option>
              ))}
          </SelectInput>
        </Field>
      </Confirm>

      <Sheet
        open={Boolean(draft)}
        onClose={() => setDraft(null)}
        title="Nova coluna"
        footer={
          <Button
            variant="primary"
            loading={add.isPending}
            disabled={!draft?.name.trim()}
            onClick={async () => {
              await add.mutateAsync({ name: draft!.name.trim(), kind: draft!.kind })
              setDraft(null)
            }}
          >
            Criar coluna
          </Button>
        }
      >
        {draft && (
          <div className="flex flex-col gap-4">
            <Field label="Nome" htmlFor="col-new-name">
              <TextInput id="col-new-name" value={draft.name} onChange={(e) => setDraft({ ...draft, name: e.target.value })} />
            </Field>
            <Field label="Tipo" hint={COLUMN_KINDS.find((kind) => kind.value === draft.kind)?.hint}>
              <SelectInput aria-label="Tipo da coluna" value={draft.kind} onChange={(e) => setDraft({ ...draft, kind: e.target.value as ColumnKind })}>
                {COLUMN_KINDS.map((kind) => (
                  <option key={kind.value} value={kind.value}>
                    {kind.label}
                  </option>
                ))}
              </SelectInput>
            </Field>
          </div>
        )}
      </Sheet>

      <Sheet
        open={Boolean(details)}
        onClose={() => setDetails(null)}
        title="Editar quadro"
        footer={
          <Button
            variant="primary"
            loading={updateBoard.isPending}
            onClick={async () => {
              await updateBoard.mutateAsync({ name: details!.name, description: details!.description || null })
              setDetails(null)
            }}
          >
            Salvar
          </Button>
        }
      >
        {details && (
          <div className="flex flex-col gap-4">
            <Field label="Nome" htmlFor="bd-name">
              <TextInput id="bd-name" value={details.name} onChange={(e) => setDetails({ ...details, name: e.target.value })} />
            </Field>
            <Field label="Descrição" htmlFor="bd-desc">
              <TextArea id="bd-desc" value={details.description} onChange={(e) => setDetails({ ...details, description: e.target.value })} />
            </Field>
          </div>
        )}
      </Sheet>
    </div>
  )
}
