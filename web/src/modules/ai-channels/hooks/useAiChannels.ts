import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { queryKeys } from '@/shared/constants/query-keys'
import { toast } from '@/shared/stores/toast.store'
import { aiChannelsService, type AiChannelPayload } from '../services/ai-channels.service'

export function useAiChannels() {
  return useQuery({ queryKey: queryKeys.aiChannels.list(), queryFn: aiChannelsService.list })
}

export function useAiDrivers() {
  return useQuery({ queryKey: queryKeys.aiChannels.drivers(), queryFn: aiChannelsService.drivers, staleTime: Infinity })
}

/** O canal também aparece na escolha do SDR. */
function useRefresh() {
  const qc = useQueryClient()
  return () => {
    qc.invalidateQueries({ queryKey: queryKeys.aiChannels.list() })
    qc.invalidateQueries({ queryKey: queryKeys.crm.sdrSettings() })
  }
}

export function useSaveAiChannel() {
  const refresh = useRefresh()
  return useMutation({
    mutationFn: ({ id, payload }: { id: string | null; payload: AiChannelPayload }) => aiChannelsService.save(id, payload),
    onSuccess: () => {
      refresh()
      toast.success('Canal salvo', 'Use "Testar conexão" para conferir a credencial.')
    },
  })
}

export function useCheckAiChannel() {
  const refresh = useRefresh()
  return useMutation({ mutationFn: aiChannelsService.check, onSettled: refresh })
}

export function useDeleteAiChannel() {
  const refresh = useRefresh()
  return useMutation({
    mutationFn: aiChannelsService.remove,
    onSuccess: () => {
      refresh()
      toast.success('Canal excluído', 'A credencial também foi apagada.')
    },
  })
}
