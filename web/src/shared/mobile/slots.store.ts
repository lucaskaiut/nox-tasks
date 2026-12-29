import { create } from 'zustand'

/** Pontos do shell em que cada tela projeta seu cabeçalho e sua ação principal. */
interface SlotsState {
  header: HTMLElement | null
  fab: HTMLElement | null
  setHeader: (element: HTMLElement | null) => void
  setFab: (element: HTMLElement | null) => void
}

export const useMobileSlots = create<SlotsState>()((set) => ({
  header: null,
  fab: null,
  setHeader: (header) => set({ header }),
  setFab: (fab) => set({ fab }),
}))
