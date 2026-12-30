// Executa o Claude Code oficial, uma chamada por vez, sem ferramentas, sem sessão e sem acesso a banco ou segredos.
// O token chega em cada pedido, vai só para o ambiente do processo e nunca é registrado nem devolvido.
import { spawn } from 'node:child_process'
import { mkdir, mkdtemp, rm, writeFile } from 'node:fs/promises'
import { createServer } from 'node:http'
import { tmpdir } from 'node:os'
import { join } from 'node:path'

const PORT = Number(process.env.PORT ?? 8080)
const COMMAND = process.env.CLAUDE_COMMAND ?? 'claude'
const MAX_CONCURRENT = Number(process.env.MAX_CONCURRENT ?? 1)
const MAX_WAITING = Number(process.env.MAX_WAITING ?? 5)
const MAX_BODY = 1_000_000
const MAX_OUTPUT = 2_000_000

let running = 0
const waiting = []

/** Devolve a função que libera a vaga, ou null se o prazo acabar na fila. */
function acquire(deadline) {
  if (running < MAX_CONCURRENT) {
    running++
    return Promise.resolve(release)
  }
  if (waiting.length >= MAX_WAITING) return Promise.resolve(null)

  return new Promise((resolve) => {
    const entry = { resolve }
    entry.timer = setTimeout(() => {
      waiting.splice(waiting.indexOf(entry), 1)
      resolve(null)
    }, deadline - Date.now())
    waiting.push(entry)
  })
}

function release() {
  const next = waiting.shift()
  if (next) {
    clearTimeout(next.timer)
    next.resolve(release)
  } else {
    running--
  }
}

async function run({ token, model, instructions, input, schema }, timeoutMs, signal) {
  const dir = await mkdtemp(join(tmpdir(), 'claude-'))

  try {
    const work = join(dir, 'work')
    await mkdir(work)
    await writeFile(join(dir, 'instructions.txt'), instructions, { mode: 0o600 })

    const args = [
      '-p',
      '--output-format', 'json',
      '--json-schema', JSON.stringify(schema),
      '--system-prompt-file', join(dir, 'instructions.txt'),
      '--tools', '',
      '--disallowedTools', 'mcp__*',
      '--strict-mcp-config',
      '--setting-sources', '',
      '--disable-slash-commands',
      '--no-session-persistence',
      '--max-turns', '3',
      '--model', model,
    ]

    return await new Promise((resolve) => {
      const child = spawn(COMMAND, args, {
        cwd: work,
        detached: true,
        // Lista fechada: nenhuma chave de API do contêiner alcança o processo.
        env: {
          PATH: process.env.PATH,
          HOME: dir,
          TMPDIR: dir,
          CLAUDE_CONFIG_DIR: join(dir, 'config'),
          CLAUDE_CODE_OAUTH_TOKEN: token,
          CLAUDE_CODE_DISABLE_NONESSENTIAL_TRAFFIC: '1',
          CLAUDE_CODE_MAX_RETRIES: '2',
          DISABLE_AUTOUPDATER: '1',
        },
      })

      let stdout = ''
      let stderr = ''
      let timedOut = false
      const kill = () => {
        try {
          process.kill(-child.pid, 'SIGKILL')
        } catch {
          // Já terminou.
        }
      }
      const timer = setTimeout(() => {
        timedOut = true
        kill()
      }, timeoutMs)
      signal.addEventListener('abort', kill, { once: true })
      if (signal.aborted) kill()

      child.stdout.setEncoding('utf8').on('data', (chunk) => {
        stdout += chunk
        if (stdout.length > MAX_OUTPUT) kill()
      })
      child.stderr.setEncoding('utf8').on('data', (chunk) => {
        stderr = (stderr + chunk).slice(-2000)
      })
      child.on('error', (error) => {
        stderr = error.message
      })
      child.on('close', (code) => {
        clearTimeout(timer)
        signal.removeEventListener('abort', kill)

        let result = null
        try {
          result = JSON.parse(stdout)
        } catch {
          // Sem JSON: quem chamou decide pelo código e pelo texto do erro.
        }
        resolve({ exit_code: code, timed_out: timedOut, result, stderr: (result ? stderr : stderr || stdout.slice(-2000)).replaceAll(token, '***') })
      })
      child.stdin.on('error', () => {})
      child.stdin.end(input)
    })
  } finally {
    await rm(dir, { recursive: true, force: true })
  }
}

async function readJson(request) {
  const chunks = []
  let size = 0
  for await (const chunk of request) {
    size += chunk.length
    if (size > MAX_BODY) throw new Error('pedido grande demais')
    chunks.push(chunk)
  }

  return JSON.parse(Buffer.concat(chunks).toString('utf8'))
}

const isText = (value) => typeof value === 'string' && value !== ''

const server = createServer(async (request, response) => {
  const reply = (status, body) => {
    if (response.destroyed) return
    response.writeHead(status, { 'Content-Type': 'application/json' }).end(JSON.stringify(body))
  }

  if (request.method === 'GET' && request.url === '/health') return reply(200, { ok: true })
  if (request.method !== 'POST' || request.url !== '/generate') return reply(404, { error: 'not_found' })

  let body
  try {
    body = await readJson(request)
  } catch {
    return reply(400, { error: 'invalid_request' })
  }

  const valid =
    isText(body?.token) && isText(body.instructions) && isText(body.input) &&
    /^[a-z0-9][a-z0-9.\-[\]]*$/i.test(body.model ?? '') && body.schema !== null && typeof body.schema === 'object'
  if (!valid) return reply(422, { error: 'invalid_request' })

  const startedAt = Date.now()
  const deadline = startedAt + Math.min(Math.max(Number(body.timeout) || 60, 5), 120) * 1000
  const gone = new AbortController()
  response.on('close', () => gone.abort())

  const free = await acquire(deadline)
  if (!free) return reply(503, { error: 'busy' })

  try {
    const outcome = gone.signal.aborted ? null : await run(body, Math.max(deadline - Date.now(), 1), gone.signal)
    if (outcome) reply(200, outcome)
    console.log(`exit=${outcome?.exit_code} timed_out=${outcome?.timed_out} subtype=${outcome?.result?.subtype} error=${outcome?.result?.is_error} ms=${Date.now() - startedAt}`)
  } catch (error) {
    console.error(`falha: ${error.code ?? error.name}`)
    reply(500, { error: 'failed' })
  } finally {
    free()
  }
})

server.listen(PORT, () => console.log(`claude-runner na porta ${PORT}`))
for (const name of ['SIGTERM', 'SIGINT']) process.on(name, () => process.exit(0))
