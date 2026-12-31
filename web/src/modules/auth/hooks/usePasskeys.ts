import { useEffect, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { create } from 'zustand'
import { isApiError } from '@/shared/api/errors'
import { queryKeys } from '@/shared/constants/query-keys'
import { toast } from '@/shared/stores/toast.store'
import { supportsPasskeys } from '../lib/webauthn'
import { passkeyService, type Passkey } from '../services/passkey.service'

const DEVICE_KEY = 'nox-passkey-id'
const DISMISSED_KEY = 'nox-passkey-dismissed'

/** Digital ativada neste aparelho, se houver. */
export const currentPasskeyId = () => localStorage.getItem(DEVICE_KEY)
export const rememberPasskey = (credentialId: string) => localStorage.setItem(DEVICE_KEY, credentialId)

/** Convite para ativar, aberto logo após o login com senha. */
export const usePasskeyOffer = create<{ open: boolean }>()(() => ({ open: false }))

export async function offerPasskey(): Promise<void> {
  if (currentPasskeyId() || localStorage.getItem(DISMISSED_KEY)) return
  if (await supportsPasskeys()) usePasskeyOffer.setState({ open: true })
}

export function closePasskeyOffer(): void {
  localStorage.setItem(DISMISSED_KEY, '1')
  usePasskeyOffer.setState({ open: false })
}

/** `null` enquanto o navegador responde. */
export function usePasskeySupport(): boolean | null {
  const [supported, setSupported] = useState<boolean | null>(null)

  useEffect(() => {
    let active = true
    void supportsPasskeys().then((value) => active && setSupported(value))

    return () => {
      active = false
    }
  }, [])

  return supported
}

const errorName = (error: unknown) => (error instanceof Error ? error.name : '')

export function passkeyLoginError(error: unknown): string {
  if (isApiError(error)) return Object.values(error.fieldErrors).flat()[0] ?? error.message
  if (errorName(error) === 'NotAllowedError') return 'A entrada com digital não foi concluída. Se ainda não ativou neste aparelho, entre com a senha primeiro.'

  return 'Não foi possível usar a digital agora. Entre com e-mail e senha.'
}

export const usePasskeys = () => useQuery({ queryKey: queryKeys.passkeys, queryFn: passkeyService.list })

export function useEnablePasskey() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (password?: string) => passkeyService.enable(password),
    onSuccess: (passkey) => {
      rememberPasskey(passkey.credential_id)
      void queryClient.invalidateQueries({ queryKey: queryKeys.passkeys })
      toast.success('Digital ativada', 'Na próxima vez, entre sem digitar a senha.')
    },
    onError: (error) => {
      // Respostas da API já são avisadas em `shared/api/http.ts`; 423 pede a senha na tela.
      if (isApiError(error)) return
      if (errorName(error) === 'InvalidStateError') toast.info('Já está ativada', 'Este aparelho já pode entrar com digital.')
      else if (errorName(error) === 'NotAllowedError') toast.info('Ativação cancelada', 'Você pode tentar de novo quando quiser.')
      else toast.error('Não foi possível ativar', 'O aparelho não concluiu a leitura. Tente de novo.')
    },
  })
}

export function useRemovePasskey() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (passkey: Passkey) => passkeyService.remove(passkey.id),
    onSuccess: (_data, passkey) => {
      if (passkey.credential_id === currentPasskeyId()) localStorage.removeItem(DEVICE_KEY)
      void queryClient.invalidateQueries({ queryKey: queryKeys.passkeys })
      toast.success('Aparelho removido')
    },
  })
}
