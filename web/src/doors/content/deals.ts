import { useI18n } from 'vue-i18n'

import {
  MakeOfferRequestDealType,
  type OfferResource,
  type OfferResourceThreadItem,
} from '@/api/generated/prodmee'
import type { StatusKey } from '@/shared/design-system'

/*
 * P4 run 2 (access and deals): what the producer's and the writer's deal screens share. The six
 * deal types are the prototype's (DEAL_TYPES, N4698–4705) with the API's codes; a term is a label
 * and a value (1–10 of them, 60 and 120 characters at most).
 */
export const DEAL_TYPES = Object.values(MakeOfferRequestDealType)
export type DealType = (typeof DEAL_TYPES)[number]
export const MAX_TERMS = 10
export const TERM_LABEL_MAX = 60
export const TERM_VALUE_MAX = 120
export const NOTE_MAX = 2000
export const MONTHS_MIN = 1
export const MONTHS_MAX = 36

export interface Term {
  label: string
  value: string
}

/** A message of an offer's thread, as the API sends it (its terms a list or null; author, note and reason may be null). */
export type ThreadMessage = OfferResourceThreadItem

/** The thread of an offer (null outside the room). */
export function threadOf(offer: OfferResource): ThreadMessage[] {
  return offer.thread ?? []
}

/** The terms the other side sent last (a counter's or a revision's), to start an answer from. */
export function lastTerms(offer: OfferResource): Term[] {
  const messages = threadOf(offer)
  for (let i = messages.length - 1; i >= 0; i--) {
    const terms = messages[i]?.terms
    if (terms && terms.length > 0) return terms.map((t) => ({ ...t }))
  }
  return offer.terms.map((t) => ({ ...t }))
}

/** Rows that are filled in; a row with only one half is incomplete. */
export function filledTerms(rows: Term[]): Term[] {
  return rows
    .map((r) => ({ label: r.label.trim(), value: r.value.trim() }))
    .filter((r) => r.label !== '' && r.value !== '')
}
export function incompleteTerms(rows: Term[]): boolean {
  return rows.some((r) => (r.label.trim() === '') !== (r.value.trim() === ''))
}

/** Whether the offer is still open (a turn is waiting on one of the two sides). */
export function isOpen(offer: { status: string }): boolean {
  return offer.status === 'awaiting_writer' || offer.status === 'awaiting_producer'
}

/** The pill of an offer, as its company sees it (prototype ctOfferMeta, N4995–5001). */
export function producerPill(offer: { status: string }): StatusKey {
  switch (offer.status) {
    case 'awaiting_writer':
      return 'offer.awaitingWriter'
    case 'awaiting_producer':
      return 'offer.counterReceived'
    case 'accepted':
      return 'offer.active'
    case 'withdrawn':
      return 'offer.withdrawn'
    case 'frozen':
      return 'offer.paused'
    default:
      return 'offer.declined'
  }
}

/** The pill of an offer, as the writer sees it (prototype wOffersHTML, N5233–5240). */
export function writerPill(offer: { status: string }): StatusKey {
  switch (offer.status) {
    case 'awaiting_writer':
      return 'offer.needsReply'
    case 'awaiting_producer':
      return 'offer.awaitingProducer'
    case 'accepted':
      return 'offer.accepted'
    case 'withdrawn':
      return 'offer.withdrawn'
    case 'frozen':
      return 'offer.paused'
    default:
      return 'offer.declined'
  }
}

/** The ones waiting for the viewer first; otherwise the API's order (the newest first). */
export function yoursFirst<T extends { yourTurn: boolean }>(offers: T[]): T[] {
  return [...offers.filter((o) => o.yourTurn), ...offers.filter((o) => !o.yourTurn)]
}

/** Labels for deal types and thread messages in the current language. */
export function useDealLabels() {
  const { t } = useI18n()
  return {
    dealType: (code: string) => t(`content.dealTypes.${code}.label`),
    dealTypeDescription: (code: string) => t(`content.dealTypes.${code}.description`),
    frozenReason: (code: string | null | undefined) =>
      code ? t(`content.deals.frozenReasons.${code}`) : '',
  }
}
