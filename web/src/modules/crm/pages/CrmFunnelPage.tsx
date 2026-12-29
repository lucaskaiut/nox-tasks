import { useMemo, useRef, useState } from 'react'
import { Link, useNavigate } from 'react-router'
import {
  DndContext,
  DragOverlay,
  MouseSensor,
  TouchSensor,
  closestCorners,
  useDraggable,
  useDroppable,
  useSensor,
  useSensors,
  type DragEndEvent,
  type DragStartEvent,
} from '@dnd-kit/core'
import { CSS } from '@dnd-kit/utilities'
import {
  Building2,
  ArrowLeftRight,
  Clock,
  Filter,
  Kanban,
  Plus,
  Search,
  Settings2,
  TrendingUp,
  Tag as TagIcon,
  User,
} from 'lucide-react'
import {
  Badge,
  Button,
  EmptyState,
  Input,
  Page,
  PageContent,
  PageHeader,
  Select,
  Skeleton,
} from '@/shared/design-system'
import { FilterPanel, FilterRow, LaneTabs, MoveSheet, useFillHeight, useIsMobile, useScreenState } from '@/shared/mobile'
import { Can } from '@/app/guards/PermissionGuard'
import { Permission } from '@/shared/constants/permissions'
import { usePermissions } from '@/shared/hooks/usePermissions'
import { useDebounce } from '@/shared/hooks/useDebounce'
import { formatCurrency } from '@/shared/utils/format'
import {
  useCreateCrmLead,
  useCrmAssignees,
  useCrmLeads,
  useCrmStages,
  useCrmTags,
  useMoveCrmLead,
} from '../hooks/useCrm'
import { LeadFormModal } from '../components/LeadFormModal'
import {
  formatTimeInStage,
  getCrmColorHex,
  type CrmLead,
  type CrmPipelineStage,
} from '../types/crm.types'

function LeadCardContent({
  lead,
  dragging = false,
  onMoveRequest,
}: {
  lead: CrmLead
  dragging?: boolean
  /** Abre a escolha de etapa (modo aplicativo). */
  onMoveRequest?: (lead: CrmLead) => void
}) {
  const navigate = useNavigate()
  const isMobile = useIsMobile()

  return (
    <div
      onClick={isMobile ? () => navigate(`/crm/leads/${lead.id}`) : undefined}
      className={`rounded-xl border border-surface-3 bg-surface p-3.5 shadow-xs transition-shadow max-md:border-0 max-md:shadow-card ${
        dragging ? 'rotate-1 shadow-pop ring-2 ring-primary/40' : 'hover:border-primary/40 hover:shadow-card'
      }`}
    >
      <div className="flex items-start justify-between gap-2">
        <Link
          to={`/crm/leads/${lead.id}`}
          onClick={(e) => e.stopPropagation()}
          className="line-clamp-2 text-sm font-semibold max-md:text-[15.5px] text-foreground hover:text-primary"
        >
          {lead.name}
        </Link>
        {lead.converted_at && (
          <Badge variant="success" className="shrink-0">
            Cliente
          </Badge>
        )}
      </div>

      {lead.company_name && (
        <div className="mt-1 flex items-center gap-1.5 text-xs text-muted max-md:text-[14px]">
          <Building2 className="size-3.5 shrink-0" aria-hidden="true" />
          <span className="truncate">{lead.company_name}</span>
        </div>
      )}

      <div className="mt-2.5 flex flex-wrap items-center gap-1.5">
        {lead.source && <Badge>{lead.source}</Badge>}
        {(lead.tags ?? []).slice(0, 3).map((tag) => (
          <span
            key={tag.id}
            className="inline-flex items-center gap-1 rounded-full bg-surface-2 px-2 py-0.5 text-[11px] font-medium text-foreground"
          >
            <span
              className="size-1.5 rounded-full"
              style={{ backgroundColor: getCrmColorHex(tag.color) }}
              aria-hidden="true"
            />
            {tag.name}
          </span>
        ))}
      </div>

      <div className="mt-3 flex items-center justify-between gap-2 border-t border-surface-3/60 pt-2.5 text-xs max-md:text-[13.5px]">
        <span className="font-semibold tabular-nums text-foreground">
          {lead.estimated_value !== null ? formatCurrency(lead.estimated_value) : '—'}
        </span>
        <span
          className="inline-flex items-center gap-1 text-muted"
          title="Tempo nesta etapa"
        >
          <Clock className="size-3" aria-hidden="true" />
          {formatTimeInStage(lead.stage_changed_at, lead.created_at)}
          {onMoveRequest && (
            <button
              type="button"
              aria-label={`Mover ${lead.name} de etapa`}
              onClick={(event) => {
                event.stopPropagation()
                onMoveRequest(lead)
              }}
              className="-my-3 -mr-2 flex size-11 items-center justify-center rounded-full active:bg-surface-2 md:hidden"
            >
              <ArrowLeftRight className="size-4.5" aria-hidden="true" />
            </button>
          )}
        </span>
      </div>

      {lead.assignee && (
        <div className="mt-2 flex items-center gap-1.5 text-[11px] text-muted">
          <User className="size-3 shrink-0" aria-hidden="true" />
          <span className="truncate">{lead.assignee.name}</span>
        </div>
      )}
    </div>
  )
}

function DraggableLeadCard({
  lead,
  canMove,
  onMoveRequest,
}: {
  lead: CrmLead
  canMove: boolean
  onMoveRequest?: (lead: CrmLead) => void
}) {
  const { attributes, listeners, setNodeRef, transform, isDragging } = useDraggable({
    id: lead.id,
    disabled: !canMove,
  })

  const style = transform ? { transform: CSS.Translate.toString(transform) } : undefined

  return (
    <div
      ref={setNodeRef}
      style={style}
      {...listeners}
      {...attributes}
      className={`${canMove ? 'cursor-grab active:cursor-grabbing' : ''} ${isDragging ? 'opacity-30' : ''}`}
    >
      <LeadCardContent lead={lead} onMoveRequest={onMoveRequest} />
    </div>
  )
}

function KanbanColumn({
  stage,
  leads,
  canMove,
  canCreate,
  onAddLead,
  onMoveRequest,
}: {
  stage: CrmPipelineStage
  leads: CrmLead[]
  canMove: boolean
  canCreate: boolean
  onAddLead: (stageId: string) => void
  onMoveRequest?: (lead: CrmLead) => void
}) {
  const { setNodeRef, isOver } = useDroppable({ id: stage.id })
  const totalValue = useMemo(
    () => leads.reduce((sum, item) => sum + (item.estimated_value ?? 0), 0),
    [leads],
  )

  return (
    <div
      ref={setNodeRef}
      className={`flex w-76 shrink-0 flex-col rounded-2xl border bg-surface-2/60 transition-colors max-md:h-full max-md:w-[min(calc(100vw-48px),384px)] max-md:snap-center max-md:rounded-xl max-md:border-0 ${
        isOver ? 'border-primary bg-primary/5' : 'border-surface-3'
      }`}
    >
      <div className="flex items-center justify-between gap-2 border-b border-surface-3 px-3.5 py-3 max-md:hidden">
        <div className="flex min-w-0 items-center gap-2">
          <span
            className="size-2.5 shrink-0 rounded-full"
            style={{ backgroundColor: getCrmColorHex(stage.color) }}
            aria-hidden="true"
          />
          <h2 className="truncate text-sm font-semibold text-foreground">{stage.name}</h2>
          <Badge>{leads.length}</Badge>
        </div>
        {canCreate && (
          <Button
            variant="ghost"
            size="sm"
            onClick={() => onAddLead(stage.id)}
            aria-label={`Novo lead em ${stage.name}`}
          >
            <Plus className="size-4" />
          </Button>
        )}
      </div>

      <div className="px-3.5 py-1.5 text-xs font-medium max-md:pt-3 max-md:text-[14px] tabular-nums text-muted">
        <span className="md:hidden">{leads.length} {leads.length === 1 ? 'lead' : 'leads'} · </span>
        Total: {formatCurrency(totalValue)}
      </div>

      <div className="flex min-h-36 flex-1 flex-col gap-2.5 p-2.5 max-md:min-h-0 max-md:overflow-y-auto max-md:overscroll-contain max-md:pb-24">
        {leads.length === 0 ? (
          <div className="flex flex-1 items-center justify-center rounded-xl border border-dashed border-surface-3/80 px-3 py-6 text-center text-xs text-muted">
            <span className="max-md:hidden">Arraste um lead para cá</span>
            <span className="text-[14.5px] md:hidden">Nenhum lead nesta etapa</span>
          </div>
        ) : (
          leads.map((lead) => (
            <DraggableLeadCard key={lead.id} lead={lead} canMove={canMove} onMoveRequest={onMoveRequest} />
          ))
        )}
      </div>
    </div>
  )
}

export default function CrmFunnelPage() {
  const { can } = usePermissions()
  const canCreate = can(Permission.CRM_CREATE)
  const canMove = can(Permission.CRM_UPDATE)

  const [search, setSearch] = useScreenState('search', '')
  const [sourceFilter, setSourceFilter] = useScreenState('sourceFilter', '')
  const [assigneeFilter, setAssigneeFilter] = useScreenState('assigneeFilter', '')
  const [tagFilter, setTagFilter] = useScreenState('tagFilter', '')

  const [modalOpen, setModalOpen] = useState(false)
  const [defaultStageId, setDefaultStageId] = useState<string | undefined>(undefined)
  const [activeLeadId, setActiveLeadId] = useState<string | null>(null)

  const debouncedSearch = useDebounce(search, 300)

  const stagesQuery = useCrmStages()
  const tagsQuery = useCrmTags()
  const assigneesQuery = useCrmAssignees()
  const leadsQuery = useCrmLeads({
    per_page: 100,
    assigned_to: assigneeFilter || undefined,
    tag_id: tagFilter || undefined,
    search: debouncedSearch.trim() || undefined,
  })

  const createLead = useCreateCrmLead()
  const moveLead = useMoveCrmLead()
  const isMobile = useIsMobile()
  const [moving, setMoving] = useState<CrmLead | null>(null)
  const scrollerRef = useRef<HTMLDivElement>(null)
  const boardRef = useRef<HTMLDivElement>(null)

  const sensors = useSensors(
    useSensor(MouseSensor, { activationConstraint: { distance: 6 } }),
    // Toque longo arrasta; o toque comum continua rolando a lista.
    useSensor(TouchSensor, { activationConstraint: { delay: 260, tolerance: 8 } }),
  )

  const allLeads = useMemo(() => leadsQuery.data?.data ?? [], [leadsQuery.data])

  const sourceOptions = useMemo(() => {
    const unique = new Set<string>()
    for (const lead of allLeads) {
      if (lead.source) unique.add(lead.source)
    }
    return Array.from(unique).sort((a, b) => a.localeCompare(b))
  }, [allLeads])

  const filteredLeads = useMemo(() => {
    if (!sourceFilter) return allLeads
    return allLeads.filter((lead) => lead.source === sourceFilter)
  }, [allLeads, sourceFilter])

  const stages = useMemo(() => stagesQuery.data ?? [], [stagesQuery.data])

  const leadsByStage = useMemo(() => {
    const map = new Map<string, CrmLead[]>()
    for (const stage of stages) {
      map.set(stage.id, [])
    }
    for (const lead of filteredLeads) {
      const stageId = lead.stage?.id
      if (stageId && map.has(stageId)) {
        map.get(stageId)!.push(lead)
      }
    }
    return map
  }, [stages, filteredLeads])

  const unstagedLeads = useMemo(
    () => filteredLeads.filter((lead) => !lead.stage?.id || !leadsByStage.has(lead.stage.id)),
    [filteredLeads, leadsByStage],
  )

  const activeLead = useMemo(
    () => filteredLeads.find((lead) => lead.id === activeLeadId) ?? null,
    [filteredLeads, activeLeadId],
  )

  const moveTo = (leadId: string, stageId: string) => {
    const stage = stages.find((item) => item.id === stageId)
    if (stage) moveLead.mutate({ id: leadId, stage })
  }

  const handleDragStart = (event: DragStartEvent) => {
    setActiveLeadId(String(event.active.id))
  }

  const handleDragEnd = (event: DragEndEvent) => {
    setActiveLeadId(null)
    const { active, over } = event
    if (!over) return

    const leadId = String(active.id)
    const targetStageId = String(over.id)
    const lead = allLeads.find((item) => item.id === leadId)
    if (!lead || lead.stage?.id === targetStageId) return

    moveTo(leadId, targetStageId)
  }

  const openCreateModal = (stageId?: string) => {
    setDefaultStageId(stageId)
    setModalOpen(true)
  }

  const loading = stagesQuery.isLoading || leadsQuery.isLoading
  const boardReady = !loading && stages.length > 0
  const boardHeight = useFillHeight(boardRef, isMobile && boardReady)
  const lanes = stages.map((stage) => ({
    id: stage.id,
    label: stage.name,
    color: getCrmColorHex(stage.color),
    count: leadsByStage.get(stage.id)?.length ?? 0,
  }))
  const laneTabs = unstagedLeads.length
    ? [...lanes, { id: 'none', label: 'Sem etapa', color: 'var(--app-fg-subtle)', count: unstagedLeads.length }]
    : lanes
  const clearFilters = () => {
    setSourceFilter('')
    setAssigneeFilter('')
    setTagFilter('')
  }

  return (
    <Page>
      <PageHeader
        title="Funil de vendas (CRM)"
        description="Acompanhe leads por etapa, filtre oportunidades e mova cards pelo funil."
        primary={{ label: 'Novo lead', icon: Plus, onSelect: () => openCreateModal(), hidden: !canCreate }}
        menu={[
          { label: 'Relatório de funil', icon: TrendingUp, to: '/crm/reports/funnel' },
          { label: 'Etapas do funil', icon: Settings2, to: '/crm/stages', hidden: !can(Permission.CRM_MANAGE) },
          { label: 'Tags', icon: TagIcon, to: '/crm/tags' },
        ]}
        actions={
          <div className="flex flex-wrap items-center gap-2">
            <Link to="/crm/reports/funnel">
              <Button variant="secondary">Relatório de funil</Button>
            </Link>
            <Can permission={Permission.CRM_MANAGE}>
              <Link to="/crm/stages">
                <Button variant="secondary">
                  <Settings2 className="size-4" />
                  Etapas
                </Button>
              </Link>
            </Can>
            <Can permission={Permission.CRM_CREATE}>
              <Button onClick={() => openCreateModal()}>
                <Plus className="size-4" />
                Novo lead
              </Button>
            </Can>
          </div>
        }
      />

      <PageContent>
        {/* Filtros */}
        <FilterPanel
          search={{ value: search, onChange: setSearch, placeholder: 'Buscar lead' }}
          active={[sourceFilter, assigneeFilter, tagFilter].filter(Boolean).length}
          onClear={clearFilters}
          desktop={
        <div className="mb-5 grid gap-3 rounded-2xl border border-surface-3 bg-surface p-3.5 sm:grid-cols-2 lg:grid-cols-4">
          <div className="relative">
            <Search
              className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted"
              aria-hidden="true"
            />
            <Input
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              placeholder="Buscar nome, empresa, e-mail..."
              className="pl-9"
            />
          </div>

          <Select
            value={sourceFilter}
            onChange={(e) => setSourceFilter(e.target.value)}
            options={[
              { value: '', label: 'Todas as origens' },
              ...sourceOptions.map((src) => ({ value: src, label: src })),
            ]}
          />

          <Select
            value={assigneeFilter}
            onChange={(e) => setAssigneeFilter(e.target.value)}
            options={[
              { value: '', label: 'Todos os responsáveis' },
              ...(assigneesQuery.data ?? []).map((u) => ({ value: u.id, label: u.name })),
            ]}
          />

          <Select
            value={tagFilter}
            onChange={(e) => setTagFilter(e.target.value)}
            options={[
              { value: '', label: 'Todas as tags' },
              ...(tagsQuery.data ?? []).map((t) => ({ value: t.id, label: t.name })),
            ]}
          />
        </div>
          }
        >
          <FilterRow label="Origem">
          <Select
            value={sourceFilter}
            onChange={(e) => setSourceFilter(e.target.value)}
            options={[
              { value: '', label: 'Todas as origens' },
              ...sourceOptions.map((src) => ({ value: src, label: src })),
            ]}
          />
          </FilterRow>
          <FilterRow label="Responsável">
          <Select
            value={assigneeFilter}
            onChange={(e) => setAssigneeFilter(e.target.value)}
            options={[
              { value: '', label: 'Todos os responsáveis' },
              ...(assigneesQuery.data ?? []).map((u) => ({ value: u.id, label: u.name })),
            ]}
          />
          </FilterRow>
          <FilterRow label="Tag">
          <Select
            value={tagFilter}
            onChange={(e) => setTagFilter(e.target.value)}
            options={[
              { value: '', label: 'Todas as tags' },
              ...(tagsQuery.data ?? []).map((t) => ({ value: t.id, label: t.name })),
            ]}
          />
          </FilterRow>
        </FilterPanel>

        {!isMobile && (search || sourceFilter || assigneeFilter || tagFilter) && (
          <div className="mb-4 flex items-center justify-between text-xs text-muted">
            <span className="inline-flex items-center gap-1.5">
              <Filter className="size-3.5" aria-hidden="true" />
              Exibindo {filteredLeads.length} lead(s)
            </span>
            <Button
              variant="ghost"
              size="sm"
              onClick={() => {
                setSearch('')
                clearFilters()
              }}
            >
              Limpar filtros
            </Button>
          </div>
        )}

        {loading ? (
          <div className="flex gap-4 overflow-x-auto pb-4">
            {[1, 2, 3, 4].map((i) => (
              <Skeleton key={i} className="h-96 w-76 shrink-0 rounded-2xl max-md:h-[60dvh] max-md:w-[min(calc(100vw-48px),384px)]" />
            ))}
          </div>
        ) : stages.length === 0 ? (
          <EmptyState
            icon={Kanban}
            title="Nenhuma etapa configurada"
            description="Configure as etapas do funil para começar a organizar seus leads no Kanban."
            action={
              <Can permission={Permission.CRM_MANAGE}>
                <Link to="/crm/stages">
                  <Button>
                    <Settings2 className="size-4" />
                    Configurar etapas
                  </Button>
                </Link>
              </Can>
            }
          />
        ) : (
          <DndContext
            sensors={sensors}
            collisionDetection={closestCorners}
            onDragStart={handleDragStart}
            onDragEnd={handleDragEnd}
          >
            <div ref={boardRef} data-fill style={{ height: boardHeight }} className="max-md:flex max-md:flex-col">
              <LaneTabs aria-label="Etapas do funil" className="md:hidden" lanes={laneTabs} scroller={scrollerRef} />
              <div
                ref={scrollerRef}
                className={`flex items-start gap-4 overflow-x-auto pb-4 max-md:app-scroll-x max-md:-mx-4 max-md:min-h-0 max-md:flex-1 max-md:gap-3 max-md:px-4 max-md:pb-3 ${
                  activeLeadId ? '' : 'max-md:snap-x max-md:snap-mandatory'
                }`}
              >
                {stages.map((stage) => (
                  <KanbanColumn
                    key={stage.id}
                    stage={stage}
                    leads={leadsByStage.get(stage.id) ?? []}
                    canMove={canMove}
                    canCreate={canCreate}
                    onAddLead={openCreateModal}
                    onMoveRequest={canMove ? setMoving : undefined}
                  />
                ))}
                {/* No aplicativo o quadro ocupa a tela: leads sem etapa viram uma coluna. */}
                {isMobile && unstagedLeads.length > 0 && (
                  <div className="flex h-full w-[min(calc(100vw-48px),384px)] shrink-0 snap-center flex-col gap-2.5 overflow-y-auto overscroll-contain rounded-xl bg-surface-2/60 p-2.5 pb-24">
                    {unstagedLeads.map((lead) => (
                      <LeadCardContent key={lead.id} lead={lead} onMoveRequest={canMove ? setMoving : undefined} />
                    ))}
                  </div>
                )}
              </div>
            </div>

            <DragOverlay>
              {activeLead ? <LeadCardContent lead={activeLead} dragging /> : null}
            </DragOverlay>
          </DndContext>
        )}

        {unstagedLeads.length > 0 && (
          <div className="mt-6 rounded-2xl border border-surface-3 bg-surface p-4 max-md:hidden">
            <div className="mb-3 flex items-center gap-2 text-sm font-semibold text-foreground">
              <TagIcon className="size-4 text-muted" aria-hidden="true" />
              Leads sem etapa ({unstagedLeads.length})
            </div>
            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
              {unstagedLeads.map((lead) => (
                <LeadCardContent key={lead.id} lead={lead} />
              ))}
            </div>
          </div>
        )}
      </PageContent>

      <MoveSheet
        open={moving !== null}
        onClose={() => setMoving(null)}
        itemName={moving?.name}
        lanes={lanes.map(({ count: _count, ...lane }) => lane)}
        currentId={moving?.stage?.id}
        onMove={(stageId) => moving && moveTo(moving.id, stageId)}
      />

      <LeadFormModal
        open={modalOpen}
        onClose={() => setModalOpen(false)}
        defaultStageId={defaultStageId}
        stages={stages}
        tags={tagsQuery.data ?? []}
        assignees={assigneesQuery.data ?? []}
        saving={createLead.isPending}
        onSubmit={(payload) => {
          createLead.mutate(payload, { onSuccess: () => setModalOpen(false) })
        }}
      />
    </Page>
  )
}
