// Test data for the greenlight specs: a pipeline answer as the API gives it (PipelineView.php).
import type { PipelineAnswer, PipelineCan, PipelineData } from './types'

export const PROJECT_ID = '0192f0c8-0000-7000-8000-0000000000p1'
export const ME = 'u-me'

const person = (id: string, name: string, counts = true) => ({ id, name, counts })

export function can(over: Partial<PipelineCan> = {}): PipelineCan {
  return {
    start: false,
    run: true,
    decide: false,
    vote: false,
    score: true,
    cancel: false,
    openProject: true,
    ...over,
  }
}

export function pipeline(over: Partial<PipelineData> = {}): PipelineData {
  return {
    id: 'gl1',
    stage: 'submission',
    status: 'open',
    round: 1,
    devLoops: 0,
    droppedAtStage: null,
    submittedAt: null,
    sentAt: null,
    decidedAt: null,
    manager: null,
    intake: {
      fields: {},
      documentsProvided: [],
      done: 0,
      required: 6,
      complete: false,
      completedAt: null,
      prefill: { genre: 'Drama', logline: 'A town waits for rain.', prodco: 'Acme Films' },
    },
    approvers: { initial: [], gutcheck: [] },
    committee: [person(ME, 'Me'), person('u-mia', 'Mia Moreno'), person('u-leo', 'Leo Lara')],
    pool: [],
    tally: null,
    votes: [],
    quadrants: (['creative', 'finance', 'production', 'business'] as const).map((quadrant) => ({
      quadrant,
      scores: [],
      tally: { strong: 0, ok: 0, weak: 0 },
      mine: { score: null, note: null },
      documents: [],
    })),
    quadrantsScored: false,
    checklist: {
      answered: 0,
      flags: 0,
      total: 22,
      complete: false,
      items: [
        'intake_form',
        'synopsis',
        'script',
        'finance_structure',
        'financing_agreements',
        'sales_agency',
        'incorporation',
        'chain_of_title',
        'cot_payments',
        'sales_estimates',
        'collateral_analysis',
        'producer_director',
        'key_cast_crew',
        'recoupment_schedule',
        'budget',
        'cash_flow',
        'production_schedule',
        'deferrals',
        'presales',
        'bond_company',
        'other_documents',
        'letter_of_interest',
      ].map((key, i) => ({ itemNo: i + 1, key, received: null, result: null, note: null })),
    },
    notes: [],
    log: [],
    candidates: [person(ME, 'Me'), person('u-mia', 'Mia Moreno'), person('u-leo', 'Leo Lara')],
    ...over,
  }
}

export function answer(
  data: PipelineData | null,
  canOver: Partial<PipelineCan> = {},
): PipelineAnswer {
  return {
    project: {
      id: PROJECT_ID,
      title: 'Costa Norte',
      format: { code: 'film', name: null },
      genre: { code: 'drama', name: null },
      archived: false,
    },
    pipeline: data,
    can: can(canOver),
  }
}

export const reply = (status: number, data?: unknown) =>
  ({ status, data, headers: new Headers() }) as never

/** A write's answer: the whole pipeline again. */
export const ok = (a: PipelineAnswer, status = 200) => reply(status, { data: a })

export { person }
