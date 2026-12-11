import { useMemo, useState } from 'react'
import { Link } from 'react-router'
import {
  DndContext,
  DragOverlay,
  PointerSensor,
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
  Clock,
  Filter,
  Kanban,
  Plus,
  Search,
  Settings2,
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
  useUpdateCrmLead,
} from '../hooks/useCrm'
import { LeadFormModal } from '../components/LeadFormModal'
import {
  formatTimeInStage,
  getCrmColorHex,
  type CrmLead,
  type CrmPipelineStage,
} from '../types/crm.types'

function LeadCardContent({ lead, dragging = false }: { lead: CrmLead; dragging?: boolean }) {
  return (
    <div
      className={`rounded-xl border border-surface-3 bg-surface p-3.5 shadow-xs transition-shadow ${
        dragging ? 'rotate-1 shadow-pop ring-2 ring-primary/40' : 'hover:border-primary/40 hover:shadow-card'
      }`}
    >
      <div className="flex items-start justify-between gap-2">
        <Link
          to={`/crm/leads/${lead.id}`}
          onClick={(e) => e.stopPropagation()}
          className="line-clamp-2 text-sm font-semibold text-foreground hover:text-primary"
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
        <div className="mt-1 flex items-center gap-1.5 text-xs text-muted">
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

      <div className="mt-3 flex items-center justify-between gap-2 border-t border-surface-3/60 pt-2.5 text-xs">
        <span className="font-semibold tabular-nums text-foreground">
          {lead.estimated_value !== null ? formatCurrency(lead.estimated_value) : '—'}
        </span>
        <span
          className="inline-flex items-center gap-1 text-muted"
          title="Tempo nesta etapa"
        >
          <Clock className="size-3" aria-hidden="true" />
          {formatTimeInStage(lead.stage_changed_at, lead.created_at)}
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

function DraggableLeadCard({ lead, canMove }: { lead: CrmLead; canMove: boolean }) {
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
      <LeadCardContent lead={lead} />
    </div>
  )
}

function KanbanColumn({
  stage,
  leads,
  canMove,
  canCreate,
  onAddLead,
}: {
  stage: CrmPipelineStage
  leads: CrmLead[]
  canMove: boolean
  canCreate: boolean
  onAddLead: (stageId: string) => void
}) {
  const { setNodeRef, isOver } = useDroppable({ id: stage.id })
  const totalValue = useMemo(
    () => leads.reduce((sum, item) => sum + (item.estimated_value ?? 0), 0),
    [leads],
  )

  return (
    <div
      ref={setNodeRef}
      className={`flex w-76 shrink-0 flex-col rounded-2xl border bg-surface-2/60 transition-colors ${
        isOver ? 'border-primary bg-primary/5' : 'border-surface-3'
      }`}
    >
      <div className="flex items-center justify-between gap-2 border-b border-surface-3 px-3.5 py-3">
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

      <div className="px-3.5 py-1.5 text-xs font-medium tabular-nums text-muted">
        Total: {formatCurrency(totalValue)}
      </div>

      <div className="flex min-h-36 flex-1 flex-col gap-2.5 p-2.5">
        {leads.length === 0 ? (
          <div className="flex flex-1 items-center justify-center rounded-xl border border-dashed border-surface-3/80 px-3 py-6 text-center text-xs text-muted">
            Arraste um lead para cá
          </div>
        ) : (
          leads.map((lead) => <DraggableLeadCard key={lead.id} lead={lead} canMove={canMove} />)
        )}
      </div>
    </div>
  )
}

export default function CrmFunnelPage() {
  const { can } = usePermissions()
  const canCreate = can(Permission.CRM_CREATE)
  const canMove = can(Permission.CRM_UPDATE)

  const [search, setSearch] = useState('')
  const [sourceFilter, setSourceFilter] = useState('')
  const [assigneeFilter, setAssigneeFilter] = useState('')
  const [tagFilter, setTagFilter] = useState('')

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
  const moveLead = useUpdateCrmLead({ silent: true })

  const sensors = useSensors(
    useSensor(PointerSensor, {
      activationConstraint: { distance: 6 },
    }),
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

    moveLead.mutate({ id: leadId, payload: { stage_id: targetStageId } })
  }

  const openCreateModal = (stageId?: string) => {
    setDefaultStageId(stageId)
    setModalOpen(true)
  }

  const loading = stagesQuery.isLoading || leadsQuery.isLoading

  return (
    <Page>
      <PageHeader
        title="Funil de vendas (CRM)"
        description="Acompanhe leads por etapa, filtre oportunidades e mova cards pelo funil."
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

        {(search || sourceFilter || assigneeFilter || tagFilter) && (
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
                setSourceFilter('')
                setAssigneeFilter('')
                setTagFilter('')
              }}
            >
              Limpar filtros
            </Button>
          </div>
        )}

        {loading ? (
          <div className="flex gap-4 overflow-x-auto pb-4">
            {[1, 2, 3, 4].map((i) => (
              <Skeleton key={i} className="h-96 w-76 shrink-0 rounded-2xl" />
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
            <div className="flex items-start gap-4 overflow-x-auto pb-4">
              {stages.map((stage) => (
                <KanbanColumn
                  key={stage.id}
                  stage={stage}
                  leads={leadsByStage.get(stage.id) ?? []}
                  canMove={canMove}
                  canCreate={canCreate}
                  onAddLead={openCreateModal}
                />
              ))}
            </div>

            <DragOverlay>
              {activeLead ? <LeadCardContent lead={activeLead} dragging /> : null}
            </DragOverlay>
          </DndContext>
        )}

        {unstagedLeads.length > 0 && (
          <div className="mt-6 rounded-2xl border border-surface-3 bg-surface p-4">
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
