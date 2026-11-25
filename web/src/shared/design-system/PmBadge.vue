<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

import { statusEntry, type StatusKey, type StatusTone } from './status'

/*
 * CH-001 part 4 (DESIGN-SYSTEM.md §6): a status is a pill (a 6px dot, the word, its tone at 15 %),
 * from the ONE status table (status.ts) through `status`; its label comes from the table unless the
 * slot gives one (a word with a number in it). Without `status`, a chip: a category or attribute
 * (a role, Coprod, External), the Chip text style on the raised fill or its tone's tint; `dot`
 * makes it a pill. The old tone names (ok, warn, red) still map.
 */
type LegacyTone = 'ok' | 'warn' | 'red'
/** A chip may also use the accent (an owner's role); a status never does. */
type ChipTone = StatusTone | 'accent'
const props = withDefaults(
  defineProps<{ tone?: ChipTone | LegacyTone; status?: StatusKey; dot?: boolean }>(),
  { tone: 'neutral', status: undefined, dot: false },
)
const { t } = useI18n()

const LEGACY: Record<LegacyTone, ChipTone> = { ok: 'success', warn: 'warning', red: 'accent' }
const entry = computed(() => (props.status ? statusEntry(props.status) : null))
const tone = computed<ChipTone>(() => {
  if (entry.value) return entry.value.tone
  return (LEGACY as Record<string, ChipTone>)[props.tone] ?? (props.tone as ChipTone)
})
const pill = computed(() => Boolean(entry.value) || props.dot)
</script>

<template>
  <span
    class="pm-badge"
    :class="[`pm-badge--${tone}`, pill ? 'pm-badge--pill' : 'pm-badge--chip']"
    :data-tone="tone"
  >
    <span v-if="pill" class="pm-badge__dot" aria-hidden="true" />
    <slot>{{ entry ? t(entry.label) : '' }}</slot>
  </span>
</template>

<style scoped>
.pm-badge {
  display: inline-flex;
  align-items: center;
  gap: var(--sp-2);
  border-radius: var(--r-pill);
  line-height: var(--lh-tight);
  white-space: nowrap;
}
/* The status pill: Caption strong, a 6px dot, the tone's text on its tint. */
.pm-badge--pill {
  padding: var(--sp-1) var(--sp-3);
  font-size: var(--fs-xs);
  font-weight: var(--fw-medium);
}
.pm-badge__dot {
  flex: none;
  width: var(--dot-sm);
  height: var(--dot-sm);
  border-radius: var(--r-round);
  background: currentcolor;
}
/* The chip: the Chip text style (10.5, 700, uppercase, +0.4). */
.pm-badge--chip {
  padding: var(--hairline) var(--sp-2);
  font-size: var(--fs-2xs);
  font-weight: var(--fw-bold);
  letter-spacing: var(--ls-chip);
  text-transform: uppercase;
}
.pm-badge--neutral {
  background: var(--status-neutral-glow);
  color: var(--status-neutral);
}
.pm-badge--chip.pm-badge--neutral {
  background: var(--card2);
  color: var(--text2);
}
.pm-badge--success {
  background: var(--ok-glow);
  color: var(--ok);
}
.pm-badge--info {
  background: var(--info-glow);
  color: var(--info-text);
}
.pm-badge--warning {
  background: var(--warn-glow);
  color: var(--warn);
}
.pm-badge--danger {
  background: var(--danger-glow);
  color: var(--danger-text);
}
.pm-badge--ai {
  background: var(--ai-glow);
  color: var(--suggested-text);
}
.pm-badge--accent {
  background: var(--red-glow2);
  color: var(--red-text);
}
</style>
