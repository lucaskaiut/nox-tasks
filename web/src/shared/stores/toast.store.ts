import { create } from 'zustand'

export type ToastType = 'success' | 'error' | 'info' | 'warning'

export interface ToastItem {
  id: number
  type: ToastType
  title: string
  description?: string
}

interface ToastState {
  toasts: ToastItem[]
  push: (toast: Omit<ToastItem, 'id'>) => void
  dismiss: (id: number) => void
  dismissTitle: (title: string) => void
}

const TOAST_DURATION = 5000

/** No celular o aviso cobre o topo da tela: confirmação simples sai logo. */
const toastDuration = (item: Omit<ToastItem, 'id'>) =>
  item.type === 'success' && window.matchMedia('(max-width: 767.98px)').matches ? 2500 : TOAST_DURATION

let nextId = 0

export const useToastStore = create<ToastState>()((set, get) => ({
  toasts: [],

  push: (item) => {
    // Novas tentativas repetem o mesmo erro: um aviso basta.
    if (get().toasts.some((t) => t.type === item.type && t.title === item.title && t.description === item.description)) return
    const id = ++nextId

    set((state) => ({ toasts: [...state.toasts.slice(-4), { ...item, id }] }))

    window.setTimeout(() => get().dismiss(id), toastDuration(item))
  },

  dismissTitle: (title) => {
    if (get().toasts.some((t) => t.title === title)) set((state) => ({ toasts: state.toasts.filter((t) => t.title !== title) }))
  },

  dismiss: (id) => set((state) => ({ toasts: state.toasts.filter((t) => t.id !== id) })),
}))

export const toast = {
  success: (title: string, description?: string) =>
    useToastStore.getState().push({ type: 'success', title, description }),
  error: (title: string, description?: string) =>
    useToastStore.getState().push({ type: 'error', title, description }),
  info: (title: string, description?: string) =>
    useToastStore.getState().push({ type: 'info', title, description }),
  warning: (title: string, description?: string) =>
    useToastStore.getState().push({ type: 'warning', title, description }),
}
