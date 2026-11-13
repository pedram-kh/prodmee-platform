// `npm run e2e` (P1-05 review A1): run Playwright and keep the evidence of every run.
// Each run gets its own folder, test-results/runs/<time>[-dev]/, holding:
// - output.log: the full list-reporter output, exactly as printed (never filtered);
// - results.json: every test with its status and error;
// - artifacts/: traces, screenshots and error context of failed tests.
// A later run never overwrites an earlier one. CI uploads web/test-results as an artifact.
import { spawn } from 'node:child_process'
import { createWriteStream, mkdirSync } from 'node:fs'
import { join } from 'node:path'

const stamp = new Date().toISOString().replace(/[:.]/g, '-')
const dir = join(
  'test-results',
  'runs',
  `${stamp}${process.env.PRODMEE_E2E_WEB === 'dev' ? '-dev' : ''}`,
)
mkdirSync(dir, { recursive: true })
const log = createWriteStream(join(dir, 'output.log'))

const child = spawn('npx', ['playwright', 'test', ...process.argv.slice(2)], {
  env: { ...process.env, PRODMEE_E2E_RUN_DIR: dir },
  stdio: ['inherit', 'pipe', 'pipe'],
})
for (const [from, to] of [
  [child.stdout, process.stdout],
  [child.stderr, process.stderr],
]) {
  from.on('data', (chunk) => {
    to.write(chunk)
    log.write(chunk)
  })
}
child.on('close', (code, signal) => {
  const status = code ?? (signal ? 1 : 0)
  const note = `\ne2e: exit ${status}; full output, results and failure traces in web/${dir}\n`
  log.end(note)
  process.stdout.write(note)
  process.exit(status)
})
