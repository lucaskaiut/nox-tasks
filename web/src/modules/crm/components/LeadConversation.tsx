import { useEffect, useRef } from 'react'
import { Button, Card, CardContent, CardHeader } from '@/shared/design-system'
import { cn } from '@/shared/utils/cn'
import { formatDateTime } from '@/shared/utils/format'
import { useCrmWhatsAppMessages } from '../hooks/useCrm'
import type { CrmWhatsAppMessage } from '../types/crm.types'
import { LeadSdr } from './LeadSdr'

const AUTHOR_LABEL: Record<CrmWhatsAppMessage['author'], string> = { lead: 'Lead', team: 'Equipe', sdr: 'SDR' }

const STATUS_LABEL: Record<NonNullable<CrmWhatsAppMessage['status']>, string> = {
  pending: 'Enviando',
  sent: 'Enviada',
  delivered: 'Entregue',
  read: 'Lida',
  failed: 'Não enviada',
}

const TYPE_LABEL: Record<string, string> = {
  audio: 'Áudio',
  image: 'Imagem',
  video: 'Vídeo',
  document: 'Documento',
  sticker: 'Figurinha',
  location: 'Localização',
  contacts: 'Contato',
  reaction: 'Reação',
}

/** Conversa do lead com o número comercial. Fica oculta enquanto não houver mensagem. */
export function LeadConversation({ leadId }: { leadId: string }) {
  const { data: messages = [], isError, refetch } = useCrmWhatsAppMessages(leadId)
  const listRef = useRef<HTMLDivElement>(null)
  const lastId = messages.at(-1)?.id

  useEffect(() => {
    listRef.current?.scrollTo({ top: listRef.current.scrollHeight })
  }, [lastId])

  if (messages.length === 0 && !isError) return null

  return (
    <Card>
      <CardHeader title="Conversa no WhatsApp" />
      <CardContent>
        {messages.length === 0 ? (
          <div className="flex flex-wrap items-center gap-3 text-sm text-muted">
            Não foi possível carregar a conversa.
            <Button size="sm" variant="secondary" onClick={() => refetch()}>
              Tentar de novo
            </Button>
          </div>
        ) : (
          <div
            ref={listRef}
            tabIndex={0}
            role="log"
            aria-label="Mensagens do WhatsApp"
            className="flex max-h-120 flex-col gap-2.5 overflow-y-auto"
          >
            {messages.map((message) => (
              <Message key={message.id} message={message} />
            ))}
          </div>
        )}
        {messages.length > 0 && <LeadSdr leadId={leadId} />}
      </CardContent>
    </Card>
  )
}

function Message({ message }: { message: CrmWhatsAppMessage }) {
  const fromLead = message.author === 'lead'
  const kind = message.type === 'text' ? null : (TYPE_LABEL[message.type] ?? 'Mensagem sem texto')
  const failed = message.status === 'failed'

  return (
    <div
      className={cn(
        'max-w-[85%] rounded-xl px-3.5 py-2.5 text-sm text-foreground',
        fromLead ? 'self-start bg-surface-2' : 'self-end bg-primary-soft',
      )}
    >
      {kind && !message.body && <p className="text-muted">{kind}</p>}
      {message.body && <p className="break-words whitespace-pre-wrap">{message.body}</p>}
      {message.transcription && (
        <p className="mt-1 break-words whitespace-pre-wrap">
          <span className="text-muted">Transcrição: </span>
          {message.transcription}
        </p>
      )}
      <p className={cn('mt-1 text-xs', failed ? 'text-danger' : 'text-muted')}>
        {AUTHOR_LABEL[message.author]}, {formatDateTime(message.occurred_at)}
        {message.status && ` · ${STATUS_LABEL[message.status]}`}
        {failed && message.error && `: ${message.error}`}
      </p>
    </div>
  )
}
