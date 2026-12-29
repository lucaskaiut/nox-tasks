import { useEffect, useRef, useState, type RefObject } from 'react'
import { Link, useNavigate, useParams, useSearchParams } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { ArrowUp, Bot, Eye, FolderKanban, LoaderCircle, Lock, Pencil, Plus, Trash2, X } from 'lucide-react'
import { Markdown } from '@/shared/components/Markdown'
import { Permission, type Permission as PermissionName } from '@/shared/constants/permissions'
import { isUnreachable } from '@/shared/api/errors'
import { MobileHeader, useIsMobile, useDraft, useLeaveScreen, useScreenState } from '@/shared/mobile'
import { cn } from '@/shared/utils/cn'
import { Bar, Button, Confirm, ErrorBlock, IconButton, Initials, Panel, Pill, Segmented, SelectInput, Skeleton, TextArea, TextInput } from '../ui'
import { ActivityFeed } from '../components/ActivityFeed'
import { AttachButton, AttachmentList, PendingFiles } from '../components/Attachments'
import { acceptFiles } from '../lib/attachments'
import { MemberPicker } from '../components/MemberPicker'
import { TaskFormSheet } from '../components/TaskForm'
import { DueMark, PriorityMark, StatusTag, Tags, VisibilityMark } from '../components/TaskBits'
import { wsKeys } from '../hooks/keys'
import { useBoardConfig, useMembers, useProfile, useTask, useWsMutation } from '../hooks/useWorkspace'
import { dateTime, longDate, PRIORITIES, relative } from '../lib/format'
import type { Attachment, BoardColumn, Member, Subtask, Task } from '../lib/types'
import { wsApi } from '../services/workspace.api'
import { isTaskClosed } from '../lib/taskDetailVisual'

/** Painel quieto do detalhe — elevação `shadow-ws-sm`, sem eyebrow ALL-CAPS. */
function DetailPanel({
  title,
  actions,
  children,
  bodyClassName,
  className,
}: {
  title?: React.ReactNode
  actions?: React.ReactNode
  children: React.ReactNode
  bodyClassName?: string
  className?: string
}) {
  return (
    <Panel title={title} actions={actions} className={cn('shadow-ws-sm', className)} bodyClassName={bodyClassName}>
      {children}
    </Panel>
  )
}

function Meta({ label, children }: { label: string; children: React.ReactNode }) {
  return (
    <div className="grid grid-cols-[110px_1fr] items-center gap-3 py-2 text-[13px]">
      <dt className="text-ws-ink-3">{label}</dt>
      <dd className="min-w-0 text-ws-ink">{children}</dd>
    </div>
  )
}

function TaskDetailSkeleton() {
  return (
    <div className="ws-rise" aria-busy="true" aria-label="Carregando tarefa">
      <Skeleton className="mb-3 h-4 w-48" />
      <div className="mb-6 flex flex-col gap-3 pb-5">
        <div className="flex flex-wrap gap-2">
          <Skeleton className="h-5 w-28" />
          <Skeleton className="h-5 w-16" />
          <Skeleton className="h-5 w-20" />
        </div>
        <Skeleton className="h-8 w-3/4 max-w-xl" />
        <Skeleton className="h-4 w-56" />
      </div>
      <div className="flex flex-col gap-6 lg:grid lg:grid-cols-[minmax(0,1fr)_340px]">
        <Skeleton className="order-1 h-40 w-full rounded-ws shadow-ws-sm lg:col-start-2 lg:row-start-1" />
        <Skeleton className="order-2 h-36 w-full rounded-ws shadow-ws-sm lg:col-start-1 lg:row-start-1" />
        <Skeleton className="order-3 h-28 w-full rounded-ws shadow-ws-sm lg:col-start-1 lg:row-start-2" />
        <Skeleton className="order-4 h-48 w-full rounded-ws shadow-ws-sm lg:col-start-1 lg:row-start-3" />
        <Skeleton className="order-5 h-24 w-full rounded-ws shadow-ws-sm lg:col-start-2 lg:row-start-2" />
        <Skeleton className="order-6 h-32 w-full rounded-ws shadow-ws-sm lg:col-start-2 lg:row-start-3" />
      </div>
    </div>
  )
}

function SubtaskList({ task, editable }: { task: Task; editable: boolean }) {
  const isMobile = useIsMobile()
  const [removing, setRemoving] = useState<Subtask | null>(null)
  const [title, setTitle] = useState('')
  const create = useWsMutation((t: string) => wsApi.tasks.subtasks.create(task.id, { title: t }))
  const update = useWsMutation((args: { id: string; body: Record<string, unknown> }) => wsApi.tasks.subtasks.update(task.id, args.id, args.body))
  const remove = useWsMutation((id: string) => wsApi.tasks.subtasks.remove(task.id, id))
  const subtasks = task.subtasks ?? []
  const done = subtasks.filter((s) => s.status === 'done').length

  const toggle = (subtask: Subtask) => update.mutate({ id: subtask.id, body: { status: subtask.status === 'done' ? 'pending' : 'done' } })

  return (
    <DetailPanel
      title={`Subtarefas · ${done}/${subtasks.length}`}
      actions={subtasks.length > 0 && <span className="ws-mono text-[12px] text-ws-ink-2">{Math.round((done / subtasks.length) * 100)}%</span>}
    >
      {subtasks.length > 0 && <Bar value={(done / subtasks.length) * 100} className="mb-3" />}
      <ul className="flex flex-col">
        {subtasks.map((subtask) => (
          <li key={subtask.id} className="group flex min-h-10 items-center gap-2.5 py-1.5 max-md:min-h-12 max-md:gap-3">
            <input
              type="checkbox"
              checked={subtask.status === 'done'}
              disabled={!editable}
              onChange={() => toggle(subtask)}
              aria-label={`Concluir ${subtask.title}`}
              className="size-3.5 accent-[var(--ws-accent)] max-md:size-5.5"
            />
            <span className={cn('flex-1 text-[13px]', subtask.status === 'done' ? 'text-ws-ink-3 line-through' : 'text-ws-ink')}>{subtask.title}</span>
            {subtask.status === 'in_progress' && <Pill tone="info">Em andamento</Pill>}
            {subtask.assignee && <Initials name={subtask.assignee.name} size="xs" />}
            <DueMark due={subtask.due_at} closed={subtask.status === 'done'} className="ws-mono" />
            {editable && (
              <IconButton label="Remover subtarefa" className="size-6 opacity-0 group-hover:opacity-100 focus:opacity-100 max-md:-mr-3 max-md:opacity-100" onClick={() => (isMobile ? setRemoving(subtask) : remove.mutate(subtask.id))}>
                <X className="size-3.5" />
              </IconButton>
            )}
          </li>
        ))}
      </ul>
      {subtasks.length === 0 && !editable && <p className="text-[13px] text-ws-ink-3">Sem subtarefas.</p>}
      {editable && (
        <form
          className="mt-2 flex gap-2"
          onSubmit={async (event) => {
            event.preventDefault()
            if (!title.trim()) return
            await create.mutateAsync(title.trim())
            setTitle('')
          }}
        >
          <TextInput value={title} onChange={(e) => setTitle(e.target.value)} placeholder="Adicionar subtarefa…" aria-label="Nova subtarefa" className="h-8" />
          <Button type="submit" size="sm" loading={create.isPending} icon={<Plus className="size-3.5" />}>
            Adicionar
          </Button>
        </form>
      )}
      <Confirm
        open={Boolean(removing)}
        destructive
        title="Remover subtarefa?"
        description={removing?.title}
        confirmLabel="Remover"
        loading={remove.isPending}
        onClose={() => setRemoving(null)}
        onConfirm={async () => {
          await remove.mutateAsync(removing!.id)
          setRemoving(null)
        }}
      />
    </DetailPanel>
  )
}

/** Remoção de anexo: o próprio autor do upload ou um profissional (mesma regra da Policy). */
function useRemoveAttachment() {
  const { user, canManage } = useProfile()
  const remove = useWsMutation((id: string) => wsApi.tasks.removeAttachment(id), 'Anexo removido')

  return {
    canRemove: (file: Attachment) => canManage(Permission.TASK_UPDATE) || (Boolean(user) && file.uploader?.id === user?.id),
    onRemove: (file: Attachment) => remove.mutate(file.id),
  }
}

function Comments({ task }: { task: Task }) {
  const { isClient, can } = useProfile()
  const isMobile = useIsMobile()
  // O rascunho sobrevive à troca de aba e a ir e voltar.
  const [body, setBody] = useDraft(`comment:${task.id}`, '')
  const [files, setFiles] = useDraft<File[]>(`comment-files:${task.id}`, [])
  const [dragging, setDragging] = useState(false)
  const [visibility, setVisibility] = useState<'internal' | 'shared'>(task.visibility === 'shared' ? 'shared' : 'internal')
  const comments = useQuery({ queryKey: wsKeys.taskComments(task.id), queryFn: () => wsApi.tasks.comments(task.id) })
  const create = useWsMutation((payload: { body: string; visibility?: string; files?: File[] }) => wsApi.tasks.comment(task.id, payload))
  const removal = useRemoveAttachment()
  const count = comments.data?.data.length
  const seen = useRef<number | undefined>(undefined)

  // No aplicativo a conversa abre no fim e acompanha o que chega.
  useEffect(() => {
    if (!isMobile || count === undefined || count === seen.current) return
    window.scrollTo({ top: document.documentElement.scrollHeight, behavior: seen.current === undefined ? 'instant' : 'smooth' })
    seen.current = count
  }, [isMobile, count])

  const addFiles = (incoming: Iterable<File>) => setFiles((current) => [...current, ...acceptFiles(incoming)].slice(0, 10))

  return (
    <DetailPanel title="Comentários">
      <ol className="flex flex-col gap-4">
        {comments.data?.data.map((comment) => (
          <li key={comment.id} className="flex gap-3">
            <Initials name={comment.author?.name} size="sm" />
            <div className="min-w-0 flex-1">
              <p className="flex flex-wrap items-center gap-2 text-[12.5px]">
                <span className="font-medium text-ws-ink">{comment.author?.name ?? 'Usuário removido'}</span>
                {comment.author?.is_client && <Pill tone="info">cliente</Pill>}
                {!isClient && comment.visibility === 'internal' && (
                  <Pill>
                    <Lock className="size-3" /> interno
                  </Pill>
                )}
                {comment.source === 'mcp' && (
                  <Pill tone="accent">
                    <Bot className="size-3" /> via agente
                  </Pill>
                )}
                <span className="ws-mono text-[11px] text-ws-ink-3" title={dateTime(comment.created_at)}>
                  {relative(comment.created_at)}
                </span>
              </p>
              {comment.body && (
                <div
                  className={cn(
                    'mt-1 text-[13.5px] leading-relaxed text-ws-ink',
                    comment.visibility === 'internal' && !isClient && 'rounded-ws-sm bg-ws-sunken px-2.5 py-1.5',
                  )}
                >
                  <Markdown content={comment.body} className="text-[13.5px] leading-relaxed text-ws-ink [&_strong]:text-ws-ink [&_code]:bg-ws-sunken [&_pre]:border-ws-line [&_pre]:bg-ws-sunken" />
                </div>
              )}
              {comment.attachments && comment.attachments.length > 0 && (
                <div className="mt-2">
                  <AttachmentList compact attachments={comment.attachments} {...removal} />
                </div>
              )}
            </div>
          </li>
        ))}
        {comments.data?.data.length === 0 && <li className="text-[13px] text-ws-ink-3">Nenhum comentário ainda.</li>}
      </ol>

      {can(Permission.COMMENT_CREATE) && (
        <form
          data-hide-tabbar
          className={cn(
            'mt-5 rounded-ws bg-ws-sunken p-3',
            // No aplicativo a conversa tem o campo fixo na base, no lugar das abas.
            'max-md:fixed max-md:inset-x-0 max-md:bottom-[var(--keyboard-h)] max-md:z-30 max-md:mt-0 max-md:rounded-none max-md:border-t max-md:border-ws-line max-md:bg-ws-canvas max-md:px-2 max-md:pt-2 max-md:pb-[calc(8px+env(safe-area-inset-bottom))]',
            dragging && 'ring-2 ring-[var(--ws-accent)]')}
          onDragOver={(event) => {
            if (!event.dataTransfer.types.includes('Files')) return
            event.preventDefault()
            setDragging(true)
          }}
          onDragLeave={() => setDragging(false)}
          onDrop={(event) => {
            if (!event.dataTransfer.files.length) return
            event.preventDefault()
            setDragging(false)
            addFiles(event.dataTransfer.files)
          }}
          onSubmit={async (event) => {
            event.preventDefault()
            if (!body.trim() && !files.length) return
            await create.mutateAsync({ body: body.trim(), files, ...(isClient ? {} : { visibility }) })
            setBody('')
            setFiles([])
          }}
        >
          <div className="max-md:flex max-md:items-end max-md:gap-1">
            {isMobile && <AttachButton onFiles={addFiles} disabled={create.isPending || files.length >= 10} iconOnly />}
            <TextArea
              value={body}
              onChange={(e) => setBody(e.target.value)}
              onPaste={(e) => {
                const pasted = Array.from(e.clipboardData.files)
                if (pasted.length) {
                  e.preventDefault()
                  addFiles(pasted)
                }
              }}
              rows={isMobile ? 1 : 3}
              className="max-md:max-h-36 max-md:min-h-11 max-md:[field-sizing:content]"
              placeholder={isMobile ? 'Escreva um comentário…' : isClient ? 'Escreva uma mensagem para a equipe… (arraste ou cole imagens aqui)' : 'Escreva um comentário… (arraste ou cole imagens aqui)'}
              aria-label="Comentário"
            />
            {isMobile && (
              <button
                type="submit"
                aria-label="Comentar"
                disabled={create.isPending || (!body.trim() && !files.length)}
                className="flex size-11 shrink-0 items-center justify-center rounded-full bg-ws-accent text-ws-accent-ink disabled:opacity-40"
              >
                {create.isPending ? <LoaderCircle className="size-5 animate-spin" aria-hidden="true" /> : <ArrowUp className="size-5.5" aria-hidden="true" />}
              </button>
            )}
          </div>
          {files.length > 0 && (
            <div className="mt-2">
              <PendingFiles files={files} onRemove={(index) => setFiles((current) => current.filter((_, i) => i !== index))} />
            </div>
          )}
          <div className="mt-2 flex flex-wrap items-center justify-between gap-2 max-md:mt-1.5 max-md:px-2">
            {!isClient && task.visibility === 'shared' ? (
              <Segmented
                label="Visibilidade do comentário"
                value={visibility}
                onChange={setVisibility}
                options={[
                  { value: 'internal', label: 'Só equipe', icon: <Lock className="size-3" /> },
                  { value: 'shared', label: 'Cliente vê', icon: <Eye className="size-3" /> },
                ]}
              />
            ) : (
              <span className="text-[12px] text-ws-ink-3">{isClient ? 'Visível para a equipe do projeto.' : 'Tarefa interna: comentários ficam só com a equipe.'}</span>
            )}
            <div className="flex items-center gap-1 max-md:hidden">
              <AttachButton onFiles={addFiles} disabled={create.isPending || files.length >= 10} />
              <Button type="submit" variant="primary" size="sm" loading={create.isPending} className="min-h-10 px-3.5">
                Comentar
              </Button>
            </div>
          </div>
        </form>
      )}
    </DetailPanel>
  )
}

function Attachments({ task }: { task: Task }) {
  const { isClient, can } = useProfile()
  const attachments = useQuery({ queryKey: wsKeys.taskAttachments(task.id), queryFn: () => wsApi.tasks.attachments(task.id) })
  const upload = useWsMutation(async (files: File[]) => {
    for (const file of files) await wsApi.tasks.upload(task.id, file, task.visibility === 'shared' && !isClient ? 'shared' : undefined)
  }, 'Arquivo anexado')
  const removal = useRemoveAttachment()

  return (
    <DetailPanel title="Anexos" actions={can(Permission.COMMENT_CREATE) && <AttachButton onFiles={(files) => upload.mutate(files)} loading={upload.isPending} />}>
      {attachments.data?.length ? (
        <AttachmentList attachments={attachments.data} showVisibility={!isClient} {...removal} />
      ) : (
        <p className="text-[13px] text-ws-ink-3">Nenhum arquivo anexado.</p>
      )}
    </DetailPanel>
  )
}

function Properties({
  task,
  editable,
  columns,
  members,
  isClient,
  canManage,
  move,
  update,
  assign,
}: {
  task: Task
  editable: boolean
  columns: BoardColumn[]
  members: Member[]
  isClient: boolean
  canManage: (permission: PermissionName) => boolean
  move: { mutate: (columnId: string) => void }
  update: { mutate: (body: Record<string, unknown>) => void }
  assign: { mutate: (body: { assignee_id: string | null; participant_ids?: string[] }) => void }
}) {
  return (
    <DetailPanel title="Propriedades" bodyClassName="app-props px-4 py-1">
      <dl className="flex flex-col">
        <Meta label="Status">
          {canManage(Permission.TASK_MOVE) && columns.length > 0 ? (
            <SelectInput aria-label="Status" value={task.status?.id ?? ''} onChange={(e) => move.mutate(e.target.value)} className="h-8 min-h-10 sm:min-h-8">
              {columns.map((c) => (
                <option key={c.id} value={c.id}>
                  {c.name}
                </option>
              ))}
            </SelectInput>
          ) : (
            <span className="inline-flex items-center gap-1.5">
              <span className="size-2 rounded-full" style={{ background: task.status?.color }} />
              {task.status?.name}
            </span>
          )}
        </Meta>
        <Meta label="Prioridade">
          {editable ? (
            <SelectInput aria-label="Prioridade" value={task.priority} onChange={(e) => update.mutate({ priority: e.target.value })} className="h-8 min-h-10 sm:min-h-8">
              {PRIORITIES.map((p) => (
                <option key={p.value} value={p.value}>
                  {p.label}
                </option>
              ))}
            </SelectInput>
          ) : (
            task.priority_label
          )}
        </Meta>
        <Meta label="Responsável">
          {canManage(Permission.TASK_ASSIGN) ? (
            <MemberPicker
              members={members}
              value={task.assignee ? [task.assignee.id] : []}
              onChange={(value) => assign.mutate({ assignee_id: value[0] ?? null })}
              placeholder="Ninguém"
            />
          ) : (
            task.assignee?.name ?? '—'
          )}
        </Meta>
        {!isClient && (
          <Meta label="Envolvidos">
            {canManage(Permission.TASK_ASSIGN) ? (
              <MemberPicker
                multiple
                members={members}
                value={(task.participants ?? []).map((p) => p.id)}
                onChange={(value) => assign.mutate({ assignee_id: task.assignee?.id ?? null, participant_ids: value })}
                placeholder="Ninguém"
              />
            ) : (
              (task.participants ?? []).map((p) => p.name).join(', ') || '—'
            )}
          </Meta>
        )}
        <Meta label="Prazo">
          {editable ? (
            <TextInput type="date" aria-label="Prazo" value={task.due_at ?? ''} onChange={(e) => update.mutate({ due_at: e.target.value || null })} className="h-8 min-h-10 ws-mono sm:min-h-8" />
          ) : (
            <span className={cn('ws-mono', task.is_overdue && 'text-ws-danger')}>{longDate(task.due_at)}</span>
          )}
        </Meta>
        <Meta label="Início">
          <span className="ws-mono">{longDate(task.starts_at)}</span>
        </Meta>
        {!isClient && (
          <Meta label="Estimativa">
            <span className="ws-mono">{task.estimated_hours !== null ? `${task.estimated_hours} h` : '—'}</span>
          </Meta>
        )}
        <Meta label="Cliente">{task.client?.name ?? '—'}</Meta>
        {task.completed_at && (
          <Meta label="Concluída em">
            <span className="ws-mono">{dateTime(task.completed_at)}</span>
          </Meta>
        )}
        {!isClient && editable && (
          <Meta label="Visibilidade">
            <Segmented
              label="Visibilidade"
              value={task.visibility}
              onChange={(value) => update.mutate({ visibility: value })}
              options={[
                { value: 'internal', label: 'Interna' },
                { value: 'shared', label: 'Cliente' },
              ]}
            />
          </Meta>
        )}
      </dl>
    </DetailPanel>
  )
}

type Section = 'details' | 'comments' | 'history'

/** Abas do detalhe no modo aplicativo; no desktop tudo aparece junto. */
const SECTIONS: Array<{ value: Section; label: string }> = [
  { value: 'details', label: 'Detalhes' },
  { value: 'comments', label: 'Conversa' },
  { value: 'history', label: 'Histórico' },
]

/** Verdadeiro quando o título já rolou para trás da barra superior. */
function useScrolledPast(ref: RefObject<HTMLElement | null>, enabled: boolean) {
  const [past, setPast] = useState(false)

  useEffect(() => {
    if (!enabled || !ref.current) return
    const observer = new IntersectionObserver(([entry]) => setPast(!entry.isIntersecting && entry.boundingClientRect.top < 100), {
      rootMargin: '-64px 0px 0px 0px',
    })
    observer.observe(ref.current)

    return () => observer.disconnect()
  }, [ref, enabled])

  return enabled && past
}

/** Uma instância por tarefa: aba e rascunho de uma não aparecem em outra. */
export default function TaskPage() {
  const { id = '' } = useParams()

  return <TaskDetail key={id} id={id} />
}

function TaskDetail({ id }: { id: string }) {
  const navigate = useNavigate()
  const task = useTask(id)
  const { isClient, canManage } = useProfile()
  const board = useBoardConfig()
  const members = useMembers(canManage(Permission.TASK_ASSIGN))
  const activity = useQuery({ queryKey: wsKeys.taskActivity(id), queryFn: () => wsApi.tasks.activity(id, { per_page: 30 }), enabled: Boolean(task.data) })
  const isMobile = useIsMobile()
  const [query] = useSearchParams()
  const [section, setSection] = useScreenState<Section>('section', query.get('tab') === 'comments' ? 'comments' : 'details')
  const leave = useLeaveScreen()
  const heading = useRef<HTMLHeadingElement>(null)
  const scrolledPast = useScrolledPast(heading, isMobile && Boolean(task.data))
  const [editing, setEditing] = useState(false)
  const [deleting, setDeleting] = useState(false)

  const update = useWsMutation((body: Record<string, unknown>) => wsApi.tasks.update(id, body))
  const move = useWsMutation((columnId: string) => wsApi.tasks.move(id, { column_id: columnId }), 'Status atualizado')
  const assign = useWsMutation((body: { assignee_id: string | null; participant_ids?: string[] }) => wsApi.tasks.assign(id, body))
  const remove = useWsMutation(() => wsApi.tasks.remove(id), 'Tarefa excluída')

  if (task.isLoading) return <TaskDetailSkeleton />
  if (task.isError || !task.data) {
    const unavailable = isUnreachable(task.error)

    return (
      <ErrorBlock
        message={unavailable ? 'Não foi possível carregar a tarefa. Verifique sua conexão.' : 'Tarefa não encontrada ou sem acesso.'}
        onRetry={unavailable ? () => task.refetch() : undefined}
      />
    )
  }

  const t = task.data
  const editable = canManage(Permission.TASK_UPDATE)
  const columns = board.data?.columns ?? []
  const closed = isTaskClosed(t)
  const readOnly = !editable
  const show = (target: Section) => !isMobile || section === target

  return (
    <div className="ws-rise overflow-x-hidden max-md:overflow-x-visible">
      <MobileHeader
        title={scrolledPast ? t.title : undefined}
        menu={[
          { label: 'Editar', icon: Pencil, onSelect: () => setEditing(true), hidden: !editable },
          { label: 'Ver projeto', icon: FolderKanban, to: `/w/projects/${t.project?.id}`, hidden: !t.project },
          { label: 'Excluir', icon: Trash2, danger: true, onSelect: () => setDeleting(true), hidden: !canManage(Permission.TASK_DELETE) },
        ]}
      />
      <nav className="mb-3 hidden flex-wrap items-center gap-1.5 text-[12.5px] text-ws-ink-3 md:flex" aria-label="Trilha">
        <Link to="/w/projects" className="hover:text-ws-ink">
          Projetos
        </Link>
        /
        {t.project && (
          <Link to={`/w/projects/${t.project.id}/board`} className="hover:text-ws-ink">
            {t.project.name}
          </Link>
        )}
      </nav>

      <div className="mb-6 flex flex-col gap-4 pb-5 max-md:mb-3 max-md:pb-0 md:flex-row md:items-start md:justify-between">
        <div className="min-w-0">
          <div className="mb-2 flex flex-wrap items-center gap-2">
            <StatusTag status={t.status} />
            <PriorityMark priority={t.priority} withLabel />
            {!isClient && <VisibilityMark visibility={t.visibility} />}
            {t.is_overdue && <Pill tone="danger">Atrasada</Pill>}
            {readOnly && <Pill tone="neutral">Somente leitura</Pill>}
          </div>
          <h1
            ref={heading}
            className={cn(
              'text-[22px] leading-snug font-semibold tracking-[-0.01em] break-words md:text-[24px]',
              closed ? 'text-ws-ink-3 line-through' : 'text-ws-ink',
            )}
          >
            {t.title}
          </h1>
          {isMobile && t.project && <p className="mt-1 text-[14px] text-ws-ink-2">{t.project.name}</p>}
          <p className="mt-1 text-[12.5px] text-ws-ink-3">
            Aberta por {t.creator?.name ?? '—'} · <span className="ws-mono">{dateTime(t.created_at)}</span>
          </p>
        </div>
        {editable && (
          <div className="hidden shrink-0 flex-wrap gap-2 md:flex">
            <Button icon={<Pencil className="size-3.5" />} className="min-h-10" onClick={() => setEditing(true)}>
              Editar
            </Button>
            {canManage(Permission.TASK_DELETE) && (
              <Button variant="danger" icon={<Trash2 className="size-3.5" />} className="min-h-10" onClick={() => setDeleting(true)}>
                Excluir
              </Button>
            )}
          </div>
        )}
      </div>

      {isMobile && (
        <div className="sticky top-[var(--appbar-h)] z-20 -mx-4 mb-3 flex border-b border-ws-line bg-ws-canvas" role="tablist" aria-label="Seções da tarefa">
          {SECTIONS.map((item) => (
            <button
              key={item.value}
              type="button"
              role="tab"
              aria-selected={section === item.value}
              onClick={() => setSection(item.value)}
              className={cn(
                'h-11.5 flex-1 border-b-2 text-[15px] transition-colors',
                section === item.value ? 'border-ws-accent font-medium text-ws-accent' : 'border-transparent text-ws-ink-2',
              )}
            >
              {item.label}
              {item.value === 'comments' && (t.comments_count ?? 0) > 0 && <span className="ml-1.5 text-[13px] tabular-nums">{t.comments_count}</span>}
            </button>
          ))}
        </div>
      )}

      {/* Mobile: Propriedades antes dos comentários. Desktop: conteúdo | aside ~340px */}
      <div className="flex flex-col gap-6 max-md:gap-3 lg:grid lg:grid-cols-[minmax(0,1fr)_340px] lg:items-start">
        {show('details') && (
          <div className="order-1 lg:col-start-2 lg:row-start-1">
          <Properties
            task={t}
            editable={editable}
            columns={columns}
            members={members.data?.data ?? []}
            isClient={isClient}
            canManage={canManage}
            move={move}
            update={update}
            assign={assign}
          />
        </div>
        )}

        {show('details') && (
          <div className="order-2 lg:col-start-1 lg:row-start-1">
          <DetailPanel title="Descrição">
            {t.description ? (
              <Markdown
                content={t.description}
                className="text-[14px] leading-relaxed text-ws-ink [&_strong]:text-ws-ink [&_code]:bg-ws-sunken [&_pre]:border-ws-line [&_pre]:bg-ws-sunken"
              />
            ) : (
              <p className="text-[13px] text-ws-ink-3">Sem descrição.</p>
            )}
            {t.tags && t.tags.length > 0 && (
              <div className="mt-4">
                <Tags tags={t.tags} maxVisible={Number.POSITIVE_INFINITY} />
              </div>
            )}
          </DetailPanel>
        </div>
        )}

        {show('details') && (
          <div className="order-3 lg:col-start-1 lg:row-start-2">
          <SubtaskList task={t} editable={editable} />
        </div>
        )}

        {show('comments') && (
          <div className="order-4 lg:col-start-1 lg:row-start-3">
          <Comments key={t.id} task={t} />
        </div>
        )}

        {show('details') && (
          <div className="order-5 lg:col-start-2 lg:row-start-2">
          <Attachments task={t} />
        </div>
        )}

        {show('history') && (
          <div className="order-6 lg:col-start-2 lg:row-start-3">
          <DetailPanel title="Histórico">
            <ActivityFeed items={activity.data?.data ?? []} showTarget={false} />
          </DetailPanel>
        </div>
        )}
      </div>

      <TaskFormSheet open={editing} onClose={() => setEditing(false)} task={t} />
      <Confirm
        open={deleting}
        destructive
        title="Excluir tarefa?"
        description="A tarefa sai do quadro e das listas. O histórico é preservado."
        confirmLabel="Excluir"
        loading={remove.isPending}
        onClose={() => setDeleting(false)}
        onConfirm={async () => {
          await remove.mutateAsync(undefined)
          const board = t.project ? `/w/projects/${t.project.id}/board` : '/w/tasks'
          if (isMobile) leave(board)
          else navigate(board)
        }}
      />
    </div>
  )
}
