// Runs the API's queue workers for the end-to-end suite (Horizon since P1-05, as the image's worker
// role: supervisors critical, default and images) and answers 200 on a port while it is alive, so
// Playwright's webServer can start, wait for and stop it like the other servers. Horizon keeps its
// state in the suite's own Redis database, so a developer's Horizon is never touched.
import { spawn } from 'node:child_process'
import { createServer } from 'node:http'

const [port, apiDir] = process.argv.slice(2)
const worker = spawn('php', ['artisan', 'horizon', '--no-interaction'], {
  cwd: apiDir,
  env: process.env,
  stdio: 'inherit',
})
let alive = true
worker.on('exit', (code) => {
  alive = false
  console.error(`Horizon exited (${code})`)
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
