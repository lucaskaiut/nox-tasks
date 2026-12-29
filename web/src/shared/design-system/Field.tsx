import { cloneElement, isValidElement, useId, type ReactElement, type ReactNode } from 'react'
import { cn } from '@/shared/utils/cn'

export interface FieldProps {
  label?: ReactNode
  hint?: string
  error?: string
  required?: boolean
  htmlFor?: string
  className?: string
  children: ReactNode
}

interface ControlProps {
  id?: string
  'aria-describedby'?: string
}

/**
 * Wrapper de campo de formulário: label + controle + hint/erro.
 */
export function Field({ label, hint, error, required, htmlFor, className, children }: FieldProps) {
  const generated = useId()
  // Controle único sem id: liga rótulo e mensagem a ele. Grupos (div) ficam como estão.
  const control = !htmlFor && isValidElement(children) && typeof children.type !== 'string' ? (children as ReactElement<ControlProps>) : null
  const id = htmlFor ?? control?.props.id ?? (control ? generated : undefined)
  const messageId = error || hint ? `${generated}-message` : undefined

  return (
    <div className={cn('space-y-1.5', className)}>
      {label && (
        <label htmlFor={id} className="block text-[13px] font-medium text-foreground">
          {label}
          {required && (
            <span className="ml-0.5 text-danger" aria-hidden="true">
              *
            </span>
          )}
        </label>
      )}
      {control ? cloneElement(control, { id, 'aria-describedby': messageId }) : children}
      {error ? (
        <p id={messageId} className="text-[13px] text-danger" role="alert">
          {error}
        </p>
      ) : (
        hint && <p id={messageId} className="text-[13px] text-muted">{hint}</p>
      )}
    </div>
  )
}
