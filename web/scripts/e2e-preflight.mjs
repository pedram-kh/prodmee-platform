// `npm run e2e` needs the local services (T9): fail early with the one command that starts them.
import net from 'node:net'

const services = [
  ['Postgres', 5440],
  ['Redis', 6390],
  ['Mailpit SMTP', 1030],
  ['Mailpit API', 8030],
]

function open(port) {
  return new Promise((resolve) => {
    const socket = net.connect(port, '127.0.0.1')
    socket.once('connect', () => (socket.end(), resolve(true)))
    socket.once('error', () => resolve(false))
  })
}

const missing = []
for (const [name, port] of services) if (!(await open(port))) missing.push(`${name} (${port})`)
if (missing.length > 0) {
  console.error(
    `e2e: not reachable: ${missing.join(', ')}. Start them with: docker compose up -d --wait`,
  )
  process.exit(1)
}
