import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

import type { SelectOption } from '@/shared/design-system'
import { choiceValue, type Choice } from './labels'
import { useSlateStore } from './slateStore'

/**
 * The format and genre dropdowns of the create and edit forms (C7): the built-in items in the
 * sources' order, then the company's own visible items. A hidden option is offered only when it is
 * the project's current value (marked "hidden"), so saving the project keeps it.
 */
export function useChoiceOptions() {
  const { t } = useI18n()
  const slate = useSlateStore()

  function options(
    kind: 'format' | 'genre',
    current: Choice | null,
    none?: string,
  ): SelectOption[] {
    const codes = kind === 'format' ? (slate.meta?.formats ?? []) : (slate.meta?.genres ?? [])
    const own = kind === 'format' ? slate.formats : slate.genres
    const currentValue = choiceValue(current)
    return [
      ...(none !== undefined ? [{ value: '', label: none }] : []),
      ...codes.map((code) => ({ value: `c:${code}`, label: t(`slate.${kind}.${code}`) })),
      ...own
        .filter((o) => !o.hidden || `o:${o.id}` === currentValue)
        .map((o) => ({
          value: `o:${o.id}`,
          label: o.hidden ? t('slate.options.hiddenName', { name: o.name }) : o.name,
        })),
    ]
  }

  return {
    formats: (current: Choice | null) => options('format', current),
    genres: (current: Choice | null) => options('genre', current, '—'),
    ready: computed(() => slate.meta !== null),
  }
}
