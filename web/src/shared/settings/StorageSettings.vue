<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { v1CompanyStorage, type V1CompanyStorage200Data } from '@/api/generated/prodmee'
import { PmCard, PmNotice } from '@/shared/design-system'

/*
 * The company's storage (P2-05, D-B6, C5; TD-059): what it uses against its quota, and what deleted
 * files will free and on which day they are removed for good (30 days after deletion). Owners and
 * admins. A partner's uploads to the company's shared projects count here too.
 */
const { t, locale } = useI18n()
const storage = ref<V1CompanyStorage200Data | null>(null)
const failed = ref(false)

onMounted(async () => {
  const response = await v1CompanyStorage()
  if (response.status === 200) storage.value = response.data.data
  else failed.value = true
})

function size(bytes: number): string {
  const units = ['B', 'KB', 'MB', 'GB', 'TB']
  let value = bytes
  let unit = 0
  while (value >= 1024 && unit < units.length - 1) {
    value /= 1024
    unit++
  }
  return `${new Intl.NumberFormat(locale.value, { maximumFractionDigits: unit < 3 ? 0 : 1 }).format(value)} ${units[unit]}`
}
const percent = computed(() =>
  storage.value
    ? Math.min(100, Math.floor((storage.value.usedBytes * 100) / storage.value.quotaBytes))
    : 0,
)
const day = (on: string) =>
  new Intl.DateTimeFormat(locale.value, { dateStyle: 'medium' }).format(new Date(`${on}T00:00:00`))
</script>

<template>
  <PmCard data-test="storage">
    <h2 class="storage__title">{{ t('storage.title') }}</h2>
    <PmNotice v-if="failed" tone="error">{{ t('storage.loadFailed') }}</PmNotice>
    <template v-else-if="storage">
      <p class="storage__figure mono" data-test="storage-used">
        {{
          t('storage.used', {
            used: size(storage.usedBytes),
            quota: size(storage.quotaBytes),
            percent,
          })
        }}
      </p>
      <div
        class="depth__bar"
        :class="{ 'depth__bar--over': percent >= 90 }"
        role="progressbar"
        :aria-valuenow="percent"
        aria-valuemin="0"
        aria-valuemax="100"
        :aria-label="t('storage.title')"
      >
        <i :style="{ width: `${percent}%` }" />
      </div>
      <p class="storage__text">{{ t('storage.text') }}</p>
      <ul v-if="storage.freeing.length" class="storage__freeing" data-test="storage-freeing">
        <li v-for="f in storage.freeing" :key="f.on">
          {{ t('storage.frees', { size: size(f.bytes), day: day(f.on) }) }}
        </li>
      </ul>
    </template>
  </PmCard>
</template>

<style src="@/doors/slate/depth.css"></style>
<style scoped>
.storage__title {
  margin: 0 0 var(--sp-3);
  font-size: var(--fs-lg);
  font-weight: var(--fw-bold);
}
.storage__figure {
  margin: 0 0 var(--sp-2);
  color: var(--text);
}
.storage__text {
  margin: var(--sp-3) 0 0;
  color: var(--text3);
  font-size: var(--fs-sm);
}
.storage__freeing {
  margin: var(--sp-2) 0 0;
  padding-left: var(--sp-5);
  color: var(--text2);
  font-size: var(--fs-sm);
}
</style>
