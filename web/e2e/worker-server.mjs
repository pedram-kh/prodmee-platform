// Runs the API queue worker for the end-to-end suite and answers 200 on a port while it is
// alive, so Playwright's webServer can start, wait for and stop it like the other servers.
import { spawn } from 'node:child_process'
import { createServer } from 'node:http'

const [port, apiDir] = process.argv.slice(2)
const worker = spawn(
  'php',
  ['artisan', 'queue:work', 'redis', '--sleep=1', '--tries=3', '--no-interaction'],
  {
    cwd: apiDir,
    env: process.env,
    stdio: 'inherit',
  },
)
let alive = true
worker.on('exit', (code) => {
  alive = false
  console.error(`queue worker exited (${code})`)
  process.exit(1)
})

const server = createServer((_, res) => {
  res.writeHead(alive ? 200 : 503).end(alive ? 'ok' : 'down')
})
server.listen(Number(port), '127.0.0.1')

for (const signal of ['SIGTERM', 'SIGINT']) {
  process.on(signal, () => {
    worker.removeAllListeners('exit')
    worker.kill('SIGTERM')
    server.close()
    process.exit(0)
  })
}
