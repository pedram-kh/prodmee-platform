<script setup lang="ts">
import { ArrowDown, ArrowUp } from '@lucide/vue'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import {
  v1AdminContentListsIndex,
  v1AdminContentListsOrder,
  v1AdminContentListsStore,
  v1AdminContentListsUpdate,
  type ContentListsResource,
} from '@/api/generated/prodmee'
import { errorCode } from '@/api/errors'
import {
  PmBadge,
  PmButton,
  PmCard,
  PmDialog,
  PmField,
  PmIcon,
  PmInput,
  PmNotice,
  PmTable,
  useToast,
} from '@/shared/design-system'
import {
  useContentListsStore,
  type ListItem,
  type ListKind,
} from '@/doors/content/contentListsStore'
import AdminGate from './AdminGate.vue'
import { useAdminReady, useAdminStore } from './adminStore'

/*
 * P4 run 3 (V4, Pedram 2026-12-07): the formats and genres writers choose from. The built-ins stay;
 * the admin adds, renames (English and Spanish), reorders and hides. Nothing is deleted: a hidden
 * option stays on the stories that use it and is not offered for a new choice. Every change needs
 * a fresh second-factor code and is written to the platform activity. A company's own project
 * lists (C7) are not here.
 */
const admin = useAdminStore()
const lists = useContentListsStore()
const { t, locale } = useI18n()
const toast = useToast()

const data = ref<ContentListsResource | null>(null)
const refusal = ref<string | null>(null)
const busy = ref(false)

// The add and rename dialog.
const dialogOpen = ref(false)
const editing = ref<{ kind: ListKind; item: ListItem | null }>({ kind: 'format', item: null })
const nameEn = ref('')
const nameEs = ref('')
const dialogRefusal = ref<string | null>(null)
const NAME_MAX = 60

const KINDS: ListKind[] = ['format', 'genre']
const items = (kind: ListKind): ListItem[] =>
  (kind === 'format' ? data.value?.formats : data.value?.genres) ?? []

function take(next: ContentListsResource): void {
  data.value = next
  lists.apply(next)
}

async function load(): Promise<void> {
  const response = await admin.read(() => v1AdminContentListsIndex())
  if (response.status === 200) take(response.data.data)
}
// TD-052: load when the console is open on this device, never before the code.
useAdminReady(() => load())

/** The API's first field message, or a code's sentence. */
function failure(responseData: unknown): string {
  const fields = (responseData as { error?: { fields?: Record<string, string[]> } } | null)?.error
    ?.fields
  const first = fields ? Object.values(fields)[0]?.[0] : undefined
  if (first) return first
  const code = errorCode(responseData)
  return code === 'not_found' ? t('admin.contentLists.gone') : t('errors.generic')
}

function shown(item: ListItem): string {
  return locale.value === 'es' ? item.nameEs : item.nameEn
}

function openAdd(kind: ListKind): void {
  editing.value = { kind, item: null }
  nameEn.value = ''
  nameEs.value = ''
  dialogRefusal.value = null
  dialogOpen.value = true
}

function openRename(kind: ListKind, item: ListItem): void {
  editing.value = { kind, item }
  nameEn.value = item.nameEn
  nameEs.value = item.nameEs
  dialogRefusal.value = null
  dialogOpen.value = true
}

const namesOk = computed(() => {
  const en = nameEn.value.trim().length
  const es = nameEs.value.trim().length
  return en >= 1 && en <= NAME_MAX && es >= 1 && es <= NAME_MAX
})

async function save(): Promise<void> {
  if (!namesOk.value || busy.value) return
  const { kind, item } = editing.value
  const en = nameEn.value.trim()
  const es = nameEs.value.trim()
  busy.value = true
  const response = item
    ? await admin.act(() => v1AdminContentListsUpdate(kind, item.code, { nameEn: en, nameEs: es }))
    : await admin.act(() => v1AdminContentListsStore({ kind, nameEn: en, nameEs: es }))
  busy.value = false
  if (response.status === 200 || response.status === 201) {
    take(response.data.data)
    dialogOpen.value = false
    toast.show(
      t(item ? 'admin.contentLists.renamed' : 'admin.contentLists.addedDone', { name: en }),
      'ok',
    )
    return
  }
  dialogRefusal.value = failure(response.data)
}

async function setHidden(kind: ListKind, item: ListItem, hidden: boolean): Promise<void> {
  refusal.value = null
  busy.value = true
  const response = await admin.act(() => v1AdminContentListsUpdate(kind, item.code, { hidden }))
  busy.value = false
  if (response.status === 200) {
    take(response.data.data)
    toast.show(
      t(hidden ? 'admin.contentLists.hiddenDone' : 'admin.contentLists.shownDone', {
        name: shown(item),
      }),
      'ok',
    )
    return
  }
  refusal.value = failure(response.data)
}

async function move(kind: ListKind, index: number, by: -1 | 1): Promise<void> {
  const codes = items(kind).map((i) => i.code)
  const to = index + by
  if (to < 0 || to >= codes.length) return
  ;[codes[index], codes[to]] = [codes[to] as string, codes[index] as string]
  refusal.value = null
  busy.value = true
  const response = await admin.act(() => v1AdminContentListsOrder(kind, { codes }))
  busy.value = false
  if (response.status === 200) {
    take(response.data.data)
    return
  }
  refusal.value = failure(response.data)
}
</script>

<template>
  <AdminGate :title="t('admin.contentLists.title')">
    <p class="admin-lists__intro">{{ t('admin.contentLists.intro') }}</p>
    <PmNotice v-if="refusal" tone="error" data-test="admin-lists-refusal">{{ refusal }}</PmNotice>
    <PmCard v-for="kind in KINDS" :key="kind" :data-test="`admin-list-${kind}`">
      <div class="admin-lists__head">
        <h2 class="admin-lists__title">{{ t(`admin.contentLists.${kind}s`) }}</h2>
        <PmButton size="sm" :data-test="`admin-list-add-${kind}`" @click="openAdd(kind)">{{
          t('admin.contentLists.add')
        }}</PmButton>
      </div>
      <PmTable
        :columns="[
          { key: 'nameEn', label: t('admin.contentLists.nameEn') },
          { key: 'nameEs', label: t('admin.contentLists.nameEs') },
          { key: 'state', label: t('admin.status') },
          { key: 'actions', label: t('admin.contentLists.actions') },
        ]"
        :rows="
          items(kind).map((item, index) => ({
            id: item.code,
            nameEn: item.nameEn,
            nameEs: item.nameEs,
            index,
            item,
          }))
        "
        :row-key="(r) => String(r.id)"
        :row-test="(r) => `admin-list-row-${kind}-${r.id}`"
        :caption="t(`admin.contentLists.${kind}s`)"
        :empty="t('admin.contentLists.empty')"
      >
        <template #cell-state="{ row }">
          <span class="admin-lists__state">
            <PmBadge
              v-if="(row.item as ListItem).hidden"
              tone="warning"
              data-test="admin-list-hidden"
              >{{ t('admin.contentLists.hidden') }}</PmBadge
            >
            <PmBadge v-else tone="success">{{ t('admin.contentLists.visible') }}</PmBadge>
            <PmBadge v-if="(row.item as ListItem).inUse">{{
              t('admin.contentLists.inUse')
            }}</PmBadge>
            <PmBadge v-if="!(row.item as ListItem).builtin">{{
              t('admin.contentLists.added')
            }}</PmBadge>
          </span>
        </template>
        <template #cell-actions="{ row }">
          <span class="admin-lists__actions">
            <PmButton
              size="sm"
              variant="ghost"
              :disabled="busy || Number(row.index) === 0"
              :aria-label="t('admin.contentLists.moveUp', { name: shown(row.item as ListItem) })"
              data-test="admin-list-up"
              @click="move(kind, Number(row.index), -1)"
              ><PmIcon :icon="ArrowUp" size="sm"
            /></PmButton>
            <PmButton
              size="sm"
              variant="ghost"
              :disabled="busy || Number(row.index) === items(kind).length - 1"
              :aria-label="t('admin.contentLists.moveDown', { name: shown(row.item as ListItem) })"
              data-test="admin-list-down"
              @click="move(kind, Number(row.index), 1)"
              ><PmIcon :icon="ArrowDown" size="sm"
            /></PmButton>
            <PmButton
              size="sm"
              :disabled="busy"
              data-test="admin-list-rename"
              @click="openRename(kind, row.item as ListItem)"
              >{{ t('admin.contentLists.rename') }}</PmButton
            >
            <PmButton
              v-if="(row.item as ListItem).hidden"
              size="sm"
              :disabled="busy"
              data-test="admin-list-show"
              @click="setHidden(kind, row.item as ListItem, false)"
              >{{ t('admin.contentLists.show') }}</PmButton
            >
            <PmButton
              v-else
              size="sm"
              :disabled="busy"
              data-test="admin-list-hide"
              @click="setHidden(kind, row.item as ListItem, true)"
              >{{ t('admin.contentLists.hide') }}</PmButton
            >
          </span>
        </template>
      </PmTable>
    </PmCard>
    <PmDialog
      v-model:open="dialogOpen"
      :title="
        editing.item
          ? t('admin.contentLists.renameTitle', { name: shown(editing.item) })
          : t(`admin.contentLists.addTitle.${editing.kind}`)
      "
      :description="t('admin.contentLists.namesHint')"
      initial-focus="input"
    >
      <form id="admin-list-form" class="admin-lists__form" novalidate @submit.prevent="save">
        <PmField :label="t('admin.contentLists.nameEn')" required>
          <PmInput v-model="nameEn" :maxlength="NAME_MAX" data-test="admin-list-name-en" />
        </PmField>
        <PmField :label="t('admin.contentLists.nameEs')" required>
          <PmInput v-model="nameEs" :maxlength="NAME_MAX" data-test="admin-list-name-es" />
        </PmField>
        <PmNotice v-if="dialogRefusal" tone="error" role="alert" data-test="admin-list-refusal">{{
          dialogRefusal
        }}</PmNotice>
      </form>
      <template #footer>
        <PmButton variant="ghost" @click="dialogOpen = false">{{ t('ui.cancel') }}</PmButton>
        <PmButton
          type="submit"
          form="admin-list-form"
          variant="primary"
          :loading="busy"
          :disabled="!namesOk"
          data-test="admin-list-save"
          >{{ editing.item ? t('admin.contentLists.save') : t('admin.contentLists.add') }}</PmButton
        >
      </template>
    </PmDialog>
  </AdminGate>
</template>

<style scoped>
.admin-lists__intro {
  margin: 0;
  color: var(--text2);
  max-width: 70ch;
}
.admin-lists__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--sp-3);
  margin-bottom: var(--sp-3);
}
.admin-lists__title {
  margin: 0;
  font-size: var(--fs-lg);
}
.admin-lists__state,
.admin-lists__actions {
  display: flex;
  flex-wrap: wrap;
  gap: var(--sp-2);
  align-items: center;
}
.admin-lists__form {
  display: grid;
  gap: var(--sp-4);
}
</style>
