import { useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import {
  ArrowLeft,
  ArrowLeftRight,
  MessageCircle,
  Building2,
  CalendarClock,
  CheckCircle2,
  Circle,
  Clock,
  ExternalLink,
  Mail,
  MessageSquarePlus,
  Pencil,
  Phone,
  Sparkles,
  Trash2,
  User,
  UserCheck,
} from 'lucide-react'
import {
  Badge,
  Button,
  Card,
  CardContent,
  CardHeader,
  ConfirmDialog,
  EmptyState,
  Field,
  Input,
  Modal,
  Page,
  PageContent,
  PageHeader,
  Select,
  Skeleton,
  Textarea,
} from '@/shared/design-system'
import { isUnreachable } from '@/shared/api/errors'
import { MoveSheet, useIsMobile, useLeaveScreen } from '@/shared/mobile'
import { Can } from '@/app/guards/PermissionGuard'
import { Permission } from '@/shared/constants/permissions'
import { usePermissions } from '@/shared/hooks/usePermissions'
import { formatCurrency, formatDateTime } from '@/shared/utils/format'
import {
  useConvertCrmLead,
  useCreateCrmFollowUp,
  useCreateCrmLeadActivity,
  useCrmAssignees,
  useCrmLead,
  useCrmStages,
  useCrmTags,
  useDeleteCrmFollowUp,
  useDeleteCrmLead,
  useUpdateCrmFollowUp,
  useUpdateCrmLead,
} from '../hooks/useCrm'
import { LeadConversation } from '../components/LeadConversation'
import { LeadFormModal } from '../components/LeadFormModal'
import {
  CRM_ACTIVITY_LABEL,
  CRM_MANUAL_ACTIVITY_OPTIONS,
  CRM_STAGE_OUTCOME_LABEL,
  formatTimeInStage,
  getCrmColorHex,
  whatsappUrl,
  type CrmFollowUp,
  type CrmLead,
  type CrmLeadActivity,
  type CrmManualActivityType,
} from '../types/crm.types'

function extractOriginRef(meta: Record<string, unknown> | null | undefined): {
  taskId?: string
  email?: string
} {
  if (!meta) return {}
  const taskId =
    typeof meta.triage_task_id === 'string'
      ? meta.triage_task_id
      : typeof meta.task_id === 'string'
        ? meta.task_id
        : undefined
  const email =
    typeof meta.from_email === 'string'
      ? meta.from_email
      : typeof meta.email === 'string'
        ? meta.email
        : undefined
  return { taskId, email }
}

/** Atalhos de contato do modo aplicativo. */
function ContactShortcuts({ lead }: { lead: CrmLead }) {
  const isMobile = useIsMobile()
  const shortcuts = [
    { label: 'WhatsApp', icon: MessageCircle, href: lead.whatsapp_number ? whatsappUrl(lead.whatsapp_number) : null, external: true },
    { label: 'Ligar', icon: Phone, href: lead.phone ? `tel:${lead.phone}` : null },
    { label: 'E-mail', icon: Mail, href: lead.email ? `mailto:${lead.email}` : null },
  ].filter((item) => item.href)

  if (!isMobile || shortcuts.length === 0) return null

  return (
    <div className="flex gap-2.5">
      {shortcuts.map((item) => (
        <a
          key={item.label}
          href={item.href!}
          {...(item.external ? { target: '_blank', rel: 'noopener noreferrer' } : {})}
          className="flex min-h-16 flex-1 flex-col items-center justify-center gap-1 rounded-xl bg-surface text-[14px] font-medium text-primary shadow-card active:bg-surface-2"
        >
          <item.icon className="size-5.5" aria-hidden="true" />
          {item.label}
        </a>
      ))}
    </div>
  )
}

export default function CrmLeadDetailPage() {
  const { id } = useParams<{ id: string }>()
  const navigate = useNavigate()
  const isMobile = useIsMobile()
  const leave = useLeaveScreen()
  const { can } = usePermissions()

  const leadQuery = useCrmLead(id)
  const stagesQuery = useCrmStages()
  const tagsQuery = useCrmTags()
  const assigneesQuery = useCrmAssignees()

  const updateLead = useUpdateCrmLead()
  const deleteLead = useDeleteCrmLead()
  const createActivity = useCreateCrmLeadActivity()
  const createFollowUp = useCreateCrmFollowUp()
  const updateFollowUp = useUpdateCrmFollowUp()
  const deleteFollowUp = useDeleteCrmFollowUp()
  const convertLead = useConvertCrmLead()

  const [editOpen, setEditOpen] = useState(false)
  const [deleteOpen, setDeleteOpen] = useState(false)
  const [moveOpen, setMoveOpen] = useState(false)

  // Activity modal
  const [activityOpen, setActivityOpen] = useState(false)
  const [activityType, setActivityType] = useState<CrmManualActivityType>('note')
  const [activityBody, setActivityBody] = useState('')
  const [activityError, setActivityError] = useState('')

  // Follow-up modal
  const [followUpOpen, setFollowUpOpen] = useState(false)
  const [followUpTitle, setFollowUpTitle] = useState('')
  const [followUpDueAt, setFollowUpDueAt] = useState('')
  const [followUpAssignee, setFollowUpAssignee] = useState('')
  const [followUpNotes, setFollowUpNotes] = useState('')
  const [followUpError, setFollowUpError] = useState<{ title?: string; dueAt?: string }>({})
  const [followUpToDelete, setFollowUpToDelete] = useState<CrmFollowUp | null>(null)

  // Convert modal
  const [convertError, setConvertError] = useState('')
  const [convertOpen, setConvertOpen] = useState(false)
  const [clientName, setClientName] = useState('')
  const [clientEmail, setClientEmail] = useState('')
  const [clientPhone, setClientPhone] = useState('')
  const [projectName, setProjectName] = useState('')
  const [projectDescription, setProjectDescription] = useState('')

  const lead = leadQuery.data

  const openConvertModal = () => {
    if (!lead) return
    setClientName(lead.company_name || lead.name)
    setClientEmail(lead.email || '')
    setClientPhone(lead.phone || '')
    setProjectName(`Projeto — ${lead.company_name || lead.name}`)
    setProjectDescription(lead.notes || '')
    setConvertOpen(true)
  }

  const handleCreateActivity = () => {
    if (!lead) return
    if (!activityBody.trim()) {
      setActivityError('Descreva a atividade realizada.')
      return
    }
    setActivityError('')
    createActivity.mutate(
      {
        leadId: lead.id,
        payload: { type: activityType, body: activityBody.trim() },
      },
      {
        onSuccess: () => {
          setActivityBody('')
          setActivityType('note')
          setActivityOpen(false)
        },
      },
    )
  }

  const handleCreateFollowUp = () => {
    if (!lead) return
    const errors = {
      title: followUpTitle.trim() ? undefined : 'Informe o título.',
      dueAt: followUpDueAt ? undefined : 'Informe a data e a hora.',
    }
    setFollowUpError(errors)
    if (errors.title || errors.dueAt) return
    createFollowUp.mutate(
      {
        lead_id: lead.id,
        title: followUpTitle.trim(),
        due_at: new Date(followUpDueAt).toISOString(),
        assigned_to: followUpAssignee || null,
        notes: followUpNotes.trim() || null,
      },
      {
        onSuccess: () => {
          setFollowUpTitle('')
          setFollowUpDueAt('')
          setFollowUpAssignee('')
          setFollowUpNotes('')
          setFollowUpOpen(false)
        },
      },
    )
  }

  const handleConvert = () => {
    if (!lead) return
    if (!clientEmail.trim()) {
      setConvertError('Informe o e-mail: ele é obrigatório no cadastro do cliente.')
      return
    }
    setConvertError('')
    convertLead.mutate(
      {
        leadId: lead.id,
        payload: {
          client_name: clientName.trim() || null,
          client_email: clientEmail.trim() || null,
          client_phone: clientPhone.trim() || null,
          project_name: projectName.trim() || null,
          project_description: projectDescription.trim() || null,
        },
      },
      {
        onSuccess: () => setConvertOpen(false),
      },
    )
  }

  if (leadQuery.isLoading) {
    return (
      <Page>
        <PageHeader title="Carregando lead..." />
        <PageContent>
          <div className="grid gap-4 lg:grid-cols-3">
            <Skeleton className="h-64 rounded-2xl lg:col-span-2" />
            <Skeleton className="h-64 rounded-2xl" />
          </div>
        </PageContent>
      </Page>
    )
  }

  if (!lead) {
    return (
      <Page>
        <PageHeader
          title="Lead não encontrado"
          actions={
            <Link to="/crm">
              <Button variant="secondary">
                <ArrowLeft className="size-4" />
                Voltar ao funil
              </Button>
            </Link>
          }
        />
        <PageContent>
          <EmptyState
            icon={User}
            title={isUnreachable(leadQuery.error) ? 'Não foi possível carregar' : 'Lead não encontrado'}
            description={isUnreachable(leadQuery.error) ? 'Verifique sua conexão e tente de novo.' : 'O lead solicitado não existe ou foi removido.'}
            action={isUnreachable(leadQuery.error) ? <Button onClick={() => leadQuery.refetch()}>Tentar de novo</Button> : undefined}
          />
        </PageContent>
      </Page>
    )
  }

  const activities: CrmLeadActivity[] = lead.activities ?? []
  const followUps: CrmFollowUp[] = lead.follow_ups ?? []
  const attributionOrigin = extractOriginRef(lead.attribution)

  return (
    <Page>
      <PageHeader
        title={lead.name}
        description={
          lead.company_name
            ? `${lead.company_name} · ${CRM_STAGE_OUTCOME_LABEL[lead.status]}`
            : CRM_STAGE_OUTCOME_LABEL[lead.status]
        }
        mobileTitle={lead.name}
        primary={{ label: 'Registrar atividade', icon: MessageSquarePlus, onSelect: () => setActivityOpen(true), hidden: !can(Permission.CRM_UPDATE) }}
        menu={[
          { label: 'Editar lead', icon: Pencil, onSelect: () => setEditOpen(true), hidden: !can(Permission.CRM_UPDATE) },
          { label: 'Mover de etapa', icon: ArrowLeftRight, onSelect: () => setMoveOpen(true), hidden: !can(Permission.CRM_UPDATE) },
          { label: 'Agendar follow-up', icon: CalendarClock, onSelect: () => setFollowUpOpen(true), hidden: !can(Permission.CRM_CREATE) },
          {
            label: 'Converter em cliente',
            icon: UserCheck,
            onSelect: openConvertModal,
            hidden: Boolean(lead.converted_at) || !can(Permission.CRM_MANAGE),
          },
          { label: 'Remover lead', icon: Trash2, danger: true, onSelect: () => setDeleteOpen(true), hidden: !can(Permission.CRM_DELETE) },
        ]}
        actions={
          <div className="flex flex-wrap items-center gap-2">
            <Link to="/crm">
              <Button variant="secondary">
                <ArrowLeft className="size-4" />
                Funil
              </Button>
            </Link>
            <Can permission={Permission.CRM_UPDATE}>
              <Button variant="secondary" onClick={() => setActivityOpen(true)}>
                <MessageSquarePlus className="size-4" />
                Registrar atividade
              </Button>
            </Can>
            <Can permission={Permission.CRM_CREATE}>
              <Button variant="secondary" onClick={() => setFollowUpOpen(true)}>
                <CalendarClock className="size-4" />
                Agendar follow-up
              </Button>
            </Can>
            {!lead.converted_at && (
              <Can permission={Permission.CRM_MANAGE}>
                <Button onClick={openConvertModal}>
                  <UserCheck className="size-4" />
                  Converter em cliente
                </Button>
              </Can>
            )}
            <Can permission={Permission.CRM_UPDATE}>
              <Button variant="ghost" onClick={() => setEditOpen(true)} aria-label="Editar lead">
                <Pencil className="size-4" />
              </Button>
            </Can>
            <Can permission={Permission.CRM_DELETE}>
              <Button
                variant="ghost"
                onClick={() => setDeleteOpen(true)}
                aria-label="Remover lead"
                className="text-danger hover:bg-danger-soft hover:text-danger"
              >
                <Trash2 className="size-4" />
              </Button>
            </Can>
          </div>
        }
      />

      <PageContent>
        <ContactShortcuts lead={lead} />
        <div className="grid gap-5 max-md:gap-3 lg:grid-cols-3">
          {/* Coluna principal */}
          <div className="space-y-5 max-md:space-y-3 lg:col-span-2">
            {/* Resumo & Dados principais */}
            <Card>
              <CardHeader
                title="Dados do lead"
                actions={
                  <div className="flex items-center gap-2 max-md:flex-wrap">
                    {lead.stage && (
                      <Badge>
                        <span
                          className="mr-1.5 inline-block size-2 shrink-0 rounded-full"
                          style={{ backgroundColor: getCrmColorHex(lead.stage.color) }}
                        />
                        {lead.stage.name}
                      </Badge>
                    )}
                    {lead.converted_at && <Badge variant="success">Convertido em cliente</Badge>}
                  </div>
                }
              />
              <CardContent>
                <div className="grid gap-4 sm:grid-cols-2 max-md:grid-cols-1 max-md:gap-0 max-md:divide-y max-md:divide-surface-3 max-md:[&>div]:flex max-md:[&>div]:min-h-12 max-md:[&>div]:items-center max-md:[&>div]:justify-between max-md:[&>div]:gap-4 max-md:[&>div]:py-2 max-md:[&>div>:last-child]:text-right">
                  <div>
                    <p className="text-xs font-medium text-muted">Empresa</p>
                    <p className="mt-0.5 flex items-center gap-1.5 text-sm text-foreground">
                      <Building2 className="size-4 text-muted" aria-hidden="true" />
                      {lead.company_name || '—'}
                    </p>
                  </div>

                  <div>
                    <p className="text-xs font-medium text-muted">Valor estimado</p>
                    <p className="mt-0.5 text-sm font-semibold tabular-nums text-foreground">
                      {lead.estimated_value !== null ? formatCurrency(lead.estimated_value) : '—'}
                    </p>
                  </div>

                  <div>
                    <p className="text-xs font-medium text-muted">E-mail</p>
                    <p className="mt-0.5 flex items-center gap-1.5 text-sm text-foreground">
                      <Mail className="size-4 text-muted" aria-hidden="true" />
                      {lead.email ? (
                        <a href={`mailto:${lead.email}`} className="hover:underline">
                          {lead.email}
                        </a>
                      ) : (
                        '—'
                      )}
                    </p>
                  </div>

                  <div>
                    <p className="text-xs font-medium text-muted">Telefone</p>
                    <p className="mt-0.5 flex items-center gap-1.5 text-sm text-foreground">
                      <Phone className="size-4 text-muted" aria-hidden="true" />
                      {lead.whatsapp_number ? (
                        <a
                          href={whatsappUrl(lead.whatsapp_number)}
                          target="_blank"
                          rel="noopener noreferrer"
                          className="hover:underline"
                        >
                          {lead.phone}
                        </a>
                      ) : (
                        lead.phone || '—'
                      )}
                    </p>
                  </div>

                  <div>
                    <p className="text-xs font-medium text-muted">Origem</p>
                    <div className="mt-0.5 flex flex-wrap items-center gap-2 text-sm text-foreground">
                      <span>{lead.source || '—'}</span>
                      {lead.external_ref && (
                        <span className="text-xs text-muted">({lead.external_ref})</span>
                      )}
                      {attributionOrigin.taskId && (
                        <Link
                          to={`/w/tasks/${attributionOrigin.taskId}`}
                          className="inline-flex items-center gap-1 text-xs font-medium text-primary hover:underline"
                        >
                          Card de triagem
                          <ExternalLink className="size-3" />
                        </Link>
                      )}
                    </div>
                  </div>

                  <div>
                    <p className="text-xs font-medium text-muted">Responsável</p>
                    <p className="mt-0.5 flex items-center gap-1.5 text-sm text-foreground">
                      <User className="size-4 text-muted" aria-hidden="true" />
                      {lead.assignee?.name || 'Não atribuído'}
                    </p>
                  </div>

                  <div>
                    <p className="text-xs font-medium text-muted">Tempo na etapa</p>
                    <p className="mt-0.5 flex items-center gap-1.5 text-sm text-foreground">
                      <Clock className="size-4 text-muted" aria-hidden="true" />
                      {formatTimeInStage(lead.stage_changed_at, lead.created_at)}
                    </p>
                  </div>

                  <div>
                    <p className="text-xs font-medium text-muted">Criado em</p>
                    <p className="mt-0.5 text-sm text-foreground">{formatDateTime(lead.created_at)}</p>
                  </div>
                </div>

                {(lead.tags ?? []).length > 0 && (
                  <div className="mt-4 border-t border-surface-3 pt-4">
                    <p className="mb-2 text-xs font-medium text-muted">Tags</p>
                    <div className="flex flex-wrap gap-1.5">
                      {(lead.tags ?? []).map((tag) => (
                        <span
                          key={tag.id}
                          className="inline-flex items-center gap-1.5 rounded-full bg-surface-2 px-2.5 py-1 text-xs font-medium text-foreground"
                        >
                          <span
                            className="size-2 rounded-full"
                            style={{ backgroundColor: getCrmColorHex(tag.color) }}
                          />
                          {tag.name}
                        </span>
                      ))}
                    </div>
                  </div>
                )}

                {lead.notes && (
                  <div className="mt-4 border-t border-surface-3 pt-4">
                    <p className="mb-1 text-xs font-medium text-muted">Observações</p>
                    <p className="whitespace-pre-wrap text-sm text-foreground">{lead.notes}</p>
                  </div>
                )}

                {(lead.client_id || lead.project_id) && (
                  <div className="mt-4 flex flex-wrap items-center gap-3 rounded-xl bg-success-soft/50 px-3.5 py-2.5 text-xs">
                    <Sparkles className="size-4 text-success" aria-hidden="true" />
                    <span className="font-medium text-foreground">
                      Convertido em {formatDateTime(lead.converted_at)}
                    </span>
                    {lead.client_id && (
                      <Link
                        to={`/w/clients/${lead.client_id}`}
                        className="font-medium text-primary hover:underline"
                      >
                        Abrir cliente
                      </Link>
                    )}
                    {lead.project_id && (
                      <Link
                        to={`/w/projects/${lead.project_id}`}
                        className="font-medium text-primary hover:underline"
                      >
                        Abrir projeto
                      </Link>
                    )}
                  </div>
                )}
              </CardContent>
            </Card>

            <LeadConversation leadId={lead.id} />

            {/* Histórico de atividades */}
            <Card>
              <CardHeader
                title={`Histórico de atividades (${activities.length})`}
                actions={
                  <Can permission={Permission.CRM_UPDATE}>
                    <Button size="sm" variant="secondary" onClick={() => setActivityOpen(true)}>
                      <MessageSquarePlus className="size-3.5" />
                      Registrar atividade
                    </Button>
                  </Can>
                }
              />
              <CardContent>
                {activities.length === 0 ? (
                  <p className="text-sm text-muted">Nenhuma atividade registrada ainda.</p>
                ) : (
                  <div className="space-y-3">
                    {activities.map((activity) => {
                      const origin = extractOriginRef(activity.meta)
                      return (
                        <div
                          key={activity.id}
                          className="rounded-xl border border-surface-3 bg-surface-2/40 p-3.5"
                        >
                          <div className="flex flex-wrap items-center justify-between gap-2">
                            <div className="flex items-center gap-2">
                              <Badge>{CRM_ACTIVITY_LABEL[activity.type] ?? activity.type}</Badge>
                              <span className="text-xs font-medium text-foreground">
                                {activity.user?.name ?? 'Sistema'}
                              </span>
                            </div>
                            <span className="text-xs text-muted">
                              {formatDateTime(activity.created_at)}
                            </span>
                          </div>
                          <p className="mt-2 whitespace-pre-wrap text-sm text-foreground">
                            {activity.body}
                          </p>
                          {(origin.taskId || origin.email) && (
                            <div className="mt-2 flex flex-wrap items-center gap-3 text-xs text-muted">
                              {origin.email && (
                                <span className="inline-flex items-center gap-1">
                                  <Mail className="size-3.5" />
                                  {origin.email}
                                </span>
                              )}
                              {origin.taskId && (
                                <Link
                                  to={`/w/tasks/${origin.taskId}`}
                                  className="inline-flex items-center gap-1 font-medium text-primary hover:underline"
                                >
                                  Ver card de triagem
                                  <ExternalLink className="size-3" />
                                </Link>
                              )}
                            </div>
                          )}
                        </div>
                      )
                    })}
                  </div>
                )}
              </CardContent>
            </Card>
          </div>

          {/* Coluna lateral: Follow-ups */}
          <div className="space-y-5 max-md:row-start-1">
            <Card>
              <CardHeader
                title={`Follow-ups (${followUps.length})`}
                actions={
                  <Can permission={Permission.CRM_CREATE}>
                    <Button size="sm" variant="secondary" onClick={() => setFollowUpOpen(true)}>
                      <CalendarClock className="size-3.5" />
                      Agendar
                    </Button>
                  </Can>
                }
              />
              <CardContent>
                {followUps.length === 0 ? (
                  <p className="text-sm text-muted">Nenhum follow-up agendado.</p>
                ) : (
                  <div className="space-y-3">
                    {followUps.map((item) => {
                      const overdue =
                        !item.is_completed &&
                        !item.sent_by_sdr &&
                        item.due_at !== null &&
                        new Date(item.due_at).getTime() < Date.now()
                      return (
                        <div
                          key={item.id}
                          className="rounded-xl border border-surface-3 bg-surface-2/40 p-3"
                        >
                          <div className="flex items-start justify-between gap-2">
                            <button
                              type="button"
                              disabled={!can(Permission.CRM_UPDATE) || updateFollowUp.isPending}
                              onClick={() =>
                                updateFollowUp.mutate({
                                  id: item.id,
                                  payload: { completed: !item.is_completed },
                                })
                              }
                              className="mt-0.5 shrink-0 text-muted max-md:-m-3 max-md:flex max-md:size-11 max-md:items-center max-md:justify-center max-md:[&>svg]:size-5.5 transition-colors hover:text-primary disabled:cursor-default"
                              aria-label={
                                item.is_completed ? 'Reabrir follow-up' : 'Concluir follow-up'
                              }
                            >
                              {item.is_completed ? (
                                <CheckCircle2 className="size-4 text-success" />
                              ) : (
                                <Circle className="size-4" />
                              )}
                            </button>
                            <div className="min-w-0 flex-1">
                              <p
                                className={`text-sm font-medium ${
                                  item.is_completed ? 'line-through text-muted' : 'text-foreground'
                                }`}
                              >
                                {item.title}
                              </p>
                              <p
                                className={`mt-0.5 text-xs ${
                                  overdue ? 'font-medium text-danger' : 'text-muted'
                                }`}
                              >
                                {formatDateTime(item.due_at)}
                                {overdue ? ' · Atrasado' : ''}
                              </p>
                              {item.sent_by_sdr && (
                                <p className="mt-0.5 text-xs text-muted">
                                  {item.is_completed ? 'Pelo SDR' : 'O SDR envia sozinho'}
                                </p>
                              )}
                              {item.assignee && (
                                <p className="mt-0.5 text-xs text-muted">
                                  Resp.: {item.assignee.name}
                                </p>
                              )}
                              {item.notes && (
                                <p className="mt-1 whitespace-pre-wrap text-xs text-muted">
                                  {item.notes}
                                </p>
                              )}
                            </div>
                            {can(Permission.CRM_DELETE) && (
                              <Button
                                variant="ghost"
                                size="sm"
                                onClick={() => setFollowUpToDelete(item)}
                                aria-label={`Remover follow-up ${item.title}`}
                                className="text-danger hover:bg-danger-soft hover:text-danger"
                              >
                                <Trash2 className="size-3.5" />
                              </Button>
                            )}
                          </div>
                        </div>
                      )
                    })}
                  </div>
                )}
              </CardContent>
            </Card>
          </div>
        </div>
      </PageContent>

      {/* Modal Editar Lead */}
      <LeadFormModal
        open={editOpen}
        onClose={() => setEditOpen(false)}
        lead={lead}
        stages={stagesQuery.data ?? []}
        tags={tagsQuery.data ?? []}
        assignees={assigneesQuery.data ?? []}
        saving={updateLead.isPending}
        onSubmit={(payload) => {
          updateLead.mutate({ id: lead.id, payload }, { onSuccess: () => setEditOpen(false) })
        }}
      />

      {/* Modal Registrar Atividade */}
      <Modal
        open={activityOpen}
        onClose={() => setActivityOpen(false)}
        title="Registrar atividade"
        footer={
          <div className="flex justify-end gap-2">
            <Button
              variant="secondary"
              onClick={() => setActivityOpen(false)}
              disabled={createActivity.isPending}
            >
              Cancelar
            </Button>
            <Button onClick={handleCreateActivity} loading={createActivity.isPending}>
              Salvar atividade
            </Button>
          </div>
        }
      >
        <div className="space-y-4">
          <Field label="Tipo de atividade" required>
            <Select
              value={activityType}
              onChange={(e) => setActivityType(e.target.value as CrmManualActivityType)}
              options={CRM_MANUAL_ACTIVITY_OPTIONS}
            />
          </Field>
          <Field label="Descrição" required error={activityError}>
            <Textarea
              rows={4}
              value={activityBody}
              onChange={(e) => setActivityBody(e.target.value)}
              placeholder="Resumo da ligação, reunião, e-mail ou anotação..."
            />
          </Field>
        </div>
      </Modal>

      {/* Modal Agendar Follow-up */}
      <Modal
        open={followUpOpen}
        onClose={() => setFollowUpOpen(false)}
        title="Agendar follow-up"
        footer={
          <div className="flex justify-end gap-2">
            <Button
              variant="secondary"
              onClick={() => setFollowUpOpen(false)}
              disabled={createFollowUp.isPending}
            >
              Cancelar
            </Button>
            <Button onClick={handleCreateFollowUp} loading={createFollowUp.isPending}>
              Agendar
            </Button>
          </div>
        }
      >
        <div className="space-y-4">
          <Field label="Título" required error={followUpError.title}>
            <Input
              value={followUpTitle}
              onChange={(e) => setFollowUpTitle(e.target.value)}
              placeholder="Ex.: Enviar proposta revisada"
            />
          </Field>

          <div className="grid gap-4 sm:grid-cols-2">
            <Field label="Data e hora" required error={followUpError.dueAt}>
              <Input
                type="datetime-local"
                value={followUpDueAt}
                onChange={(e) => setFollowUpDueAt(e.target.value)}
              />
            </Field>
            <Field label="Responsável">
              <Select
                value={followUpAssignee}
                onChange={(e) => setFollowUpAssignee(e.target.value)}
                options={[
                  { value: '', label: 'Não atribuído' },
                  ...(assigneesQuery.data ?? []).map((u) => ({ value: u.id, label: u.name })),
                ]}
              />
            </Field>
          </div>

          <Field label="Observações">
            <Textarea
              rows={3}
              value={followUpNotes}
              onChange={(e) => setFollowUpNotes(e.target.value)}
              placeholder="Detalhes adicionais..."
            />
          </Field>
        </div>
      </Modal>

      {/* Modal Converter em Cliente */}
      <Modal
        open={convertOpen}
        onClose={() => setConvertOpen(false)}
        title="Converter lead em cliente"
        footer={
          <div className="flex justify-end gap-2">
            <Button
              variant="secondary"
              onClick={() => setConvertOpen(false)}
              disabled={convertLead.isPending}
            >
              Cancelar
            </Button>
            <Button onClick={handleConvert} loading={convertLead.isPending}>
              Converter agora
            </Button>
          </div>
        }
      >
        <div className="space-y-4">
          <p className="text-sm text-muted">
            Esta ação cria o cadastro de cliente e um projeto inicial no Workspace, vinculando-os a
            este lead.
          </p>
          <Field label="Nome do cliente">
            <Input value={clientName} onChange={(e) => setClientName(e.target.value)} />
          </Field>
          <div className="grid gap-4 sm:grid-cols-2">
            <Field label="E-mail do cliente" required error={convertError}>
              <Input
                type="email"
                value={clientEmail}
                onChange={(e) => setClientEmail(e.target.value)}
              />
            </Field>
            <Field label="Telefone do cliente">
              <Input type="tel" value={clientPhone} onChange={(e) => setClientPhone(e.target.value)} />
            </Field>
          </div>
          <Field label="Nome do projeto inicial">
            <Input value={projectName} onChange={(e) => setProjectName(e.target.value)} />
          </Field>
          <Field label="Descrição do projeto">
            <Textarea
              rows={3}
              value={projectDescription}
              onChange={(e) => setProjectDescription(e.target.value)}
            />
          </Field>
        </div>
      </Modal>

      <MoveSheet
        open={moveOpen}
        onClose={() => setMoveOpen(false)}
        itemName={lead.name}
        lanes={(stagesQuery.data ?? []).map((stage) => ({ id: stage.id, label: stage.name, color: getCrmColorHex(stage.color) }))}
        currentId={lead.stage?.id}
        onMove={(stageId) => updateLead.mutate({ id: lead.id, payload: { stage_id: stageId } })}
      />

      <ConfirmDialog
        open={Boolean(followUpToDelete)}
        onClose={() => setFollowUpToDelete(null)}
        onConfirm={() => {
          if (followUpToDelete) deleteFollowUp.mutate(followUpToDelete.id, { onSettled: () => setFollowUpToDelete(null) })
        }}
        loading={deleteFollowUp.isPending}
        title="Remover follow-up"
        description={`Tem certeza que deseja remover "${followUpToDelete?.title}"?`}
        confirmLabel="Remover"
        variant="danger"
      />

      {/* Confirmar Exclusão */}
      <ConfirmDialog
        open={deleteOpen}
        onClose={() => setDeleteOpen(false)}
        onConfirm={() => {
          deleteLead.mutate(lead.id, {
            onSuccess: () => (isMobile ? leave('/crm') : navigate('/crm')),
          })
        }}
        loading={deleteLead.isPending}
        title="Remover lead"
        description={`Tem certeza que deseja remover o lead "${lead.name}"?`}
        confirmLabel="Remover"
        variant="danger"
      />
    </Page>
  )
}
