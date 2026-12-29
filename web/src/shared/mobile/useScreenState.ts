import { useEffect, useState, type Dispatch, type SetStateAction } from 'react'
import { useLocation } from 'react-router'

const memory = new Map<string, unknown>()

/** Ao sair da conta: rascunhos e filtros não passam para a próxima pessoa. */
export const clearScreenState = () => memory.clear()

/** Rascunho que acompanha o item (ex.: comentário de uma tarefa), não a visita à tela. */
export function useDraft<T>(id: string, initial: T): [T, Dispatch<SetStateAction<T>>] {
  const [value, setValue] = useState<T>(() => (memory.has(id) ? (memory.get(id) as T) : initial))

  useEffect(() => {
    memory.set(id, value)
  }, [id, value])

  return [value, setValue]
}

/**
 * `useState` que sobrevive ao ir e voltar: o valor pertence à entrada do histórico.
 * Voltar para a tela a encontra como estava; abri-la de novo começa do zero.
 */
export function useScreenState<T>(name: string, initial: T): [T, Dispatch<SetStateAction<T>>] {
  const { key } = useLocation()
  const id = `${key}:${name}`
  const [value, setValue] = useState<T>(() => (memory.has(id) ? (memory.get(id) as T) : initial))

  useEffect(() => {
    memory.set(id, value)
  }, [id, value])

  return [value, setValue]
}
