/** Folhas abertas (a última é a de cima) e formulário de página com alterações. */
const sheets: Array<() => void> = []
let dirtyForm: HTMLFormElement | null = null

let bypass = false

/** A próxima navegação é do próprio app (ex.: após excluir), não um "voltar" da pessoa. */
export const allowNextNavigation = () => {
  bypass = true
}

export function consumeBypass() {
  const allowed = bypass
  bypass = false

  return allowed
}

export function registerSheet(close: () => void) {
  sheets.push(close)

  return () => {
    const index = sheets.lastIndexOf(close)
    if (index >= 0) sheets.splice(index, 1)
  }
}

export const topSheet = () => sheets.at(-1)

export const hasDirtyForm = () => Boolean(dirtyForm?.isConnected)

/**
 * Marca o formulário como alterado ao digitar ou acionar um controle dele.
 * O envio não limpa: pode falhar. Após salvar, a tela sai por `useLeaveScreen`, que não pergunta.
 */
export function watchForm(form: HTMLFormElement) {
  const onChange = () => {
    dirtyForm = form
  }
  const onClick = (event: MouseEvent) => {
    if ((event.target as HTMLElement).closest('button[type=button]:not([aria-haspopup], [aria-expanded])')) onChange()
  }
  form.addEventListener('input', onChange)
  form.addEventListener('click', onClick)

  return () => {
    form.removeEventListener('input', onChange)
    form.removeEventListener('click', onClick)
    if (dirtyForm === form) dirtyForm = null
  }
}
