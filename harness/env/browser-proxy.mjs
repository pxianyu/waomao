import { spawn } from 'node:child_process'
import { createServer } from 'node:http'

const { HARNESS_RUN_ID: runId, HARNESS_DOCKER_ENDPOINT: endpoint } = process.env
if (!/^[a-z0-9][a-z0-9-]{5,31}$/.test(runId ?? '') || !/^(unix:\/\/\/|npipe:\/\/\/\/\.\/pipe\/)/.test(endpoint ?? '')) {
  throw new Error('The browser proxy requires a named isolated run and local Docker socket.')
}

// Forward fixture API calls without publishing a port on the private DB/Redis network.
createServer(async (request, response) => {
  if (!/^\/(?:api\/|health$|admin\/health$|admin\/system\/db_ops\/page$|app\/admin\/(?:database\/status)?$)/.test(request.url ?? '') || !['GET', 'POST'].includes(request.method)) {
    response.writeHead(404).end()
    return
  }
  const command = spawn('docker', ['--host', endpoint, 'compose', '-f', 'harness/env/compose.yaml',
    '-p', 'waimao-harness-' + runId, 'exec', '-T', 'webman', 'php', 'tests/Harness/browser-request.php'],
  { timeout: 15_000 })
  const chunks = []
  for await (const chunk of request) chunks.push(chunk)
  const output = []
  command.stdout.on('data', chunk => output.push(chunk))
  command.stderr.resume()
  command.stdin.on('error', () => response.writeHead(502).end())
  command.on('error', () => response.writeHead(502).end())
  command.on('close', code => {
    if (response.writableEnded) return
    const raw = Buffer.concat(output)
    const newline = raw.indexOf(10)
    const status = Number(raw.subarray(0, newline).toString())
    if (code !== 0 || newline < 0 || status < 100 || status > 599) {
      response.writeHead(502).end()
      return
    }
    response.writeHead(status, { 'Content-Type': 'application/json' }).end(raw.subarray(newline + 1))
  })
  command.stdin.end(JSON.stringify({ method: request.method, path: request.url,
    authorization: request.headers.authorization ?? '', contentType: request.headers['content-type'] ?? 'application/json',
    body: Buffer.concat(chunks).toString('base64') }))
}).listen(19787, '127.0.0.1')
