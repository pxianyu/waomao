import { execFileSync } from 'node:child_process'
import { resolve } from 'node:path'
const root = resolve('../..')
const runId = process.env.HARNESS_RUN_ID!
const endpoint = process.env.HARNESS_DOCKER_ENDPOINT ?? ''
if (!/^(unix:\/\/\/|npipe:\/\/\/\/\.\/pipe\/)/.test(endpoint)) {
  throw new Error('The test must use the isolated local Docker engine.')
}

export function database(action: string, ...ids: number[]) {
  const output = execFileSync(
    'docker',
    [
      '--host',
      endpoint,
      'compose',
      '-p',
      'waimao-harness-' + runId,
      '-f',
      'harness/env/compose.yaml',
      'exec',
      '-T',
      'webman',
      'php',
      'tests/Harness/checkout-browser.php',
      action,
      ...ids.map(String)
    ],
    { cwd: root, encoding: 'utf8', timeout: 15_000 }
  )
  return JSON.parse(output.trim().split(/\r?\n/).at(-1)!)
}
