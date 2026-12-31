/** Conversas com o leitor de digital/rosto do aparelho (WebAuthn). */

export interface PublicKeyJson {
  challenge: string
  [key: string]: unknown
}

export interface CredentialJson {
  id: string
  rawId: string
  type: string
  response: Record<string, unknown>
  clientExtensionResults: Record<string, unknown>
}

export function fromBase64Url(value: string): Uint8Array<ArrayBuffer> {
  const binary = atob(value.replace(/-/g, '+').replace(/_/g, '/').replace(/=+$/, ''))

  return Uint8Array.from(binary, (char) => char.charCodeAt(0))
}

export function toBase64Url(buffer: ArrayBuffer): string {
  let binary = ''
  for (const byte of new Uint8Array(buffer)) binary += String.fromCharCode(byte)

  return btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '')
}

type DescriptorJson = { id: string; type: 'public-key'; transports?: AuthenticatorTransport[] }

const descriptors = (list: unknown) => ((list as DescriptorJson[] | undefined) ?? []).map((item) => ({ ...item, id: fromBase64Url(item.id) }))

/** O aparelho tem leitor de digital, rosto ou bloqueio de tela utilizável aqui? */
export async function supportsPasskeys(): Promise<boolean> {
  try {
    return Boolean(window.PublicKeyCredential) && (await PublicKeyCredential.isUserVerifyingPlatformAuthenticatorAvailable())
  } catch {
    return false
  }
}

// `toJSON()`/`parse*FromJSON()` só existem em navegadores recentes; a conversão manual atende iOS 16+.
export async function createPasskey(options: PublicKeyJson): Promise<CredentialJson> {
  const user = options.user as { id: string; name: string; displayName: string }
  const credential = (await navigator.credentials.create({
    publicKey: {
      ...options,
      challenge: fromBase64Url(options.challenge),
      user: { ...user, id: fromBase64Url(user.id) },
      excludeCredentials: descriptors(options.excludeCredentials),
    } as unknown as PublicKeyCredentialCreationOptions,
  })) as PublicKeyCredential
  const response = credential.response as AuthenticatorAttestationResponse

  return {
    id: credential.id,
    rawId: toBase64Url(credential.rawId),
    type: credential.type,
    response: {
      clientDataJSON: toBase64Url(response.clientDataJSON),
      attestationObject: toBase64Url(response.attestationObject),
      transports: response.getTransports?.() ?? [],
    },
    clientExtensionResults: {},
  }
}

export async function readPasskey(options: PublicKeyJson): Promise<CredentialJson> {
  const credential = (await navigator.credentials.get({
    publicKey: {
      ...options,
      challenge: fromBase64Url(options.challenge),
      allowCredentials: descriptors(options.allowCredentials),
    } as PublicKeyCredentialRequestOptions,
  })) as PublicKeyCredential
  const response = credential.response as AuthenticatorAssertionResponse

  return {
    id: credential.id,
    rawId: toBase64Url(credential.rawId),
    type: credential.type,
    response: {
      clientDataJSON: toBase64Url(response.clientDataJSON),
      authenticatorData: toBase64Url(response.authenticatorData),
      signature: toBase64Url(response.signature),
      userHandle: response.userHandle ? toBase64Url(response.userHandle) : null,
    },
    clientExtensionResults: {},
  }
}

/** Nome que a pessoa reconhece na lista de aparelhos. */
export function deviceName(userAgent: string, touchPoints = 0): string {
  if (/iphone/i.test(userAgent)) return 'iPhone'
  if (/ipad/i.test(userAgent) || (/macintosh/i.test(userAgent) && touchPoints > 1)) return 'iPad'
  if (/android/i.test(userAgent)) return 'Android'
  if (/windows/i.test(userAgent)) return 'Windows'
  if (/macintosh/i.test(userAgent)) return 'Mac'

  return 'Aparelho'
}
