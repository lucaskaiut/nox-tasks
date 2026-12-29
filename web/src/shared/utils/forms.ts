import type { FieldValues, Path, UseFormReturn } from 'react-hook-form'
import type { ApiError } from '@/shared/api/errors'

/**
 * Aplica erros de validação (422) da API nos campos do formulário.
 */
export function applyApiErrorsToForm<T extends FieldValues, TOutput = T>(
  form: UseFormReturn<T, unknown, TOutput>,
  error: ApiError,
): void {
  Object.entries(error.fieldErrors).forEach(([field, messages], index) => {
    // O campo pode estar fora da tela: o foco rola até o primeiro erro.
    form.setError(field as Path<T>, { type: 'server', message: messages[0] }, { shouldFocus: index === 0 })
  })
}
