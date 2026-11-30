import type { ProjectDetailResource, ProjectResource } from '@/api/generated/prodmee'

/** Test data for the Slate's specs (P2-01). The meta comes from contracts/slate-meta.json (slateMeta in the specs). */

export function card(overrides: Partial<ProjectResource> = {}): ProjectResource {
  return {
    id: 'p1',
    title: 'The Invisible Border',
    format: { code: 'series', optionId: null, name: null, hidden: false },
    genre: { code: 'thriller', optionId: null, name: null, hidden: false },
    stage: 'packaging',
    stageChangedAt: '2026-11-15T10:00:00Z',
    audience: 'internal',
    sharedBy: null,
    coprod: false,
    origin: 'internal',
    productionType: 'proprietary',
    budgetTier: '5_10m',
    logline: 'A prosecutor pulls one thread.',
    tagline: null,
    checklist: { done: 0, total: 27 },
    people: [],
    peopleCount: 0,
    cover: null,
    createdAt: '2026-11-15T10:00:00Z',
    updatedAt: '2026-11-15T10:00:00Z',
    archivedAt: null,
    canArchive: true,
    greenlight: null,
    ...overrides,
  }
}

export function detail(overrides: Partial<ProjectDetailResource> = {}): ProjectDetailResource {
  return {
    ...card(),
    language: 'Spanish',
    episodes: "8 × 50'",
    territory: 'MX · US Hispanic',
    concept: 'A taut serialized thriller.',
    whyNow: 'Cross-border crime drama travels.',
    references: 'ZeroZeroZero, The Bridge',
    participants: 'Showrunner TBD',
    packaging: 'Casting By',
    notes: 'Find a showrunner',
    createdBy: { id: 'u1', name: 'Ana García' },
    checklist: { done: 0, total: 27, items: [] },
    links: [],
    commentCount: 0,
    partnership: null,
    can: {
      update: true,
      comment: true,
      managePeople: true,
      managePartners: true,
      managePartnerPeople: false,
      leave: false,
      archive: true,
      restore: false,
      manageDocuments: false,
      removeCover: false,
      autofill: false,
      share: false,
      seeBudget: false,
      editBudget: false,
      seeShortlist: false,
      editShortlist: false,
      editPrepro: false,
      seeMedia: false,
      manageDistribution: false,
    },
    ...overrides,
  } as ProjectDetailResource
}
