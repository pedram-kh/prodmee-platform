<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

import type { ToolRunResource } from '@/api/generated/prodmee'
import { PmButton } from '@/shared/design-system'

/*
 * A change Sícala proposes (P1-06, D4, C1, C2): exactly what will change — for an invitation the
 * email and role — and Confirm / Reject while it waits. Nothing happens until Confirm.
 */
const props = defineProps<{ run: ToolRunResource; busy: boolean }>()
const emit = defineEmits<{ confirm: []; reject: [] }>()
const { t, te } = useI18n()

const rows = computed(() =>
  Object.entries(props.run.summary).map(([key, value]) => {
    // `links.<name>` (a project link) and, P4 run 3, `terms.<label>` (an offer's term) carry a name.
    const prefix = ['links.', 'terms.'].find((p) => key.startsWith(p))
    const field = prefix ? prefix.slice(0, -1) : key
    const label = te(`sicala.fields.${field}`)
      ? t(`sicala.fields.${field}`) + (prefix ? ` · ${key.slice(prefix.length)}` : '')
      : key
    const shown = key === 'role' && te(`roles.${value}`) ? t(`roles.${value}`) : value
    return { key, label, value: shown }
  }),
)
const waiting = computed(() => props.run.status === 'proposed')
const outcome = computed(() =>
  props.run.status === 'rejected' && props.run.reason === 'expired'
    ? t('sicala.proposal.expired')
    : t(`sicala.proposal.${props.run.status}`),
)
</script>

<template>
  <section
    class="sicala-proposal"
    :class="`sicala-proposal--${run.status}`"
    :data-test="`proposal-${run.tool}`"
    :aria-label="t('sicala.proposal.title')"
  >
    <header class="sicala-proposal__head">
      <span class="sicala-proposal__label">{{ t('sicala.proposal.title') }}</span>
      <span class="sicala-proposal__tool">{{ t(`sicala.tools.${run.tool}`) }}</span>
    </header>
    <dl class="sicala-proposal__rows">
      <div v-for="row in rows" :key="row.key" class="sicala-proposal__row">
        <dt>{{ row.label }}</dt>
        <dd :data-test="`proposal-${row.key}`">{{ row.value }}</dd>
      </div>
    </dl>
    <footer class="sicala-proposal__foot">
      <template v-if="waiting">
        <PmButton size="sm" :disabled="busy" data-test="proposal-reject" @click="emit('reject')">{{
          t('sicala.proposal.reject')
        }}</PmButton>
        <PmButton
          size="sm"
          variant="primary"
          :disabled="busy"
          data-test="proposal-confirm"
          @click="emit('confirm')"
          >{{ t('sicala.proposal.confirm') }}</PmButton
        >
      </template>
      <span v-else class="sicala-proposal__outcome" data-test="proposal-outcome">{{
        outcome
      }}</span>
    </footer>
  </section>
</template>

<style>
/* CH-001 part 4: the card style (surface, 1px border, radius 10) with the ai tone: Sícala proposes. */
.sicala-proposal {
  display: grid;
  gap: var(--sp-3);
  padding: var(--sp-5);
  border: var(--hairline) solid var(--border);
  border-top: var(--bw-top-accent) solid var(--suggested);
  border-radius: var(--r-lg);
  background: var(--card);
}
.sicala-proposal__head {
  display: flex;
  justify-content: space-between;
  gap: var(--sp-3);
}
.sicala-proposal__label {
  color: var(--suggested-text);
  font-size: var(--fs-label);
  letter-spacing: var(--ls-label);
  text-transform: uppercase;
}
.sicala-proposal__tool {
  color: var(--text2);
  font-size: var(--fs-xs);
}
.sicala-proposal__rows {
  display: grid;
  gap: var(--sp-2);
  margin: 0;
}
.sicala-proposal__row {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(0, 2fr);
  gap: var(--sp-3);
  font-size: var(--fs-sm);
}
.sicala-proposal__row dt {
  color: var(--text3);
}
.sicala-proposal__row dd {
  margin: 0;
  overflow-wrap: anywhere;
  color: var(--text);
  font-weight: var(--fw-semibold);
}
.sicala-proposal__foot {
  display: flex;
  justify-content: flex-end;
  gap: var(--sp-3);
}
.sicala-proposal__outcome {
  color: var(--text2);
  font-size: var(--fs-xs);
}
.sicala-proposal--executed .sicala-proposal__outcome {
  color: var(--ok);
}
.sicala-proposal--failed .sicala-proposal__outcome {
  color: var(--danger-text);
}
</style>
