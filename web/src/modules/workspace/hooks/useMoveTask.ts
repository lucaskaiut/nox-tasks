import { useMutation, useQueryClient, type QueryKey } from '@tanstack/react-query'
import { toast } from '@/shared/stores/toast.store'
import { moveTaskInBoard, placeOf, type BoardData, type TaskPlace } from '../lib/boardMove'
import { wsApi } from '../services/workspace.api'
import { wsKeys } from './keys'

const MOVE_KEY = ['ws', 'move-task'] as const

type MoveArgs = TaskPlace & { id: string }

/** Quadro geral (qualquer filtro) e quadros de projeto. */
const isBoardKey = (key: QueryKey) => key[0] === 'ws' && (key[1] === 'board' || key[1] === 'project-board')
const boardFilter = { predicate: (query: { queryKey: QueryKey }) => isBoardKey(query.queryKey) }

/**
 * Movimentação otimista: o cache muda antes da API responder e, em caso de
 * erro, só o card que falhou volta ao lugar. O `scope` envia os movimentos em
 * ordem, pois cada um se apoia na posição deixada pelo anterior.
 */
export function useMoveTask() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationKey: MOVE_KEY,
    scope: { id: 'ws-move-task' },
    mutationFn: ({ id, columnId, afterId }: MoveArgs) =>
      wsApi.tasks.move(id, afterId ? { column_id: columnId, after_id: afterId } : { column_id: columnId, position: 0 }),
    onMutate: async ({ id, columnId, afterId }) => {
      // Um refetch em andamento traria o card de volta para a posição antiga.
      await queryClient.cancelQueries(boardFilter)

      const previous: Array<[QueryKey, TaskPlace]> = []
      for (const [key, data] of queryClient.getQueriesData<BoardData>(boardFilter)) {
        const place = data && placeOf(data, id)
        if (!place) continue
        previous.push([key, place])
        queryClient.setQueryData<BoardData>(key, moveTaskInBoard(data, id, { columnId, afterId }))
      }

      return { previous }
    },
    onError: (error: { status?: number; message?: string }, { id, columnId }, context) => {
      for (const [key, place] of context?.previous ?? []) {
        queryClient.setQueryData<BoardData>(key, (data) =>
          // Se o card já foi movido de novo, o movimento mais recente prevalece.
          data && placeOf(data, id)?.columnId === columnId ? moveTaskInBoard(data, id, place) : data,
        )
      }
      toast.error('Não foi possível mover a tarefa', error?.status === 422 && error.message ? error.message : 'A alteração foi desfeita.')
    },
    onSettled: () => {
      // Só o último movimento pendente recarrega; antes disso o servidor ainda está atrasado.
      if (queryClient.isMutating({ mutationKey: MOVE_KEY }) === 1) void queryClient.invalidateQueries({ queryKey: wsKeys.all })
    },
  })
}
