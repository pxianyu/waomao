import { execFileSync } from 'node:child_process'
import { existsSync, readFileSync } from 'node:fs'
import path from 'node:path'
import process from 'node:process'
import { fileURLToPath } from 'node:url'
import { parseArgs } from 'node:util'
import { loadEnv } from 'vite'

const root = fileURLToPath(new URL('../', import.meta.url))
const project = path.join(root, 'dist/build/mp-weixin')

function wechatCli(configuredPath) {
  const windows = process.platform === 'win32'
  const cli = configuredPath || (windows
    ? 'C:/Program Files (x86)/Tencent/微信web开发者工具/cli.bat'
    : '/Applications/wechatwebdevtools.app/Contents/MacOS/cli')
  if (!path.isAbsolute(cli) || !existsSync(cli))
    throw new Error('请将 WECHAT_DEVTOOLS_CLI_PATH 设置为微信开发者工具 CLI 的绝对路径')

  if (!windows || !cli.endsWith('.bat'))
    return [cli, []]

  // 直接使用开发者工具自带的 Node，避免批处理将版本备注解析成命令。
  const dir = path.dirname(cli)
  return [path.join(dir, 'node.exe'), [path.join(dir, 'cli.js')]]
}

function description() {
  try {
    return execFileSync('git', ['log', '-1', '--pretty=%an: %s'], { cwd: root, encoding: 'utf8' }).trim()
  }
  catch {
    return new Date().toLocaleString('zh-CN')
  }
}

function main() {
  const { values } = parseArgs({
    options: {
      version: { type: 'string' },
      desc: { type: 'string' },
      check: { type: 'boolean' },
      robot: { type: 'string' },
    },
  })
  if (values.robot !== undefined)
    throw new Error('微信开发者工具使用当前登录账号，不支持 --robot 参数')

  const env = loadEnv('production', path.join(root, 'env'), ['WECHAT_', 'VITE_WX_'])
  const [command, args] = wechatCli(env.WECHAT_DEVTOOLS_CLI_PATH)
  if (values.check) {
    execFileSync(command, [...args, 'upload', '--help'], { stdio: 'inherit' })
    return
  }

  if (!env.VITE_WX_APPID || !process.env.npm_execpath)
    throw new Error('请配置 VITE_WX_APPID，并通过 pnpm upload:mp 执行上传')

  const version = values.version || JSON.parse(readFileSync(path.join(root, 'package.json'), 'utf8')).version
  const desc = values.desc || description()
  execFileSync(process.execPath, [process.env.npm_execpath, 'build:mp:prod'], {
    cwd: root,
    stdio: 'inherit',
    env: { ...process.env, SKIP_OPEN_DEVTOOLS: 'true' },
  })
  const config = JSON.parse(readFileSync(path.join(project, 'project.config.json'), 'utf8'))
  if (config.appid !== env.VITE_WX_APPID)
    throw new Error('构建产物的 AppID 与 VITE_WX_APPID 不一致，已停止上传')

  execFileSync(command, [...args, 'upload', '--project', project, '--version', version, '--desc', desc], {
    stdio: 'inherit',
  })
}

try {
  main()
}
catch (error) {
  console.error(error.message)
  process.exitCode = 1
}
