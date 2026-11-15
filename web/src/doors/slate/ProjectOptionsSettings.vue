<script setup lang="ts">
import { onMounted, reactive, ref, watch } from 'vue'
import { Eye, EyeOff, Pencil, Trash2 } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import {
  v1SlateOptionsDestroy,
  v1SlateOptionsStore,
  v1SlateOptionsUpdate,
} from '@/api/generated/prodmee'
import { useCompanyStore } from '@/shared/company/companyStore'
import {
  PmBadge,
  PmButton,
  PmCard,
  PmField,
  PmInput,
  useConfirm,
  useToast,
} from '@/shared/design-system'
import { fieldErrorsOf } from '@/shared/forms/useFieldErrors'
import { useSlateStore, type ProjectOption } from './slateStore'

/*
 * Settings → project formats and genres (P2-01, C7; not in the prototype, whose lists are fixed):
 * owners and admins see the built-in items (read-only, in the current language) and add, rename,
 * hide or show their company's own. Delete is offered only when no project uses the item; in use,
 * hide it (existing projects keep it). Names are shown as typed in every language.
 */
const { t } = useI18n()
const toast = useToast()
const confirm = useConfirm()
const company = useCompanyStore()
const slate = useSlateStore()

type Kind = 'formats' | 'genres'
const kinds: Kind[] = ['formats', 'genres']
const adding = reactive<Record<Kind, string>>({ formats: '', genres: '' })
const addError = reactive<Record<Kind, string | undefined>>({
  formats: undefined,
  genres: undefined,
})
const renaming = ref<string | null>(null)
const renameTo = ref('')
const renameError = ref<string | undefined>(undefined)

onMounted(() => slate.load())
watch(
  () => company.activeId,
  () => slate.loadOptions(true),
)

const own = (kind: Kind): ProjectOption[] => (kind === 'formats' ? slate.formats : slate.genres)
const builtIn = (kind: Kind): string[] =>
  kind === 'formats' ? (slate.meta?.formats ?? []) : (slate.meta?.genres ?? [])
const single = (kind: Kind) => (kind === 'formats' ? 'format' : 'genre')

async function add(kind: Kind): Promise<void> {
  addError[kind] = undefined
  const response = await v1SlateOptionsStore(kind, { name: adding[kind].trim() })
  if (response.status === 201) {
    adding[kind] = ''
    await slate.loadOptions(true)
    toast.show(t('slate.options.added', { name: response.data.data.name }), 'ok')
    return
  }
  addError[kind] = fieldErrorsOf(response.data).name ?? t('errors.generic')
}

function startRename(option: ProjectOption): void {
  renaming.value = option.id
  renameTo.value = option.name
  renameError.value = undefined
}

async function rename(kind: Kind, option: ProjectOption): Promise<void> {
  const response = await v1SlateOptionsUpdate(kind, option.id, { name: renameTo.value.trim() })
  if (response.status === 200) {
    renaming.value = null
    await slate.loadOptions(true)
    return
  }
  renameError.value = fieldErrorsOf(response.data).name ?? t('errors.generic')
}

async function setHidden(kind: Kind, option: ProjectOption, hidden: boolean): Promise<void> {
  const response = await v1SlateOptionsUpdate(kind, option.id, { hidden })
  if (response.status === 200) await slate.loadOptions(true)
  else toast.show(t('errors.generic'), 'error')
}

async function remove(kind: Kind, option: ProjectOption): Promise<void> {
  const ok = await confirm({
    title: t('slate.options.deleteTitle'),
    message: t('slate.options.deleteConfirm', { name: option.name }),
    confirmLabel: t('slate.options.delete'),
    danger: true,
  })
  if (!ok) return
  const response = await v1SlateOptionsDestroy(kind, option.id)
  if (response.status === 204) await slate.loadOptions(true)
  else toast.show(t(response.status === 409 ? 'errors.optionInUse' : 'errors.generic'), 'error')
}
</script>

<template>
  <PmCard data-test="project-options">
    <template #header>
      <h2 class="opts__heading">{{ t('slate.options.title') }}</h2>
    </template>
    <p class="opts__intro">{{ t('slate.options.intro') }}</p>
    <div class="opts">
      <section v-for="kind in kinds" :key="kind" class="opts__kind" :data-test="`options-${kind}`">
        <h3 class="opts__title">{{ t(`slate.options.${kind}`) }}</h3>
        <p class="opts__sub mono">{{ t('slate.options.builtIn') }}</p>
        <ul class="opts__builtin">
          <li v-for="code in builtIn(kind)" :key="code">
            <PmBadge>{{ t(`slate.${single(kind)}.${code}`) }}</PmBadge>
          </li>
        </ul>
        <p class="opts__sub mono">{{ t('slate.options.yours') }}</p>
        <p v-if="own(kind).length === 0" class="opts__empty">{{ t('slate.options.empty') }}</p>
        <ul v-else class="opts__own">
          <li v-for="o in own(kind)" :key="o.id" class="opts__row" :data-test="`option-${o.id}`">
            <form v-if="renaming === o.id" class="opts__rename" @submit.prevent="rename(kind, o)">
              <PmField :label="t('slate.options.name')" :error="renameError">
                <PmInput v-model="renameTo" data-test="option-rename-input" />
              </PmField>
              <PmButton type="submit" size="sm" variant="primary" data-test="option-rename-save">{{
                t('slate.options.save')
              }}</PmButton>
              <PmButton size="sm" variant="ghost" @click="renaming = null">{{
                t('ui.cancel')
              }}</PmButton>
            </form>
            <template v-else>
              <span class="opts__name" data-test="option-name">{{ o.name }}</span>
              <PmBadge v-if="o.hidden" tone="warn">{{ t('slate.options.hidden') }}</PmBadge>
              <span class="opts__usage mono">{{
                t('slate.options.usedBy', { count: o.usage }, o.usage)
              }}</span>
              <PmButton
                size="sm"
                variant="ghost"
                :icon="Pencil"
                icon-only
                :label="t('slate.options.rename', { name: o.name })"
                data-test="option-rename"
                @click="startRename(o)"
              />
              <PmButton
                size="sm"
                variant="ghost"
                :icon="o.hidden ? Eye : EyeOff"
                icon-only
                :label="
                  o.hidden
                    ? t('slate.options.show', { name: o.name })
                    : t('slate.options.hide', { name: o.name })
                "
                :data-test="o.hidden ? 'option-show' : 'option-hide'"
                @click="setHidden(kind, o, !o.hidden)"
              />
              <PmButton
                v-if="o.usage === 0"
                size="sm"
                variant="ghost"
                :icon="Trash2"
                icon-only
                :label="t('slate.options.deleteNamed', { name: o.name })"
                data-test="option-delete"
                @click="remove(kind, o)"
              />
              <span v-else class="opts__note">{{ t('slate.options.hideInstead') }}</span>
            </template>
          </li>
        </ul>
        <form class="opts__add" @submit.prevent="add(kind)">
          <PmField :label="t(`slate.options.add_${kind}`)" :error="addError[kind]">
            <PmInput v-model="adding[kind]" :data-test="`option-add-${kind}`" />
          </PmField>
          <PmButton
            type="submit"
            :disabled="adding[kind].trim() === ''"
            :data-test="`option-add-${kind}-save`"
            >{{ t('slate.options.add') }}</PmButton
          >
        </form>
      </section>
    </div>
  </PmCard>
</template>

<style scoped>
.opts__heading {
  margin: 0;
  color: var(--text3);
  font-family: var(--font-mono);
  font-size: var(--fs-label);
  font-weight: var(--fw-bold);
  letter-spacing: var(--ls-wide);
  text-transform: uppercase;
}
.opts__intro {
  margin: 0 0 var(--sp-5);
  color: var(--text2);
  font-size: var(--fs-sm);
}
.opts {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--sp-7);
}
.opts__kind {
  display: grid;
  align-content: start;
  gap: var(--sp-3);
}
.opts__title {
  margin: 0;
  font-size: var(--fs-lg);
}
.opts__sub {
  margin: var(--sp-3) 0 0;
  color: var(--text3);
  font-size: var(--fs-label);
  letter-spacing: var(--ls-wide);
  text-transform: uppercase;
}
.opts__builtin {
  display: flex;
  flex-wrap: wrap;
  gap: var(--sp-2);
  margin: 0;
  padding: 0;
  list-style: none;
}
.opts__own {
  display: grid;
  gap: var(--sp-2);
  margin: 0;
  padding: 0;
  list-style: none;
}
.opts__row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--sp-3);
  padding: var(--sp-3) var(--sp-4);
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r-md);
}
.opts__name {
  flex: 1;
  color: var(--text);
  font-weight: var(--fw-semibold);
}
.opts__usage,
.opts__note,
.opts__empty {
  color: var(--text3);
  font-size: var(--fs-xs);
}
.opts__empty {
  margin: 0;
}
.opts__rename,
.opts__add {
  display: flex;
  flex: 1;
  flex-wrap: wrap;
  align-items: end;
  gap: var(--sp-3);
}
.opts__rename > :first-child,
.opts__add > :first-child {
  flex: 1;
}
@media (max-width: 760px) {
  .opts {
    grid-template-columns: 1fr;
  }
}
</style>
