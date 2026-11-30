<script setup lang="ts">
import type { StatusKey } from '@/shared/design-system'
import { computed, onMounted, reactive, ref } from 'vue'
import { Building2, X } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import {
  v1ProjectsPartnersDestroy,
  v1ProjectsPartnersIndex,
  v1ProjectsPartnersStore,
  v1ProjectsPartnersUpdate,
  type PartnershipResource,
  type ProjectDetailResource,
} from '@/api/generated/prodmee'
import {
  PmBadge,
  PmButton,
  PmCheckbox,
  PmField,
  PmIcon,
  PmInput,
  PmNotice,
  PmSelect,
  useConfirm,
  useToast,
  type SelectOption,
} from '@/shared/design-system'
import { useFieldErrors } from '@/shared/forms/useFieldErrors'
import { onTabRefresh } from './tabRefresh'

/*
 * The companies co-producing a project, for its owner company's owners and admins (prototype
 * "Co-producing companies", 2569; P2-02 half 2, D7, D8). Differs from the prototype: a company is
 * invited by the code its owners give out (no list of companies to tick), its owners accept first,
 * and the owner grants read or edit. A pending or declined invitation shows no company name (P6).
 */
const props = defineProps<{ project: ProjectDetailResource }>()
const emit = defineEmits<{ changed: [] }>()
const { t } = useI18n()
const toast = useToast()
const confirm = useConfirm()
const fields = useFieldErrors()

const partners = ref<PartnershipResource[]>([])
const state = ref<'loading' | 'ready' | 'error'>('loading')
const form = reactive({ code: '', access: 'read', setCoproduction: true })
// CH-009 F11e: inviting a partner to a Proprietary project offers to make it a Co-production
// (ticked by default); the type never changes silently, and removing a partner never changes it.
const offerCoproduction = computed(() => props.project.productionType === 'proprietary')
const saving = ref(false)
const accesses = computed<SelectOption[]>(() => [
  { value: 'read', label: t('partners.access.read') },
  { value: 'edit', label: t('partners.access.edit') },
])
const open = (p: PartnershipResource) => p.status === 'invited' || p.status === 'active'
const shown = computed(() =>
  partners.value.filter((p) => open(p) || p.status === 'declined' || p.partner !== null),
)

function label(p: PartnershipResource): string {
  if (p.partner) return p.partner.name
  return p.status === 'declined' ? t('partners.declinedName') : t('partners.pendingName')
}

async function load(): Promise<void> {
  const response = await v1ProjectsPartnersIndex(props.project.id)
  if (response.status === 200) {
    partners.value = response.data.data
    state.value = 'ready'
  } else state.value = 'error'
}
onMounted(load)
// CH-001 part 5 (C1): loaded again each time its tab is opened again.
onTabRefresh(load)

async function invite(): Promise<void> {
  saving.value = true
  fields.clear()
  const response = await v1ProjectsPartnersStore(props.project.id, {
    code: form.code.trim(),
    access: form.access as 'read' | 'edit',
    ...(offerCoproduction.value ? { setCoproduction: form.setCoproduction } : {}),
  })
  saving.value = false
  if (response.status === 201) {
    partners.value = response.data.data
    form.code = ''
    toast.show(t('partners.invited'), 'ok')
    emit('changed')
    return
  }
  const code = (response.data as { error?: { code?: string } } | undefined)?.error?.code
  if (code === 'code_not_recognised') fields.errors.value = { code: t('partners.notRecognised') }
  else if (code === 'partner_already_on') fields.errors.value = { code: t('partners.alreadyOn') }
  else if (code === 'rate_limited') fields.errors.value = { code: t('partners.tooMany') }
  else {
    fields.set(response.data)
    if (!fields.has()) toast.show(t('errors.generic'), 'error')
  }
}

async function changeAccess(p: PartnershipResource, access: string): Promise<void> {
  const response = await v1ProjectsPartnersUpdate(props.project.id, p.id, {
    access: access as 'read' | 'edit',
  })
  if (response.status === 200) partners.value = response.data.data
  else toast.show(t('errors.generic'), 'error')
}

async function remove(p: PartnershipResource): Promise<void> {
  const ok = await confirm({
    title: p.status === 'invited' ? t('partners.withdrawTitle') : t('partners.removeTitle'),
    message:
      p.status === 'invited'
        ? t('partners.withdrawConfirm')
        : t('partners.removeConfirm', { name: label(p), title: props.project.title }),
    confirmLabel: p.status === 'invited' ? t('partners.withdraw') : t('partners.remove'),
    danger: true,
  })
  if (!ok) return
  const response = await v1ProjectsPartnersDestroy(props.project.id, p.id)
  if (response.status === 200) {
    partners.value = response.data.data
    emit('changed')
  } else toast.show(t('errors.generic'), 'error')
}
</script>

<template>
  <section class="partners" data-test="project-partners">
    <h2 class="partners__title">{{ t('partners.title') }}</h2>
    <p class="partners__text">{{ t('partners.text') }}</p>
    <PmNotice v-if="state === 'error'" tone="error">{{ t('partners.loadFailed') }}</PmNotice>
    <ul v-if="shown.length" class="partners__list">
      <li v-for="p in shown" :key="p.id" class="partners__row" :data-test="`partnership-${p.id}`">
        <PmIcon :icon="Building2" size="sm" />
        <span class="partners__name">{{ label(p) }}</span>
        <PmBadge :status="`partnership.${p.status}` as StatusKey" data-test="partnership-status" />
        <label v-if="open(p)" class="partners__access">
          <span class="visually-hidden">{{ t('partners.accessFor', { name: label(p) }) }}</span>
          <PmSelect
            size="sm"
            :model-value="p.access"
            :options="accesses"
            data-test="partnership-access"
            @update:model-value="changeAccess(p, String($event))"
          />
        </label>
        <PmButton
          v-if="open(p)"
          size="sm"
          variant="ghost"
          :icon="X"
          icon-only
          :label="
            p.status === 'invited'
              ? t('partners.withdrawLabel')
              : t('partners.removeLabel', { name: label(p) })
          "
          data-test="partnership-remove"
          @click="remove(p)"
        />
      </li>
    </ul>
    <p v-else-if="state === 'ready'" class="partners__none">{{ t('partners.none') }}</p>
    <form
      v-if="!project.archivedAt"
      class="partners__add"
      data-test="partner-invite"
      @submit.prevent="invite"
    >
      <PmField :label="t('partners.code.label')" :error="fields.error('code')">
        <PmInput
          v-model="form.code"
          autocomplete="off"
          placeholder="XXXX-XXXX-XXXX"
          data-test="partner-invite-code"
        />
      </PmField>
      <PmField :label="t('partners.access.label')">
        <PmSelect v-model="form.access" :options="accesses" data-test="partner-invite-access" />
      </PmField>
      <PmCheckbox
        v-if="offerCoproduction"
        v-model="form.setCoproduction"
        class="partners__also"
        :label="t('slate.partners.setCoproduction')"
        data-test="partner-invite-set-coproduction"
      />
      <PmButton
        type="submit"
        :loading="saving"
        :disabled="!form.code.trim()"
        data-test="partner-invite-submit"
        >{{ t('partners.invite') }}</PmButton
      >
    </form>
  </section>
</template>

<style scoped>
.partners__also {
  flex-basis: 100%;
}
.partners {
  display: grid;
  gap: var(--sp-4);
  padding: var(--sp-6);
  border: var(--hairline) solid var(--border);
  border-radius: var(--r-lg);
  background: var(--surface);
}
/* CH-001 Pedram's look F2: the H4 title (15/20, 600), as "Details" and "The concept". */
.partners__title {
  margin: 0;
  color: var(--text);
  font-size: var(--fs-lg);
  font-weight: var(--fw-semibold);
}
.partners__text,
.partners__none {
  margin: 0;
  color: var(--text3);
  font-size: var(--fs-md);
}
.partners__list {
  display: grid;
  gap: var(--sp-2);
  margin: 0;
  padding: 0;
  list-style: none;
}
.partners__row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--sp-3);
  min-width: 0;
  color: var(--text3);
}
.partners__name {
  flex: 1 1 auto;
  min-width: 0;
  overflow: hidden;
  color: var(--text);
  font-size: var(--fs-md);
  text-overflow: ellipsis;
  white-space: nowrap;
}
.partners__add {
  display: flex;
  flex-wrap: wrap;
  align-items: end;
  gap: var(--sp-3);
}
.partners__add > :first-child {
  flex: 1 1 var(--search-min-w);
}
</style>
