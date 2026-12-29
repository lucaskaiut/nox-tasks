import { useNavigate } from 'react-router'
import { cn } from '@/shared/utils/cn'
import { BottomSheet } from './BottomSheet'
import { visibleActions, type AppAction } from './types'

export function ActionSheet({
  open,
  onClose,
  title,
  description,
  actions,
}: {
  open: boolean
  onClose: () => void
  title?: string
  description?: string
  actions: AppAction[]
}) {
  const navigate = useNavigate()

  return (
    <BottomSheet open={open} onClose={onClose} title={title} description={description} bodyClassName="px-2">
      <div role="menu" className="flex flex-col">
        {visibleActions(actions).map((action) => (
          <button
            key={action.label}
            type="button"
            role="menuitem"
            disabled={action.disabled}
            onClick={() => {
              onClose()
              action.onSelect?.()
              if (action.to) navigate(action.to)
            }}
            className={cn(
              'flex min-h-13 items-center gap-4 rounded-ws-lg px-3 text-left text-[16px] active:bg-ws-hover disabled:opacity-40',
              action.danger ? 'text-ws-danger' : 'text-ws-ink',
            )}
          >
            <action.icon className={cn('size-5 shrink-0', !action.danger && 'text-ws-ink-2')} aria-hidden="true" />
            <span className="min-w-0 flex-1 truncate">{action.label}</span>
          </button>
        ))}
      </div>
    </BottomSheet>
  )
}
