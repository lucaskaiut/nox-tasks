import { useNavigate } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { Bell, CheckCheck } from 'lucide-react'
import { cn } from '@/shared/utils/cn'
import { Button, Empty, LoadingBlock, PageHeader } from '../ui'
import { wsKeys } from '../hooks/keys'
import { useWsMutation } from '../hooks/useWorkspace'
import { relative } from '../lib/format'
import { wsApi } from '../services/workspace.api'

export default function NotificationsPage() {
  const navigate = useNavigate()
  const notifications = useQuery({ queryKey: wsKeys.notifications, queryFn: () => wsApi.notifications.list({ per_page: 50 }) })
  const readAll = useWsMutation(() => wsApi.notifications.readAll())
  const read = useWsMutation((id: string) => wsApi.notifications.read(id))

  return (
    <div className="ws-rise mx-auto max-w-3xl">
      <PageHeader
        eyebrow="Central"
        title="Notificações"
        menu={[{ label: 'Marcar todas como lidas', icon: CheckCheck, onSelect: () => readAll.mutate(undefined), hidden: !notifications.data?.meta.unread }]}
        actions={
          (notifications.data?.meta.unread ?? 0) > 0 && (
            <Button size="sm" icon={<CheckCheck className="size-3.5" />} onClick={() => readAll.mutate(undefined)}>
              Marcar todas como lidas
            </Button>
          )
        }
      />
      {notifications.isLoading ? (
        <LoadingBlock />
      ) : notifications.data?.data.length ? (
        <ul className="rounded-ws bg-ws-panel p-1.5 shadow-ws max-md:overflow-hidden max-md:rounded-ws-lg max-md:p-0 max-md:shadow-ws-xs">
          {notifications.data.data.map((item) => (
            <li key={item.id}>
              <button
                type="button"
                onClick={async () => {
                  if (!item.read_at) await read.mutateAsync(item.id)
                  if (item.task_id) navigate(`/w/tasks/${item.task_id}${/coment/i.test(item.title) ? '?tab=comments' : ''}`)
                  else if (item.lead_id) navigate(`/crm/leads/${item.lead_id}`)
                  else if (item.project_id) navigate(`/w/projects/${item.project_id}`)
                }}
                className={cn('flex w-full gap-3 rounded-ws-sm px-3 py-3 text-left hover:bg-ws-hover max-md:rounded-none max-md:border-b max-md:border-ws-line max-md:px-4 max-md:py-3.5', !item.read_at && 'bg-ws-accent-tint/40')}
              >
                <span className={cn('mt-1.5 size-2 shrink-0 rounded-full', item.read_at ? 'bg-transparent' : 'bg-ws-accent')} aria-label={item.read_at ? undefined : 'Não lida'} />
                <span className="min-w-0 flex-1">
                  <span className="block text-[13.5px] font-medium text-ws-ink">{item.title}</span>
                  <span className="block text-[13px] text-ws-ink-2">{item.message}</span>
                  <span className="mt-1 block tabular-nums text-[11px] text-ws-ink-3">
                    {item.project_name && `${item.project_name} · `}
                    {relative(item.created_at)}
                  </span>
                </span>
              </button>
            </li>
          ))}
        </ul>
      ) : (
        <Empty icon={Bell} title="Tudo em dia" description="Você será avisado sobre atribuições, comentários, prazos e conclusões." />
      )}
    </div>
  )
}
