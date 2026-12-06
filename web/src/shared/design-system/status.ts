/*
 * CH-001 part 4 (DESIGN-SYSTEM.md §6, status pill): the ONE table that maps every status value the
 * app shows to a tone and its label (an i18n key). PmBadge's `status` prop reads it, so a status is
 * always a pill (a dot, the word, its tone at 15 %), never a bare coloured chip. Anything made by
 * Sícala uses the ai tone. status.spec.ts checks that every status value the app has is here.
 */
/* The six status tones (DESIGN-SYSTEM.md §6). The accent is not a status tone (CH-001 part 4 ruling). */
export type StatusTone = 'success' | 'info' | 'warning' | 'danger' | 'neutral' | 'ai'

export interface StatusEntry {
  tone: StatusTone
  label: string
}

const e = (tone: StatusTone, label: string): StatusEntry => ({ tone, label })

export const STATUS = {
  pitch: {
    preparing: e('neutral', 'sales.status.preparing'),
    sent: e('info', 'sales.status.sent'),
    in_review: e('info', 'sales.status.in_review'),
    negotiation: e('warning', 'sales.status.negotiation'),
    closed: e('success', 'sales.status.closed'),
    passed: e('neutral', 'sales.status.passed'),
  },
  shortlist: {
    potential: e('neutral', 'shortlist.statuses.potential'),
    contacted: e('info', 'shortlist.statuses.contacted'),
    interested: e('warning', 'shortlist.statuses.interested'),
    attached: e('success', 'shortlist.statuses.attached'),
    passed: e('neutral', 'shortlist.statuses.passed'),
  },
  partnership: {
    invited: e('warning', 'partners.status.invited'),
    active: e('success', 'partners.status.active'),
    declined: e('danger', 'partners.status.declined'),
    removed: e('neutral', 'partners.status.removed'),
  },
  // CH-010 T2: a task's four fixed statuses.
  task: {
    todo: e('neutral', 'tasks.status.todo'),
    in_progress: e('info', 'tasks.status.in_progress'),
    review: e('warning', 'tasks.status.review'),
    done: e('success', 'tasks.status.done'),
  },
  member: {
    invited: e('warning', 'admin.userStatus.invited'),
    active: e('success', 'members.status.active'),
    disabled: e('neutral', 'members.status.disabled'),
    accountDisabled: e('warning', 'members.accountDisabled'),
  },
  invitation: {
    expired: e('warning', 'members.invitations.expired'),
  },
  document: {
    clientVisible: e('success', 'documents.clientVisible'),
    internal: e('neutral', 'documents.internal'),
    processing: e('neutral', 'documents.processing'),
    current: e('success', 'documents.current'),
    currentPinned: e('success', 'documents.currentPinned'),
    superseded: e('neutral', 'documents.superseded'),
    mixed: e('warning', 'documents.reading.mixed'),
    scanned: e('warning', 'documents.reading.scanned'),
    too_long: e('warning', 'documents.reading.too_long'),
    unreadable: e('warning', 'documents.reading.unreadable'),
    protected: e('warning', 'documents.reading.protected'),
    transcribed: e('ai', 'documents.reading.transcribed'),
  },
  transcription: {
    running: e('ai', 'documents.transcribe.progress'),
    paused: e('warning', 'documents.transcribe.stopped.paused'),
    failed: e('warning', 'documents.transcribe.stopped.failed'),
  },
  ai: {
    suggestion: e('ai', 'shortlist.aiSuggestion'),
  },
  project: {
    archived: e('neutral', 'slate.project.archivedBadge'),
  },
  option: {
    hidden: e('warning', 'slate.options.hidden'),
  },
  showcase: {
    documentsOn: e('success', 'showcases.documentsOn'),
  },
  profile: {
    public: e('success', 'profile.visibility.public'),
    private: e('neutral', 'profile.visibility.private'),
  },
  company: {
    active: e('success', 'admin.companyStatus.active'),
    suspended: e('danger', 'admin.companyStatus.suspended'),
  },
  user: {
    invited: e('warning', 'admin.userStatus.invited'),
    active: e('success', 'admin.userStatus.active'),
    disabled: e('neutral', 'admin.userStatus.disabled'),
  },
  health: {
    ok: e('success', 'health.status.ok'),
    failing: e('danger', 'health.status.failing'),
  },
  // P4: a story's status (the writer's and the producer's pills) and a material's state.
  story: {
    draft: e('neutral', 'content.status.draft'),
    available: e('success', 'content.status.available'),
    negotiating: e('warning', 'content.status.negotiating'),
    optioned: e('info', 'content.status.optioned'),
    withdrawn: e('neutral', 'content.status.withdrawn'),
    withdrawnByProdmee: e('danger', 'content.status.withdrawnByProdmee'),
  },
  material: {
    public: e('success', 'content.visibility.public'),
    gated: e('warning', 'content.visibility.gated'),
    unlocked: e('success', 'content.visibility.unlocked'),
    // P4 run 2: a gated material the company asked for, not yet granted.
    requested: e('warning', 'content.visibility.requested'),
    processing: e('neutral', 'content.materials.processing'),
    rejected: e('danger', 'content.materials.rejected'),
    missing: e('danger', 'content.materials.missing'),
  },
  // P4 run 2: an offer's pill, as its company sees it (the first six) and as the writer sees it.
  offer: {
    awaitingWriter: e('info', 'content.deals.pills.awaitingWriter'),
    counterReceived: e('warning', 'content.deals.pills.counterReceived'),
    active: e('success', 'content.deals.pills.active'),
    withdrawn: e('neutral', 'content.deals.pills.withdrawn'),
    declined: e('neutral', 'content.deals.pills.declined'),
    paused: e('warning', 'content.deals.pills.paused'),
    needsReply: e('warning', 'content.deals.pills.needsReply'),
    awaitingProducer: e('info', 'content.deals.pills.awaitingProducer'),
    accepted: e('success', 'content.deals.pills.accepted'),
  },
  // P4 run 2: an access request on a story, as its writer sees it.
  access: {
    pending: e('warning', 'content.access.statuses.pending'),
    granted: e('success', 'content.access.statuses.granted'),
    declined: e('neutral', 'content.access.statuses.declined'),
    revoked: e('neutral', 'content.access.statuses.revoked'),
  },
  // P3: the greenlight pipeline. `passed` is always shown as "Not approved" (Pedram, 2026-11-27).
  greenlight: {
    open: e('info', 'greenlight.statuses.open'),
    greenlit: e('success', 'greenlight.statuses.greenlit'),
    passed: e('danger', 'greenlight.statuses.passed'),
  },
  greenlightVote: {
    yes: e('success', 'greenlight.votes.yes'),
    no: e('danger', 'greenlight.votes.no'),
    abstain: e('neutral', 'greenlight.votes.abstain'),
    waiting: e('warning', 'greenlight.votes.waiting'),
  },
  greenlightScore: {
    strong: e('success', 'greenlight.scores.strong'),
    ok: e('warning', 'greenlight.scores.ok'),
    weak: e('danger', 'greenlight.scores.weak'),
  },
  greenlightResult: {
    pass: e('success', 'greenlight.results.pass'),
    flag: e('warning', 'greenlight.results.flag'),
    na: e('neutral', 'greenlight.results.na'),
  },
  greenlightProgress: {
    complete: e('success', 'greenlight.progress.complete'),
    inProgress: e('neutral', 'greenlight.progress.inProgress'),
  },
} as const satisfies Record<string, Record<string, StatusEntry>>

export type StatusKind = keyof typeof STATUS
export type StatusKey = {
  [K in StatusKind]: `${K}.${Extract<keyof (typeof STATUS)[K], string>}`
}[StatusKind]

/** The entry for "kind.value" (for example "pitch.sent"), or null when the table has none. */
export function statusEntry(key: string): StatusEntry | null {
  const dot = key.indexOf('.')
  const kind = key.slice(0, dot) as StatusKind
  const value = key.slice(dot + 1)
  const group = STATUS[kind] as Record<string, StatusEntry> | undefined
  return group?.[value] ?? null
}
