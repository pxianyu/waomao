import { spawn } from 'node:child_process'
import { createServer } from 'node:http'
import { createInterface } from 'node:readline'

const { HARNESS_RUN_ID: runId, HARNESS_DOCKER_ENDPOINT: endpoint } = process.env
if (!/^[a-z0-9][a-z0-9-]{5,31}$/.test(runId ?? '') || !/^(unix:\/\/\/|npipe:\/\/\/\/\.\/pipe\/)/.test(endpoint ?? '')) {
  throw new Error('The browser proxy requires a named isolated run and local Docker socket.')
}

// The PHP reader answers one line at a time in input order. Never replay a failed write.
let transport
function connect() {
  const command = spawn('docker', ['--host', endpoint, 'compose', '-f', 'harness/env/compose.yaml',
    '-p', 'waimao-harness-' + runId, 'exec', '-T', 'webman', 'php', 'tests/Harness/browser-request.php', '--stream'])
  const pending = []
  const lines = createInterface({ input: command.stdout })
  function close() {
    if (transport?.command !== command) return
    transport = undefined
    command.kill()
    for (const { response, timer } of pending) {
      clearTimeout(timer)
      response.writeHead(502).end()
    }
    pending.length = 0
  }
  command.stderr.resume()
  command.on('error', close)
  command.stdin.on('error', close)
  lines.on('error', close)
  lines.on('close', close)
  lines.on('line', line => {
    if (!pending.length || !/^[2-5][0-9]{2} /.test(line)) return close()
    const { response, timer } = pending.shift()
    clearTimeout(timer)
    response.writeHead(Number(line.slice(0, 3)), { 'Content-Type': 'application/json' })
      .end(Buffer.from(line.slice(4), 'base64'))
  })
  return { command, pending, close }
}

process.on('exit', () => transport?.command.kill())

// Forward fixture API calls without publishing a port on the private DB/Redis network.
createServer(async (request, response) => {
  if (!/^\/(?:api\/|health$|admin\/health$|admin\/system\/db_ops\/page$|app\/admin\/(?:database\/status)?$)/.test(request.url ?? '') || !['GET', 'POST'].includes(request.method)) {
    response.writeHead(404).end()
    return
  }
  const chunks = []
  try {
    for await (const chunk of request) chunks.push(chunk)
  } catch {
    response.destroy()
    return
  }
  transport ??= connect()
  transport.pending.push({ response, timer: setTimeout(transport.close, 15_000) })
  transport.command.stdin.write(JSON.stringify({ method: request.method, path: request.url,
    authorization: request.headers.authorization ?? '', contentType: request.headers['content-type'] ?? 'application/json',
    body: Buffer.concat(chunks).toString('base64') }) + '\n')
}).listen(19787, '127.0.0.1')
