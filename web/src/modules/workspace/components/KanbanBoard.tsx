import { memo, useEffect, useMemo, useRef, useState } from 'react'
import {
  closestCorners,
  DndContext,
  DragOverlay,
  KeyboardSensor,
  MouseSensor,
  TouchSensor,
  useDroppable,
  useSensor,
  useSensors,
  type DragEndEvent,
  type DragOverEvent,
  type DragStartEvent,
} from '@dnd-kit/core'
import { arrayMove, SortableContext, sortableKeyboardCoordinates, useSortable, verticalListSortingStrategy } from '@dnd-kit/sortable'
import { CSS } from '@dnd-kit/utilities'
import { ArrowLeftRight, Lock, Plus } from 'lucide-react'
import { useNavigate } from 'react-router'
import { LaneTabs, MoveSheet, useFillHeight, useIsMobile } from '@/shared/mobile'
import { cn } from '@/shared/utils/cn'
import { Dot, IconButton, Initials } from '../ui'
import { useCardFlip } from '../hooks/useCardFlip'
import type { BoardColumn, Task } from '../lib/types'
import { columnEmptyCopy } from '../lib/boardVisual'
import { DueMark, PriorityMark, Tags, TaskSignals } from './TaskBits'

type Lanes = Record<string, string[]>

function buildLanes(columns: BoardColumn[], tasks: Task[]): Lanes {
  const lanes: Lanes = Object.fromEntries(columns.map((column) => [column.id, [] as string[]]))
  ;[...tasks]
    .sort((a, b) => a.position - b.position)
    .forEach((task) => {
      const lane = task.status?.id
      if (lane && lanes[lane]) lanes[lane].push(task.id)
    })

  return lanes
}

function laneOf(lanes: Lanes, id: string): string | undefined {
  if (id in lanes) return id

  return Object.keys(lanes).find((lane) => lanes[lane].includes(id))
}

/**
 * Kanban configurável. A movimentação é otimista: o card fica onde foi solto
 * e `onMove` (ver `useMoveTask`) atualiza `tasks` na hora, desfazendo em caso
 * de erro da API.
 */
export function KanbanBoard({
  columns,
  tasks,
  canMove,
  onMove,
  onAdd,
  showProject = false,
  className,
}: {
  columns: BoardColumn[]
  tasks: Task[]
  canMove: boolean
  /**
   * afterId: tarefa logo acima na coluna exibida (null = topo). A ordem é
   * global por coluna; em visões filtradas o índice exibido não basta.
   */
  onMove: (taskId: string, columnId: string, afterId: string | null) => void
  onAdd?: (columnId: string) => void
  showProject?: boolean
  /** Classes extras do contêiner; com altura limitada, cada coluna rola internamente. */
  className?: string
}) {
  const [lanes, setLanes] = useState<Lanes>(() => buildLanes(columns, tasks))
  const [activeId, setActiveId] = useState<string | null>(null)
  const origin = useRef<{ lane: string; index: number } | null>(null)
  const scrollerRef = useRef<HTMLDivElement>(null)
  const boardRef = useRef<HTMLDivElement>(null)
  const isMobile = useIsMobile()
  const fillHeight = useFillHeight(boardRef, isMobile)
  const [moving, setMoving] = useState<Task | null>(null)

  // Espelha o arraste em andamento para o efeito abaixo e para a animação.
  const dragging = useRef<string | null>(null)
  // Card cuja posição já é animada pelo DragOverlay (inclusive ao soltar).
  const overlaid = useRef<string | null>(null)
  const capture = useCardFlip(scrollerRef, lanes, overlaid)

  // Não depende de activeId: ao soltar, reconstruir a partir de `tasks` ainda
  // sem o movimento faria o card voltar por um instante.
  useEffect(() => {
    if (dragging.current) return
    // Já solto: se a API recusar, a volta deste card também é animada.
    overlaid.current = null
    capture()
    setLanes(buildLanes(columns, tasks))
  }, [columns, tasks, capture])

  const resetLanes = () => {
    capture()
    setLanes(buildLanes(columns, tasks))
  }

  const byId = useMemo(() => new Map(tasks.map((task) => [task.id, task])), [tasks])
  const counts = useMemo(
    () => Object.fromEntries(columns.map((column) => [column.id, (lanes[column.id] ?? []).length])),
    [columns, lanes],
  )

  const sensors = useSensors(
    // Mouse e toque separados: o PointerSensor também capturaria o toque e impediria a rolagem.
    useSensor(MouseSensor, { activationConstraint: { distance: 6 } }),
    useSensor(TouchSensor, { activationConstraint: { delay: 260, tolerance: 8 } }),
    useSensor(KeyboardSensor, { coordinateGetter: sortableKeyboardCoordinates }),
  )

  const onDragStart = ({ active }: DragStartEvent) => {
    const id = String(active.id)
    const lane = laneOf(lanes, id)
    origin.current = lane ? { lane, index: lanes[lane].indexOf(id) } : null
    dragging.current = id
    overlaid.current = id
    setActiveId(id)
  }

  const onDragOver = ({ active, over }: DragOverEvent) => {
    if (!over) return
    const id = String(active.id)
    const from = laneOf(lanes, id)
    const to = laneOf(lanes, String(over.id))
    if (!from || !to || from === to) return

    capture()
    setLanes((current) => {
      if (current[to].includes(id)) return current
      const target = [...current[to]]
      const overIndex = target.indexOf(String(over.id))
      target.splice(overIndex >= 0 ? overIndex : target.length, 0, id)

      return { ...current, [from]: current[from].filter((item) => item !== id), [to]: target }
    })
  }

  const onDragEnd = ({ active, over }: DragEndEvent) => {
    const id = String(active.id)
    const start = origin.current
    setActiveId(null)
    dragging.current = null
    origin.current = null
    const lane = laneOf(lanes, id)
    if (!over || !start || !lane) return resetLanes()

    let next = lanes
    const overIndex = lanes[lane].indexOf(String(over.id))
    const currentIndex = lanes[lane].indexOf(id)
    if (overIndex >= 0 && overIndex !== currentIndex) {
      next = { ...lanes, [lane]: arrayMove(lanes[lane], currentIndex, overIndex) }
      capture()
      setLanes(next)
    }

    const index = next[lane].indexOf(id)
    if (lane === start.lane && index === start.index) return resetLanes()

    onMove(id, lane, index > 0 ? next[lane][index - 1] : null)
  }

  const active = activeId ? byId.get(activeId) : undefined
  const allowAdd = Boolean(onAdd) && canMove

  return (
    <DndContext
      sensors={sensors}
      collisionDetection={closestCorners}
      onDragStart={canMove ? onDragStart : undefined}
      onDragOver={canMove ? onDragOver : undefined}
      onDragEnd={canMove ? onDragEnd : undefined}
      onDragCancel={() => {
        setActiveId(null)
        dragging.current = null
        origin.current = null
        resetLanes()
      }}
    >
      <div ref={boardRef} data-fill style={{ height: fillHeight }} className={cn('flex min-h-0 flex-1 flex-col', className, 'max-md:flex-none')}>
        <LaneTabs
          aria-label="Colunas do quadro"
          className="md:hidden"
          scroller={scrollerRef}
          lanes={columns.map((column) => ({ id: column.id, label: column.name, color: column.color, count: counts[column.id] ?? 0 }))}
        />

        <div
          ref={scrollerRef}
          className={cn(
            'ws-scroll-x -mx-4 flex min-h-0 flex-1 gap-3 overflow-x-auto px-4 pb-3 md:mx-0 md:px-0 md:pb-4',
            // O encaixe brigaria com a rolagem automática durante o arraste.
            !activeId && 'max-md:snap-x max-md:snap-mandatory',
          )}
        >
          {columns.map((column) => (
            <Lane
              key={column.id}
              column={column}
              ids={lanes[column.id] ?? []}
              byId={byId}
              canMove={canMove}
              onAdd={allowAdd ? onAdd : undefined}
              showProject={showProject}
              onMoveRequest={isMobile && canMove ? setMoving : undefined}
            />
          ))}
        </div>
      </div>
      <DragOverlay dropAnimation={{ duration: 200, easing: 'cubic-bezier(0.2, 0, 0, 1)' }}>
        {active ? <Card task={active} dragging showProject={showProject} /> : null}
      </DragOverlay>
      <MoveSheet
        open={moving !== null}
        onClose={() => setMoving(null)}
        itemName={moving?.title}
        lanes={columns.map((column) => ({ id: column.id, label: column.name, color: column.color }))}
        currentId={moving?.status?.id}
        onMove={(columnId) => moving && onMove(moving.id, columnId, null)}
      />
    </DndContext>
  )
}

function Lane({
  column,
  ids,
  byId,
  canMove,
  onAdd,
  showProject,
  onMoveRequest,
}: {
  column: BoardColumn
  ids: string[]
  byId: Map<string, Task>
  canMove: boolean
  onAdd?: (columnId: string) => void
  showProject: boolean
  onMoveRequest?: (task: Task) => void
}) {
  const { setNodeRef, isOver } = useDroppable({ id: column.id })
  const closed = column.kind === 'done' || column.kind === 'cancelled'
  const empty = columnEmptyCopy(canMove)

  return (
    <section
      aria-label={`Coluna ${column.name}`}
      data-column-id={column.id}
      className={cn(
        'relative flex min-h-0 w-[min(calc(100vw-48px),384px)] shrink-0 snap-center flex-col overflow-hidden rounded-ws-lg bg-ws-sunken transition-colors duration-100 md:w-[300px]',
        isOver && 'bg-ws-accent-tint',
        closed && 'opacity-90',
      )}
    >
      <span aria-hidden="true" className="absolute inset-y-0 left-0 w-[3px]" style={{ background: column.color }} />
      <header className="flex items-center gap-2 py-3 pr-3 pl-3.5 max-md:sr-only">
        <Dot color={column.color} />
        <h3
          className={cn('flex-1 truncate text-[12.5px] font-medium text-ws-ink', closed && 'text-ws-ink-2')}
          title={`${column.name} · ${column.kind_label}`}
        >
          {column.name}
        </h3>
        <span className="ws-mono text-[11px] text-ws-ink-3">{ids.length}</span>
        {onAdd && !closed && (
          <IconButton label={`Nova tarefa em ${column.name}`} className="size-6" onClick={() => onAdd(column.id)}>
            <Plus className="size-3.5" />
          </IconButton>
        )}
      </header>
      <SortableContext id={column.id} items={ids} strategy={verticalListSortingStrategy}>
        <div ref={setNodeRef} className="ws-scroll-y flex min-h-24 flex-1 flex-col gap-2 overflow-y-auto p-2 pl-2.5 max-md:overscroll-y-contain max-md:p-3 max-md:pb-24">
          {ids.map((id) => {
            const task = byId.get(id)

            return task ? <SortableCard key={id} task={task} disabled={!canMove} showProject={showProject} onMoveRequest={onMoveRequest} /> : null
          })}
          {ids.length === 0 && (
            <div className="px-1 py-6 text-center">
              <p className="text-[12px] text-ws-ink-3">{empty.title}</p>
              {empty.hint && <p className="mt-0.5 text-[11.5px] text-ws-ink-3/80">{empty.hint}</p>}
            </div>
          )}
        </div>
      </SortableContext>
    </section>
  )
}

function SortableCard({
  task,
  disabled,
  showProject,
  onMoveRequest,
}: {
  task: Task
  disabled: boolean
  showProject: boolean
  onMoveRequest?: (task: Task) => void
}) {
  const { attributes, listeners, setNodeRef, transform, transition, isDragging } = useSortable({
    id: task.id,
    disabled,
    transition: { duration: 220, easing: 'cubic-bezier(0.2, 0, 0, 1)' },
    // Mudanças na lista são animadas por useCardFlip.
    animateLayoutChanges: () => false,
  })

  return (
    <div
      ref={setNodeRef}
      style={{ transform: CSS.Translate.toString(transform), transition }}
      className={cn(isDragging && 'opacity-30', disabled ? 'cursor-default' : 'cursor-grab')}
      {...attributes}
      {...(disabled ? {} : listeners)}
    >
      <div data-card-id={task.id}>
        <Card task={task} showProject={showProject} onMoveRequest={onMoveRequest} />
      </div>
    </div>
  )
}

/** Memoizado: durante o arraste o dnd-kit re-renderiza os wrappers a cada movimento. */
const Card = memo(function Card({
  task,
  dragging,
  showProject,
  onMoveRequest,
}: {
  task: Task
  dragging?: boolean
  showProject?: boolean
  /** Abre a escolha de coluna (modo aplicativo). */
  onMoveRequest?: (task: Task) => void
}) {
  const navigate = useNavigate()
  const closed = task.status?.kind === 'done' || task.status?.kind === 'cancelled'

  return (
    <article
      role="button"
      tabIndex={0}
      onClick={() => !dragging && navigate(`/w/tasks/${task.id}`)}
      onKeyDown={(event) => {
        if (dragging) return
        if (event.key === 'Enter' || event.key === ' ') {
          event.preventDefault()
          navigate(`/w/tasks/${task.id}`)
        }
      }}
      className={cn(
        'min-h-11 cursor-pointer rounded-ws bg-ws-panel p-3 text-left shadow-ws-sm transition-shadow hover:shadow-ws max-md:rounded-ws-lg max-md:p-3.5',
        dragging && 'rotate-[1deg] cursor-grabbing shadow-ws-pop',
      )}
    >
      {showProject && task.project && (
        <p className="mb-1.5 truncate text-[11px] font-medium text-ws-ink-3" title={task.project.name}>
          {task.project.name}
        </p>
      )}
      <div className="flex items-start gap-2">
        <PriorityMark priority={task.priority} />
        <p className={cn('flex-1 text-[13px] leading-snug font-medium text-ws-ink', closed && 'text-ws-ink-3 line-through')}>{task.title}</p>
        {task.visibility === 'internal' && <Lock className="mt-0.5 size-3 shrink-0 text-ws-ink-3" aria-label="Interna" />}
      </div>
      {task.tags && task.tags.length > 0 && (
        <div className="mt-2">
          <Tags tags={task.tags} maxVisible={2} />
        </div>
      )}
      <div className="mt-2.5 flex min-h-5 items-center gap-2">
        {task.assignee ? <Initials name={task.assignee.name} size="xs" /> : <span className="size-5" />}
        <TaskSignals task={task} />
        <span className="ml-auto">
          <DueMark due={task.due_at} closed={closed} />
        </span>
        {onMoveRequest && (
          <button
            type="button"
            aria-label={`Mover ${task.title}`}
            onClick={(event) => {
              event.stopPropagation()
              onMoveRequest(task)
            }}
            onKeyDown={(event) => event.stopPropagation()}
            className="-my-2.5 -mr-2 flex size-11 items-center justify-center rounded-full text-ws-ink-3 active:bg-ws-hover"
          >
            <ArrowLeftRight className="size-4.5" aria-hidden="true" />
          </button>
        )}
      </div>
    </article>
  )
})

/** Esqueleto de 4 colunas — loading do quadro (não lista genérica). */
export function BoardColumnSkeleton({ columns = 4 }: { columns?: number }) {
  return (
    <div className="ws-scroll-x -mx-4 flex gap-3 overflow-x-auto px-4 pb-4 md:mx-0 md:px-0" aria-busy="true" aria-label="Carregando quadro">
      {Array.from({ length: columns }, (_, index) => (
        <div key={index} className="relative flex w-[84vw] shrink-0 flex-col overflow-hidden rounded-ws-lg bg-ws-sunken sm:w-[300px]">
          <span aria-hidden="true" className="absolute inset-y-0 left-0 w-[3px] bg-ws-line-strong" />
          <div className="flex items-center gap-2 py-3 pr-3 pl-3.5">
            <span className="size-2 animate-pulse rounded-full bg-ws-line" />
            <span className="h-3 w-24 animate-pulse rounded bg-ws-line" />
            <span className="ml-auto h-3 w-5 animate-pulse rounded bg-ws-line" />
          </div>
          <div className="flex flex-col gap-2 p-2 pl-2.5">
            {Array.from({ length: 3 }, (_, card) => (
              <div key={card} className="min-h-11 animate-pulse rounded-ws bg-ws-panel p-3 shadow-ws-sm">
                <div className="h-3.5 w-[80%] rounded bg-ws-hover" />
                <div className="mt-3 h-2.5 w-1/2 rounded bg-ws-hover" />
              </div>
            ))}
          </div>
        </div>
      ))}
    </div>
  )
}
