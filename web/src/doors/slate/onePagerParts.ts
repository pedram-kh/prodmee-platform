import { computed, type ComputedRef } from 'vue'
import { useI18n } from 'vue-i18n'

import { useSlateLabels } from './labels'
import type { OnePagerFields } from './OnePager.vue'

/*
 * The one-pager's derived parts, shared by the client's page (OnePager, unchanged) and the project
 * page's header card and Overview (CH-001 part 5): the references as a list, each detail under its
 * own name (walk F6), and the hero's "format · genre" line.
 */
export function useOnePagerParts(sheet: () => OnePagerFields): {
  references: ComputedRef<string[]>
  details: ComputedRef<{ key: string; label: string; value: string }[]>
  eyebrow: ComputedRef<string>
} {
  const { t } = useI18n()
  const labels = useSlateLabels()
  const references = computed(() =>
    (sheet().references ?? '')
      .split(/[,\n]/)
      .map((r) => r.trim())
      .filter(Boolean),
  )
  const details = computed(() => {
    const p = sheet()
    return [
      { key: 'format', label: t('slate.project.fields.format'), value: labels.format(p.format) },
      { key: 'genre', label: t('slate.project.fields.genre'), value: labels.genre(p.genre) },
      { key: 'language', label: t('slate.project.fields.language'), value: p.language ?? '' },
      { key: 'episodes', label: t('slate.project.fields.episodes'), value: p.episodes ?? '' },
      { key: 'territory', label: t('slate.project.fields.territory'), value: p.territory ?? '' },
    ].filter((d) => d.value !== '')
  })
  const eyebrow = computed(() =>
    [labels.format(sheet().format), labels.genre(sheet().genre)].filter(Boolean).join(' · '),
  )
  return { references, details, eyebrow }
}
