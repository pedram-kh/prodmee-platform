<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { Plus, X } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import {
  PreproItemRequestList,
  v1ProjectsPreproDestroy,
  v1ProjectsPreproIndex,
  v1ProjectsPreproStore,
  v1ProjectsPreproUpdate,
  type PreproItemRequest,
  type PreproResource,
  type ProjectDetailResource,
} from '@/api/generated/prodmee'
import { PmButton, PmField, PmInput, PmSkeleton, useToast } from '@/shared/design-system'
import { useFieldErrors } from '@/shared/forms/useFieldErrors'
import ProjectDocuments from './ProjectDocuments.vue'
import { formatMinor, minorToInput, toMinor } from './money'
import { onTabRefresh } from './tabRefresh'

/*
 * Pre-production (P2-05 B-S4; prototype 3666–3719, 3755): the cast, crew, locations and equipment
 * lists, each item with a detail and a cost, and the four document folders. Costs count as spent in
 * the linked budget department. Differs from the prototype: an external sees the lists and folders
 * without costs and without "Contracts & insurance" (QB3 = B); a partner with edit adds and edits
 * items but never sets a cost (C4); `.xls` is refused, DOCX added for breakdown and contracts (DB-9).
 */
type List = keyof typeof PreproItemRequestList
const LISTS = Object.values(PreproItemRequestList) as List[]

const props = defineProps<{ project: ProjectDetailResource }>()
const { t, locale } = useI18n()
const toast = useToast()
const fields = useFieldErrors()
const prepro = ref<PreproResource | null>(null)
const forms = reactive(
  Object.fromEntries(LISTS.map((l) => [l, { name: '', detail: '', cost: '' }])) as Record<
    List,
    { name: string; detail: string; cost: string }
  >,
)

const of = (list: List) => (prepro.value?.items ?? []).filter((i) => i.list === list)
function money(minor: number | null): string {
  const p = prepro.value
  if (minor === null || !p?.currency) return ''
  return formatMinor(minor, p.currency, p.exponent, locale.value)
}

async function load(): Promise<void> {
  const response = await v1ProjectsPreproIndex(props.project.id)
  if (response.status === 200) prepro.value = response.data.data
}
onMounted(load)
// CH-001 part 5 (C1): loaded again each time its tab is opened again.
onTabRefresh(load)

async function write(call: () => Promise<{ status: number; data: unknown }>): Promise<boolean> {
  fields.clear()
  const response = await call()
  if (response.status === 200) {
    prepro.value = (response.data as { data: PreproResource }).data
    return true
  }
  fields.set(response.data)
  if (!fields.has()) toast.show(t('errors.generic'), 'error')
  return false
}

function cost(text: string): number | null | undefined {
  if (text.trim() === '') return null
  const minor = toMinor(text, prepro.value?.exponent ?? 2)
  if (minor === null) {
    toast.show(t('budget.invalidAmount'), 'error')
    return undefined
  }
  return minor
}

async function add(list: List): Promise<void> {
  const form = forms[list]
  if (!form.name.trim()) return
  const body: PreproItemRequest = { list, name: form.name, detail: form.detail.trim() || null }
  if (prepro.value?.can.setCost) {
    const minor = cost(form.cost)
    if (minor === undefined) return
    body.costMinor = minor
  }
  if (await write(() => v1ProjectsPreproStore(props.project.id, body)))
    Object.assign(form, { name: '', detail: '', cost: '' })
}

async function setCost(id: string, text: string): Promise<void> {
  const minor = cost(text)
  if (minor === undefined) return
  await write(() => v1ProjectsPreproUpdate(props.project.id, id, { costMinor: minor }))
}
const remove = (id: string) => write(() => v1ProjectsPreproDestroy(props.project.id, id))
const value = (e: Event) => (e.target as HTMLInputElement).value
</script>

<template>
  <section class="depth prepro" data-test="prepro">
    <div class="depth__head">
      <h2 class="depth__title mono">{{ t('prepro.title') }}</h2>
    </div>
    <PmSkeleton v-if="!prepro" :lines="2" />
    <template v-else>
      <p v-if="prepro.seesCosts" class="depth__hint">{{ t('prepro.hint') }}</p>
      <div v-for="list in LISTS" :key="list" class="depth__group" :data-test="`prepro-${list}`">
        <h3 class="depth__subtitle">{{ t(`prepro.lists.${list}`) }} · {{ of(list).length }}</h3>
        <ul v-if="of(list).length" class="depth__list">
          <li v-for="item in of(list)" :key="item.id" class="depth__row" data-test="prepro-item">
            <div class="depth__grow">
              <span class="depth__name">{{ item.name }}</span>
              <span v-if="item.detail" class="depth__meta">{{ item.detail }}</span>
            </div>
            <PmInput
              v-if="prepro.can.setCost"
              class="prepro__cost"
              :model-value="
                item.costMinor === null ? '' : minorToInput(item.costMinor, prepro.exponent)
              "
              inputmode="decimal"
              :placeholder="t('prepro.cost')"
              :aria-label="t('prepro.costOf', { name: item.name })"
              data-test="prepro-cost"
              @change="setCost(item.id, value($event))"
            />
            <span
              v-else-if="item.costMinor !== null"
              class="mono depth__figure"
              data-test="prepro-cost-read"
              >{{ money(item.costMinor) }}</span
            >
            <PmButton
              v-if="item.can.remove"
              size="sm"
              variant="ghost"
              :icon="X"
              icon-only
              :label="t('prepro.remove', { name: item.name })"
              data-test="prepro-remove"
              @click="remove(item.id)"
            />
          </li>
        </ul>
        <p v-else class="depth__empty">{{ t('prepro.empty') }}</p>
        <form
          v-if="prepro.can.edit"
          class="depth__add"
          :data-test="`prepro-form-${list}`"
          @submit.prevent="add(list)"
        >
          <PmField :label="t('prepro.name')" :error="fields.error('name')">
            <PmInput v-model="forms[list].name" data-test="prepro-new-name" />
          </PmField>
          <PmField :label="t('prepro.detail')">
            <PmInput v-model="forms[list].detail" data-test="prepro-new-detail" />
          </PmField>
          <PmField v-if="prepro.can.setCost" :label="t('prepro.cost')">
            <PmInput v-model="forms[list].cost" inputmode="decimal" data-test="prepro-new-cost" />
          </PmField>
          <PmButton type="submit" size="sm" :icon="Plus" data-test="prepro-add">{{
            t('prepro.add')
          }}</PmButton>
        </form>
      </div>
      <ProjectDocuments :project="project" section="prepro" :heading="t('prepro.folders')" />
    </template>
  </section>
</template>

<style src="./depth.css"></style>
<style scoped>
.prepro__cost {
  width: var(--currency-w);
}
</style>
