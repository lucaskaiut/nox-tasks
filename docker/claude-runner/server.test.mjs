// node --test docker/claude-runner/server.test.mjs
import assert from 'node:assert/strict'
import { spawn } from 'node:child_process'
import { chmod, mkdtemp, readdir, writeFile } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { after, before, test } from 'node:test'

const PORT = 18080
const TOKEN = 'token-de-teste'
let server
let logs = ''
let temp

/** Claude de mentira: devolve o que recebeu, ou obedece ao texto da entrada. */
const FAKE = `#!${process.execPath}
const fs = require('node:fs')
const input = fs.readFileSync(0, 'utf8')
const args = process.argv.slice(2)
const file = args[args.indexOf('--system-prompt-file') + 1]
if (input === 'trava') setInterval(() => {}, 1000)
else if (input === 'quebra') { console.error('falhou com ' + process.env.CLAUDE_CODE_OAUTH_TOKEN); process.exit(1) }
else setTimeout(() => console.log(JSON.stringify({ type: 'result', subtype: 'success', is_error: false, structured_output: {
  input, args, instructions: fs.readFileSync(file, 'utf8'), env: Object.keys(process.env).sort(), cwd: fs.readdirSync('.'), started: Date.now() } })), input === 'lento' ? 400 : 0)
`

before(async () => {
  temp = await mkdtemp(join(tmpdir(), 'runner-test-'))
  const fake = join(temp, 'claude')
  await writeFile(fake, FAKE)
  await chmod(fake, 0o755)
  server = spawn(process.execPath, [join(import.meta.dirname, 'server.mjs')], {
    env: { PATH: process.env.PATH, TMPDIR: temp, PORT, CLAUDE_COMMAND: fake, MAX_WAITING: '1', ANTHROPIC_API_KEY: 'x', ANTHROPIC_AUTH_TOKEN: 'x', DB_PASSWORD: 'x' },
  })
  server.stdout.on('data', (chunk) => (logs += chunk))
  server.stderr.on('data', (chunk) => (logs += chunk))
  for (let i = 0; i < 50 && !logs.includes('porta'); i++) await new Promise((r) => setTimeout(r, 50))
})

after(() => server.kill())

const generate = (extra = {}) =>
  fetch(`http://127.0.0.1:${PORT}/generate`, {
    method: 'POST',
    body: JSON.stringify({ token: TOKEN, model: 'claude-sonnet-5-6', instructions: 'Regras', input: 'Oi', schema: { type: 'object' }, timeout: 10, ...extra }),
  })

test('isola o processo e entrega o conteúdo pela entrada', async () => {
  const body = await (await generate()).json()
  const out = body.result.structured_output

  assert.equal(body.exit_code, 0)
  assert.equal(out.input, 'Oi')
  assert.equal(out.instructions, 'Regras')
  assert.deepEqual(out.cwd, [])
  assert.ok(out.env.includes('CLAUDE_CODE_OAUTH_TOKEN'))
  for (const name of ['ANTHROPIC_API_KEY', 'ANTHROPIC_AUTH_TOKEN', 'DB_PASSWORD']) assert.ok(!out.env.includes(name))
  assert.equal(out.args[out.args.indexOf('--tools') + 1], '')
  assert.ok(out.args.includes('--no-session-persistence'))
  assert.ok(!out.args.some((arg) => arg.includes('Oi') || arg.includes(TOKEN)))
})

test('esconde o token no erro e nos registros', async () => {
  const body = await (await generate({ input: 'quebra' })).json()

  assert.equal(body.exit_code, 1)
  assert.equal(body.result, null)
  assert.match(body.stderr, /falhou com \*\*\*/)
  assert.ok(!logs.includes(TOKEN))
})

test('encerra no tempo limite e libera a vaga', async () => {
  const body = await (await generate({ input: 'trava', timeout: 5 })).json()

  assert.equal(body.timed_out, true)
  assert.equal((await generate()).status, 200)
})

test('uma execução por vez, com fila limitada', async () => {
  const responses = await Promise.all([generate({ input: 'lento' }), generate({ input: 'lento' }), generate({ input: 'lento' })])

  assert.deepEqual(responses.map((r) => r.status).sort(), [200, 200, 503])
  const starts = await Promise.all(responses.filter((r) => r.ok).map(async (r) => (await r.json()).result.structured_output.started))
  assert.ok(Math.abs(starts[0] - starts[1]) >= 300)
})

test('recusa pedido incompleto e não deixa arquivos', async () => {
  assert.equal((await generate({ token: '' })).status, 422)
  assert.equal((await generate({ model: '--dangerously' })).status, 422)
  assert.deepEqual((await readdir(temp)).filter((name) => name.startsWith('claude-')), [])
})
