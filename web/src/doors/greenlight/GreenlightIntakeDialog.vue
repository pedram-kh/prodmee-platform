<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { Check } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import { v1GreenlightIntake, type IntakeRequest } from '@/api/generated/prodmee'
import {
  PmBadge,
  PmButton,
  PmDialog,
  PmField,
  PmIcon,
  PmInput,
  PmNotice,
  PmTextarea,
  useToast,
} from '@/shared/design-system'
import { useGreenlight } from './context'
import { DOCUMENTS_PROVIDED, INTAKE } from './types'

/*
 * P3: the project intake form (the prototype's glIntakeOpen, L6106–L6169): Business affairs, then
 * Finance · final confirmed financing, then the 17 documents provided as toggle chips. The six
 * required fields are starred. An empty field shows the project's genre, logline and company name
 * (the API's `prefill`); they are saved only when the person saves. Only what changed is sent.
 * Read-only for those who do not run the pipeline. No "Step n" in the title (P7 = A).
 */
const open = defineModel<boolean>('open', { required: true })
const { t } = useI18n()
const toast = useToast()
const { answer, busy, run } = useGreenlight()

const p = computed(() => answer.value?.pipeline ?? null)
const editable = computed(() => Boolean(answer.value?.can.run))
const draft = reactive<Record<string, string>>({})
const provided = ref<string[]>([])
const prefilled = ref(false)

function stored(key: string): string {
  return p.value?.intake.fields[key] ?? ''
}

function reset(): void {
  const intake = p.value?.intake
  prefilled.value = false
  for (const key of [
    ...INTAKE.business,
    ...INTAKE.businessText,
    ...INTAKE.finance,
    ...INTAKE.financeText,
  ]) {
    let value = stored(key)
    const offered = intake?.prefill?.[key as 'genre' | 'logline' | 'prodco']
    if (value.trim() === '' && editable.value && offered) {
      value = offered
      prefilled.value = true
    }
    draft[key] = value
  }
  provided.value = [...(intake?.documentsProvided ?? [])]
}
watch(open, (now) => {
  if (now) reset()
})

const required = new Set<string>(INTAKE.required)
const done = computed(() => INTAKE.required.filter((k) => (draft[k] ?? '').trim() !== '').length)
const label = (key: string) => `${t(`greenlight.intake.${key}`)}${required.has(key) ? ' *' : ''}`

function toggle(key: string): void {
  if (!editable.value) return
  provided.value = provided.value.includes(key)
    ? provided.value.filter((k) => k !== key)
    : [...provided.value, key]
}

async function save(): Promise<void> {
  const fields: Record<string, string | null> = {}
  for (const [key, value] of Object.entries(draft)) {
    if (value.trim() !== stored(key).trim()) fields[key] = value.trim() === '' ? null : value
  }
  const before = [...(p.value?.intake.documentsProvided ?? [])].sort().join()
  const body: IntakeRequest = {}
  if (Object.keys(fields).length) body.fields = fields as IntakeRequest['fields']
  if ([...provided.value].sort().join() !== before)
    body.documentsProvided = DOCUMENTS_PROVIDED.filter((k) =>
      provided.value.includes(k),
    ) as IntakeRequest['documentsProvided']
  if (!body.fields && !body.documentsProvided) {
    open.value = false
    return
  }
  if (await run(() => v1GreenlightIntake(answer.value!.project.id, body))) {
    toast.show(t('greenlight.intakeDialog.saved'), 'ok')
    open.value = false
  }
}
</script>

<template>
  <PmDialog
    v-model:open="open"
    size="lg"
    :title="t('greenlight.intakeDialog.title')"
    :description="answer?.project.title"
  >
    <div class="gli" data-test="gl-intake-dialog">
      <div class="gli__status">
        <PmBadge
          :status="
            done === INTAKE.required.length
              ? 'greenlightProgress.complete'
              : 'greenlightProgress.inProgress'
          "
        />
        <span>{{
          t('greenlight.intakeDialog.status', { done, required: INTAKE.required.length })
        }}</span>
        <span v-if="p?.manager">{{
          t('greenlight.intakeDialog.manager', { name: p.manager.name })
        }}</span>
      </div>
      <PmNotice v-if="!editable" tone="info">{{ t('greenlight.intakeDialog.readOnly') }}</PmNotice>
      <PmNotice v-else-if="prefilled" tone="info" data-test="gl-intake-prefilled">{{
        t('greenlight.intakeDialog.prefilled')
      }}</PmNotice>

      <section class="gli__section" aria-labelledby="gli-business">
        <h3 id="gli-business" class="gli__heading">{{ t('greenlight.intakeDialog.business') }}</h3>
        <div class="gli__grid">
          <PmField v-for="key in INTAKE.business" :key="key" :label="label(key)">
            <PmInput
              v-model="draft[key]"
              :readonly="!editable"
              maxlength="500"
              :data-test="`gl-intake-${key}`"
            />
          </PmField>
        </div>
        <PmField v-for="key in INTAKE.businessText" :key="key" :label="label(key)">
          <PmTextarea
            v-model="draft[key]"
            :rows="key === 'logline' ? 2 : 3"
            :readonly="!editable"
            maxlength="5000"
            :data-test="`gl-intake-${key}`"
          />
        </PmField>
      </section>

      <section class="gli__section" aria-labelledby="gli-finance">
        <h3 id="gli-finance" class="gli__heading">{{ t('greenlight.intakeDialog.finance') }}</h3>
        <div class="gli__grid">
          <PmField v-for="key in INTAKE.finance" :key="key" :label="label(key)">
            <PmInput
              v-model="draft[key]"
              :readonly="!editable"
              maxlength="500"
              :data-test="`gl-intake-${key}`"
            />
          </PmField>
        </div>
        <PmField v-for="key in INTAKE.financeText" :key="key" :label="label(key)">
          <PmTextarea
            v-model="draft[key]"
            :rows="3"
            :readonly="!editable"
            maxlength="5000"
            :data-test="`gl-intake-${key}`"
          />
        </PmField>
      </section>

      <section class="gli__section" aria-labelledby="gli-cap">
        <h3 id="gli-cap" class="gli__heading">{{ t('greenlight.intakeDialog.cap') }}</h3>
        <p class="gli__hint">{{ t('greenlight.intakeDialog.capHint') }}</p>
        <ul class="gli__chips">
          <li v-for="key in DOCUMENTS_PROVIDED" :key="key">
            <button
              type="button"
              class="gli__chip"
              :aria-pressed="provided.includes(key)"
              :disabled="!editable"
              :data-test="`gl-provided-${key}`"
              @click="toggle(key)"
            >
              <PmIcon v-if="provided.includes(key)" :icon="Check" size="sm" />
              {{ t(`greenlight.documents_provided.${key}`) }}
            </button>
          </li>
        </ul>
      </section>
      <p class="gli__hint">{{ t('greenlight.intakeDialog.required') }}</p>
    </div>
    <template #footer>
      <PmButton data-test="gl-intake-cancel" @click="open = false">{{
        editable ? t('ui.cancel') : t('ui.close')
      }}</PmButton>
      <PmButton
        v-if="editable"
        variant="primary"
        :loading="busy"
        data-test="gl-intake-save"
        @click="save"
        >{{ t('greenlight.intakeDialog.save') }}</PmButton
      >
    </template>
  </PmDialog>
</template>

<style scoped>
.gli {
  display: grid;
  gap: var(--sp-6);
  min-width: 0;
}
.gli__status {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--sp-3);
  color: var(--text2);
  font-size: var(--fs-sm);
}
.gli__section {
  display: grid;
  gap: var(--sp-4);
  min-width: 0;
}
.gli__heading {
  margin: 0;
  color: var(--text2);
  font-size: var(--fs-label);
  font-weight: var(--fw-semibold);
  letter-spacing: var(--ls-label);
  text-transform: uppercase;
}
.gli__grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(var(--depth-field-min), 100%), 1fr));
  gap: var(--sp-4);
}
.gli__hint {
  margin: 0;
  color: var(--text3);
  font-size: var(--fs-xs);
}
.gli__chips {
  display: flex;
  flex-wrap: wrap;
  gap: var(--sp-2);
  margin: 0;
  padding: 0;
  list-style: none;
}
.gli__chip {
  display: inline-flex;
  max-width: 100%;
  text-align: left;
  align-items: center;
  gap: var(--sp-1);
  padding: var(--sp-1) var(--sp-3);
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r-pill);
  background: transparent;
  color: var(--text2);
  font: inherit;
  font-size: var(--fs-xs);
  cursor: pointer;
}
.gli__chip[aria-pressed='true'] {
  border-color: var(--red-line);
  background: var(--red-glow2);
  color: var(--red-text);
  font-weight: var(--fw-semibold);
}
.gli__chip:disabled {
  cursor: default;
}
.gli__chip:focus-visible {
  outline: var(--bw-top-accent) solid var(--red-text);
  outline-offset: var(--hairline);
}
</style>
