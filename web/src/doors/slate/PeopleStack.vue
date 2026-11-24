<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

import type { ProjectPersonResource } from '@/api/generated/prodmee'
import { PmAvatar } from '@/shared/design-system'

/*
 * The people on a card or a row (prototype cardHTML, 1694-1713; P2-02 P8 = A): up to four avatars
 * and "+N"; externals in their own tone. The avatars are decorative; the names are read out.
 */
const props = defineProps<{ people: ProjectPersonResource[]; count: number }>()
const { t } = useI18n()
const more = computed(() => Math.max(0, props.count - props.people.length))
const spoken = computed(() =>
  t(
    'slate.people.onProject',
    { names: props.people.map((p) => p.name).join(', '), count: props.count },
    props.count,
  ),
)
</script>

<template>
  <span v-if="count > 0" class="stack" data-test="people-stack">
    <span class="visually-hidden">{{ spoken }}</span>
    <PmAvatar
      v-for="p in people"
      :key="p.id"
      :name="p.name"
      :src="p.photo?.sm ?? null"
      :tone="p.external ? 'external' : 'internal'"
      size="sm"
    />
    <span v-if="more" class="stack__more" aria-hidden="true" data-test="people-more"
      >+{{ more }}</span
    >
  </span>
</template>

<style scoped>
.stack {
  display: inline-flex;
  align-items: center;
}
/* P2-02 half 2 walk G3: one :deep() around both (a second :deep() is not compiled; the rule was dropped). */
.stack :deep(.pm-avatar + .pm-avatar) {
  margin-left: calc(var(--sp-2) * -1);
}
.stack > :deep(.pm-avatar) {
  box-shadow: 0 0 0 var(--hairline) var(--card);
}
/* CH-001 part 4 (0b): Inter, Caption, tabular figures (the code font is for codes and ids only). */
.stack__more {
  margin-left: var(--sp-1);
  color: var(--text2);
  font-size: var(--fs-xs);
  font-variant-numeric: tabular-nums;
}
</style>
