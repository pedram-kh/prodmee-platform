import { useI18n } from 'vue-i18n'

/** A project's format or genre as the API gives it (C7): a built-in code or a company option. */
export interface Choice {
  code: string | null
  optionId: string | null
  name: string | null
  hidden: boolean
}

/** What a label needs of a choice: the client's page has no option id (P2-04). */
export type ChoiceLabel = Pick<Choice, 'code' | 'name'>

const BUDGETS: Record<string, string> = {
  '0_1m': '$0–1M',
  '1_3m': '$1–3M',
  '3_5m': '$3–5M',
  '5_10m': '$5–10M',
  '10_20m': '$10–20M',
  '20m_plus': '$20M+',
}

/** Budget bands are shown as written in every language (the prototype's BUDGETS, 1384). */
export function budgetLabel(code: string | null | undefined): string {
  return code ? (BUDGETS[code] ?? code) : ''
}

/**
 * Labels for the Slate's codes in the current language: built-in items are translated; a
 * company's own format or genre is shown as typed (C7).
 */
export function useSlateLabels() {
  const { t } = useI18n()
  return {
    stage: (code: string) => t(`slate.stage.${code}`),
    format: (choice: ChoiceLabel | null | undefined) =>
      choice ? (choice.name ?? (choice.code ? t(`slate.format.${choice.code}`) : '')) : '',
    genre: (choice: ChoiceLabel | null | undefined) =>
      choice ? (choice.name ?? (choice.code ? t(`slate.genre.${choice.code}`) : '')) : '',
    origin: (code: string) => t(`slate.origin.${code}`),
    budget: budgetLabel,
    /**
     * CH-009 F11d: the card tag from the production type: "Coprod" or "Service"; nothing for
     * Proprietary (or for someone who does not see the type).
     */
    productionTag: (type: string | null | undefined) =>
      type === 'coproduction'
        ? t('partners.coprod')
        : type === 'service'
          ? t('slate.card.service')
          : '',
    checklistItem: (key: string) => t(`slate.checklist.item.${key}`),
    phase: (key: string) => t(`slate.checklist.phase.${key}`),
  }
}

/** The select value of a choice: `c:<code>` or `o:<option id>` (one select for both kinds). */
export function choiceValue(choice: Choice | null | undefined): string {
  if (!choice) return ''
  return choice.optionId ? `o:${choice.optionId}` : choice.code ? `c:${choice.code}` : ''
}

/** The request body for a select value, or null for "none". */
export function choiceBody(value: string): { code: string } | { optionId: string } | null {
  if (value.startsWith('c:')) return { code: value.slice(2) }
  if (value.startsWith('o:')) return { optionId: value.slice(2) }
  return null
}
