/*
 * CH-001 Pedram's look W3: the checklist phase open at first, by the project's stage. Eight stages,
 * six phases (config/prodmee/slate.php): a stage with a phase of its own name opens that phase;
 * idea and packaging have none and open development (whose items include packaging, `dev_pkg`);
 * delivered opens delivery.
 */
const PHASE_OF_STAGE: Record<string, string> = {
  idea: 'development',
  development: 'development',
  packaging: 'development',
  financing: 'financing',
  preproduction: 'preproduction',
  production: 'production',
  postproduction: 'postproduction',
  delivered: 'delivery',
}

export function phaseOfStage(stage: string): string {
  return PHASE_OF_STAGE[stage] ?? 'development'
}
