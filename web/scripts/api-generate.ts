// Generates the typed API client from api/openapi/openapi.json (P0-02, D4).
// Orval writes src/api/generated/prodmee.ts; Prettier then formats it so the output is identical
// on every machine, which the contract check (scripts/check-contract.sh) relies on.

import { execFileSync } from 'node:child_process'
import { join } from 'node:path'

const web = join(import.meta.dirname, '..')
const bin = (name: string) => join(web, 'node_modules', '.bin', name)
const run = (cmd: string, args: string[]) => execFileSync(cmd, args, { cwd: web, stdio: 'inherit' })

run(bin('orval'), ['--config', 'orval.config.ts'])
run(bin('prettier'), ['--write', '--log-level', 'warn', 'src/api/generated'])
console.log('api:generate: src/api/generated/prodmee.ts regenerated from api/openapi/openapi.json.')
