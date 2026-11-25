<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { Copy, Mail, Plus, X } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import {
  v1ProjectsDistributionAddresses,
  v1ProjectsDistributionDestroy,
  v1ProjectsDistributionIndex,
  v1ProjectsDistributionStore,
  type DistributionContactResource,
  type NotifyDraftResource,
  type ProjectDetailResource,
} from '@/api/generated/prodmee'
import {
  PmButton,
  PmField,
  PmInput,
  PmSelect,
  PmSkeleton,
  useToast,
  type SelectOption,
} from '@/shared/design-system'
import { useFieldErrors } from '@/shared/forms/useFieldErrors'
import { onTabRefresh } from './tabRefresh'

/*
 * The distribution list and "Notify cast and crew" (P2-05 B-S7; prototype 3773–3796, QB6 = C,
 * DB-5 = A, DB-7 = A, DB-8 = A). The owner company's people on the project only. Notify opens a draft
 * in the person's own mail program with the group in BCC: Prodmee sends nothing. The draft names the
 * project and never claims an attachment. More than 100 addresses: "Copy addresses" instead.
 */
type Group = 'cast' | 'crew' | 'other'
const GROUPS: Group[] = ['cast', 'crew', 'other']

const props = defineProps<{ project: ProjectDetailResource }>()
const { t } = useI18n()
const toast = useToast()
const fields = useFieldErrors()
const contacts = ref<DistributionContactResource[] | null>(null)
const form = reactive<{ name: string; email: string; group: Group }>({
  name: '',
  email: '',
  group: 'cast',
})
const notifyGroup = ref<Group | 'all'>('all')
const draft = ref<NotifyDraftResource | null>(null)

const groupOptions = computed<SelectOption[]>(() =>
  GROUPS.map((g) => ({ value: g, label: t(`distribution.groups.${g}`) })),
)
const notifyOptions = computed<SelectOption[]>(() => [
  { value: 'all', label: t('distribution.everyone') },
  ...groupOptions.value,
])
const of = (group: Group) => (contacts.value ?? []).filter((c) => c.group === group)

/** The draft's address: the group in BCC, a subject and a body that name the project. */
const mailto = computed(() => {
  if (!draft.value || draft.value.capped || draft.value.addresses.length === 0) return null
  const subject = encodeURIComponent(t('distribution.subject', { title: props.project.title }))
  const body = encodeURIComponent(t('distribution.body', { title: props.project.title }))
  return `mailto:?bcc=${draft.value.addresses.map(encodeURIComponent).join(',')}&subject=${subject}&body=${body}`
})

async function load(): Promise<void> {
  const response = await v1ProjectsDistributionIndex(props.project.id)
  if (response.status === 200) contacts.value = response.data.data
}
onMounted(load)
// CH-001 part 5 (C1): loaded again each time its tab is opened again.
onTabRefresh(load)

async function add(): Promise<void> {
  if (!form.name.trim()) return
  fields.clear()
  const response = await v1ProjectsDistributionStore(props.project.id, {
    name: form.name,
    email: form.email.trim() || null,
    group: form.group,
  })
  if (response.status === 201) {
    Object.assign(form, { name: '', email: '' })
    await load()
    return
  }
  fields.set(response.data)
  if (!fields.has()) toast.show(t('errors.generic'), 'error')
}

async function remove(contact: DistributionContactResource): Promise<void> {
  const response = await v1ProjectsDistributionDestroy(props.project.id, contact.id)
  if (response.status === 204) await load()
  else toast.show(t('errors.generic'), 'error')
}

async function prepare(): Promise<void> {
  const response = await v1ProjectsDistributionAddresses(props.project.id, {
    group: notifyGroup.value,
  })
  if (response.status === 200) draft.value = response.data.data
  else toast.show(t('errors.generic'), 'error')
}

async function copy(): Promise<void> {
  if (!draft.value) return
  try {
    await navigator.clipboard.writeText(draft.value.addresses.join(', '))
    toast.show(t('distribution.copied', { count: draft.value.addresses.length }), 'ok')
  } catch {
    toast.show(t('errors.generic'), 'error')
  }
}
</script>

<template>
  <section class="depth" data-test="distribution">
    <div class="depth__head">
      <h2 class="depth__title mono">{{ t('distribution.title') }}</h2>
      <span v-if="contacts" class="depth__figure mono">{{
        t('distribution.count', { count: contacts.length }, contacts.length)
      }}</span>
    </div>
    <p class="depth__hint">{{ t('distribution.hint') }}</p>
    <PmSkeleton v-if="!contacts" :lines="2" />
    <template v-else>
      <div
        v-for="group in GROUPS"
        :key="group"
        class="depth__group"
        :data-test="`distribution-${group}`"
      >
        <h3 class="depth__subtitle">
          {{ t(`distribution.groups.${group}`) }} · {{ of(group).length }}
        </h3>
        <ul v-if="of(group).length" class="depth__list">
          <li
            v-for="c in of(group)"
            :key="c.id"
            class="depth__row"
            data-test="distribution-contact"
          >
            <div class="depth__grow">
              <span class="depth__name">{{ c.name }}</span>
              <span class="depth__meta">{{ c.email ?? t('distribution.noEmail') }}</span>
            </div>
            <PmButton
              size="sm"
              variant="ghost"
              :icon="X"
              icon-only
              :label="t('distribution.remove', { name: c.name })"
              data-test="distribution-remove"
              @click="remove(c)"
            />
          </li>
        </ul>
        <p v-else class="depth__empty">{{ t('distribution.empty') }}</p>
      </div>
      <form class="depth__add" data-test="distribution-form" @submit.prevent="add">
        <PmField :label="t('distribution.name')" :error="fields.error('name')">
          <PmInput v-model="form.name" data-test="distribution-new-name" />
        </PmField>
        <PmField :label="t('distribution.email')" :error="fields.error('email')">
          <PmInput v-model="form.email" type="email" data-test="distribution-new-email" />
        </PmField>
        <PmField :label="t('distribution.group')">
          <PmSelect
            v-model="form.group"
            :options="groupOptions"
            data-test="distribution-new-group"
          />
        </PmField>
        <PmButton type="submit" size="sm" :icon="Plus" data-test="distribution-add">{{
          t('distribution.add')
        }}</PmButton>
      </form>

      <div class="depth__group notify" data-test="notify">
        <h3 class="depth__subtitle">{{ t('distribution.notify') }}</h3>
        <div class="depth__add">
          <PmField :label="t('distribution.who')">
            <PmSelect
              v-model="notifyGroup"
              :options="notifyOptions"
              data-test="notify-group"
              @update:model-value="draft = null"
            />
          </PmField>
          <PmButton :icon="Mail" data-test="notify-prepare" @click="prepare">{{
            t('distribution.prepare')
          }}</PmButton>
        </div>
        <template v-if="draft">
          <p v-if="draft.addresses.length === 0" class="depth__empty" data-test="notify-none">
            {{ t('distribution.noAddresses') }}
          </p>
          <p v-else-if="draft.capped" class="depth__hint" data-test="notify-capped">
            {{ t('distribution.capped', { total: draft.total, count: draft.addresses.length }) }}
          </p>
          <div v-if="draft.addresses.length" class="depth__actions">
            <a v-if="mailto" class="notify__open" :href="mailto" data-test="notify-open">{{
              t('distribution.open', { count: draft.addresses.length }, draft.addresses.length)
            }}</a>
            <PmButton variant="ghost" :icon="Copy" data-test="notify-copy" @click="copy">{{
              t('distribution.copy')
            }}</PmButton>
          </div>
          <p class="depth__meta">{{ t('distribution.nothingSent') }}</p>
        </template>
      </div>
    </template>
  </section>
</template>

<style src="./depth.css"></style>
<style scoped>
.notify__open {
  display: inline-flex;
  align-items: center;
  padding: var(--sp-2) var(--sp-5);
  border-radius: var(--r-md);
  background: var(--red);
  color: var(--on-red);
  font-weight: var(--fw-semibold);
  text-decoration: none;
}
</style>
