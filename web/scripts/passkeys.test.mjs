import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { deviceName, fromBase64Url, toBase64Url } from '../src/modules/auth/lib/webauthn.ts'

describe('entrada com digital', () => {
  it('converte base64url sem perder bytes', () => {
    for (let length = 0; length < 70; length += 1) {
      const bytes = Uint8Array.from({ length }, (_, index) => (index * 37 + 251) % 256)
      const text = toBase64Url(bytes.buffer)
      assert.doesNotMatch(text, /[+/=]/)
      assert.deepEqual(fromBase64Url(text), bytes)
    }
  })

  it('dá ao aparelho um nome reconhecível', () => {
    assert.equal(deviceName('Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X)'), 'iPhone')
    assert.equal(deviceName('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7)', 5), 'iPad')
    assert.equal(deviceName('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7)'), 'Mac')
    assert.equal(deviceName('Mozilla/5.0 (Linux; Android 15; Pixel 8)'), 'Android')
    assert.equal(deviceName(''), 'Aparelho')
  })
})
