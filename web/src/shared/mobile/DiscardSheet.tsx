import { BottomSheet } from './BottomSheet'

/** Confirmação antes de perder o que foi digitado. */
export function DiscardSheet({ open, onKeep, onDiscard }: { open: boolean; onKeep: () => void; onDiscard: () => void }) {
  return (
    <BottomSheet
      open={open}
      onClose={onKeep}
      role="alertdialog"
      title="Descartar alterações?"
      description="O que você preencheu nesta tela será perdido."
      footer={
        <div className="flex gap-2">
          <button type="button" onClick={onKeep} className="h-12 flex-1 rounded-ws-lg bg-ws-hover text-[16px] font-medium text-ws-ink">
            Continuar editando
          </button>
          <button type="button" onClick={onDiscard} className="h-12 flex-1 rounded-ws-lg bg-ws-danger text-[16px] font-medium text-white">
            Descartar
          </button>
        </div>
      }
    />
  )
}
