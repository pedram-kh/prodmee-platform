/*
 * P3: the greenlight pipeline as the API answers it (api/app/Domain/Greenlight/Services/PipelineView.php).
 * The generated client types the resource as an open object (`PipelineResource`), so its shape is
 * written here once, and every read and write goes through `pipelineOf`.
 */
import type { ChoiceLabel } from '@/doors/slate/labels'

export const STAGES = [
  'submission',
  'initial',
  'gutcheck',
  'quadrant',
  'ready',
  'committee',
] as const
export type Stage = (typeof STAGES)[number]
export const VOTING_STAGES = ['initial', 'gutcheck', 'quadrant', 'committee'] as const
export type VotingStage = (typeof VOTING_STAGES)[number]
export const APPROVER_STAGES = ['initial', 'gutcheck'] as const
export type ApproverStage = (typeof APPROVER_STAGES)[number]
export const QUADRANTS = ['creative', 'finance', 'production', 'business'] as const
export type Quadrant = (typeof QUADRANTS)[number]
export const SCORES = ['strong', 'ok', 'weak'] as const
export type Score = (typeof SCORES)[number]
export const VOTES = ['yes', 'no', 'abstain'] as const
export type VoteValue = (typeof VOTES)[number]
export const RECEIVED = ['yes', 'no', 'na'] as const
export const RESULTS = ['pass', 'flag', 'na'] as const

/** The intake form (config/prodmee/greenlight.php `intake`, the prototype's L6071–L6074). */
export const INTAKE = {
  business: [
    'producers',
    'coprod',
    'director',
    'writers',
    'dp',
    'editor',
    'pdesign',
    'composer',
    'castingdir',
    'prodco',
    'rights',
    'underlying',
    'guarantor',
    'salesdom',
    'salesfor',
    'presales',
    'genre',
    'location',
    'prep',
    'principal',
    'ppdays',
  ],
  businessText: ['logline', 'cast', 'tentative', 'flags'],
  finance: ['loan', 'budget', 'pctbudget', 'loantype', 'deferments', 'backend', 'salesest'],
  financeText: ['terms'],
  required: ['producers', 'director', 'writers', 'prodco', 'genre', 'budget'],
} as const

/** "CAP project evaluation · initial requirements": the 17 documents provided, in order. */
export const DOCUMENTS_PROVIDED = [
  'script',
  'synopsis',
  'finance_structure',
  'sales_agency',
  'chain_of_title',
  'cot_payments',
  'sales_estimate',
  'incorporation',
  'producer_director',
  'attachments',
  'key_cast_crew',
  'budget',
  'cash_flow',
  'production_schedule',
  'deferrals',
  'presales',
  'bond',
] as const

/** The types the `greenlight` document collection accepts (config/prodmee/slate.php). */
export const GREENLIGHT_FILE_TYPES = [
  'application/pdf',
  'image/jpeg',
  'image/png',
  'image/webp',
  'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
  'text/csv',
  'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
  'application/vnd.openxmlformats-officedocument.presentationml.presentation',
]

export interface Person {
  id: string | null
  name: string
  /** Whether this person counts now (still an active approver or committee member). */
  counts: boolean
}

export interface PoolMember extends Person {
  vote: VoteValue | null
}

export interface Tally {
  yes: number
  no: number
  abstain: number
  pool: number
}

export interface QuadrantDocument {
  id: string
  name: string
  mimeType: string
  sizeBytes: number
  ready: boolean
}

/** One person's score of a quadrant (D1–D5: per person; `person.counts` false: no longer counted). */
export interface QuadrantScore {
  person: Person
  score: Score | null
  note: string | null
  updatedAt: string
}

export interface QuadrantView {
  quadrant: Quadrant
  /** Everyone's, oldest first. */
  scores: QuadrantScore[]
  /** Among the people who still count. */
  tally: Record<Score, number>
  /** The signed-in person's own. */
  mine: { score: Score | null; note: string | null }
  documents: QuadrantDocument[]
}

export interface ChecklistItem {
  itemNo: number
  key: string
  received: string | null
  result: string | null
  note: string | null
}

export interface NoteView {
  id: string
  author: Person
  body: string
  createdAt: string
  editedAt: string | null
  can: { edit: boolean; delete: boolean }
}

export interface LogEntry {
  id: string
  stage: Stage
  round: number
  event: string
  tally: {
    yes?: number
    no?: number
    abstain?: number
    pool?: number
    closed_early?: boolean
  } | null
  note: string | null
  actor: Person | null
  createdAt: string
}

export interface VoteRecord {
  stage: VotingStage
  round: number
  person: Person
  value: VoteValue
}

export interface PipelineData {
  id: string
  stage: Stage
  status: 'open' | 'greenlit' | 'passed'
  round: number
  devLoops: number
  droppedAtStage: Stage | null
  submittedAt: string | null
  sentAt: string | null
  decidedAt: string | null
  manager: Person | null
  intake: {
    fields: Record<string, string | null>
    documentsProvided: string[]
    done: number
    required: number
    complete: boolean
    completedAt: string | null
    prefill: { genre: string | null; logline: string | null; prodco: string | null } | null
  }
  approvers: Record<ApproverStage, Person[]>
  committee: Person[]
  pool: PoolMember[]
  tally: Tally | null
  votes: VoteRecord[]
  quadrants: QuadrantView[]
  /** Every quadrant has a score by someone who still counts: the Quadrant vote may open. */
  quadrantsScored: boolean
  checklist: {
    answered: number
    flags: number
    total: number
    complete: boolean
    items: ChecklistItem[]
  }
  notes: NoteView[]
  log: LogEntry[]
  candidates: Person[]
}

export interface PipelineCan {
  start: boolean
  run: boolean
  decide: boolean
  vote: boolean
  /** Score the quadrants (their own score and note): insiders and committee members. */
  score: boolean
  /** CH-011 X8b: an owner or admin, the pipeline untouched at Submission. */
  cancel: boolean
  openProject: boolean
}

export interface PipelineAnswer {
  project: {
    id: string
    title: string
    format: ChoiceLabel | null
    genre: ChoiceLabel | null
    archived: boolean
  }
  pipeline: PipelineData | null
  can: PipelineCan
}

/** The pipeline answer inside a response body (`{ data: … }`), or null when it has none. */
export function pipelineOf(body: unknown): PipelineAnswer | null {
  const data = (body as { data?: unknown } | null)?.data
  if (!data || typeof data !== 'object' || !('project' in data) || !('can' in data)) return null
  return data as PipelineAnswer
}

/** The API's own message for a refused request (in the request's language), if it sent one. */
export function apiMessage(body: unknown): string | null {
  const error = (body as { error?: { message?: unknown } } | null)?.error
  return typeof error?.message === 'string' && error.message !== '' ? error.message : null
}

export function stageIndex(stage: string | null | undefined): number {
  return STAGES.indexOf(stage as Stage)
}
