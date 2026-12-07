import { useI18n } from 'vue-i18n'

import {
  DocumentKind,
  MaterialUploadRequestContentType,
  ProductionStage,
  ProjectRequestFormatCode,
  ProjectRequestGenreCode,
  StoryRequestLanguage,
  VideoStartRequestContentType,
} from '@/api/generated/prodmee'
import type { StatusKey } from '@/shared/design-system'
import { displayName } from '@/shared/profile/displayNames'

import { useContentListsStore, type ListKind } from './contentListsStore'

/*
 * P4 (content, run 1): what the writer's and the producer's screens share. Formats and genres: the
 * content lists (P4 run 3, V4; contentListsStore), managed by the platform admin; FORMATS and GENRES
 * are the Slate's built-in codes, used only until the lists have loaded. The seven production
 * stages and their percentages are the prototype's (PROD_STAGES, N4691–4697).
 */
export const FORMATS: readonly string[] = Object.values(ProjectRequestFormatCode)
export const GENRES: readonly string[] = Object.values(ProjectRequestGenreCode)
export const STAGES = Object.values(ProductionStage)
export type Stage = (typeof STAGES)[number]
export const STAGE_PERCENT: Record<Stage, number> = {
  concept: 12,
  script: 26,
  packaged: 44,
  proof: 58,
  pilot: 72,
  partial: 85,
  completed: 100,
}
export const KINDS = Object.values(DocumentKind)
export const LANGUAGE_CODES: readonly string[] = Object.values(StoryRequestLanguage)
/** The file types a material may be: the Slate's document types and video (MP4, MOV). */
export const MATERIAL_TYPES: readonly string[] = [
  ...Object.values(MaterialUploadRequestContentType),
  ...Object.values(VideoStartRequestContentType),
]
/** Published statuses: on Discover, and what a writer may withdraw. */
export const PUBLISHED = ['available', 'negotiating', 'optioned']

export { writerOf, type WriterSummary } from './writer'

/**
 * P4 run 2 W1: Discover keeps its search and filters in the address, and a story's page carries
 * them back ("Back to Content"). Only these keys, and only when set.
 */
export const DISCOVER_KEYS = ['q', 'format', 'genre', 'status', 'stage', 'language'] as const
export type DiscoverKey = (typeof DISCOVER_KEYS)[number]
export function discoverQuery(
  query: Record<string, unknown>,
): Partial<Record<DiscoverKey, string>> {
  const out: Partial<Record<DiscoverKey, string>> = {}
  for (const key of DISCOVER_KEYS) {
    const value = query[key]
    if (typeof value === 'string' && value !== '') out[key] = value
  }
  return out
}

/** A story's status pill: Prodmee's own withdrawal reads "Withdrawn by Prodmee". */
export function storyStatusKey(story: { status: string; withdrawnByProdmee?: boolean }): StatusKey {
  if (story.status === 'withdrawn' && story.withdrawnByProdmee) return 'story.withdrawnByProdmee'
  return `story.${story.status}` as StatusKey
}

/**
 * Labels for a story's codes in the current language. Formats and genres are named by the content
 * lists (V4: an option the admin added or renamed); a code the lists do not have yet falls back to
 * the Slate's label, then to the code itself.
 */
export function useContentLabels() {
  const { t, te, locale } = useI18n()
  const lists = useContentListsStore()
  void lists.ensure()
  const listName = (kind: ListKind, code: string | null | undefined): string => {
    if (!code) return ''
    const item = lists.find(kind, code)
    if (item) return locale.value === 'es' ? item.nameEs : item.nameEn
    return te(`slate.${kind}.${code}`) ? t(`slate.${kind}.${code}`) : code
  }
  const format = (code: string | null | undefined) => listName('format', code)
  const genre = (code: string | null | undefined) => listName('genre', code)
  const language = (code: string | null | undefined) =>
    code ? displayName('language', code, locale.value) : ''
  return {
    format,
    genre,
    /** The options to choose from (V4): visible ones, and the current value if hidden. */
    options: (kind: ListKind, current?: string | null) => {
      const items = lists.loaded
        ? lists.offered(kind, current).map((i) => i.code)
        : [...(kind === 'format' ? FORMATS : GENRES)]
      return items.map((code) => ({ value: code, label: listName(kind, code) }))
    },
    /** Discover's filter options: visible ones and those still in use. */
    filterOptions: (kind: ListKind) => {
      const items = lists.loaded
        ? lists.filters(kind).map((i) => i.code)
        : [...(kind === 'format' ? FORMATS : GENRES)]
      return items.map((code) => ({ value: code, label: listName(kind, code) }))
    },
    language,
    stage: (code: string) => t(`content.stages.${code}`),
    kind: (code: string) => t(`content.kinds.${code}`),
    /** "Series · Drama · Spanish": the parts a story has. */
    line: (story: { format: string; genre: string | null; language?: string | null }) =>
      [format(story.format), genre(story.genre), language(story.language)]
        .filter(Boolean)
        .join(' · '),
  }
}

/** A file size as MB or KB in the current language. */
export function fileSize(bytes: number | string | null | undefined, locale: string): string {
  const n = Number(bytes)
  if (bytes === null || bytes === undefined || !Number.isFinite(n)) return ''
  const mb = n / (1024 * 1024)
  return mb >= 1
    ? `${mb.toLocaleString(locale, { maximumFractionDigits: 1 })} MB`
    : `${Math.max(1, Math.round(n / 1024)).toLocaleString(locale)} KB`
}

/** Opens a short-lived link in a new tab, or downloads it. */
export function openLink(url: string, download: boolean): void {
  if (download) {
    const a = document.createElement('a')
    a.href = url
    a.rel = 'noopener'
    a.click()
  } else {
    window.open(url, '_blank', 'noopener')
  }
}
