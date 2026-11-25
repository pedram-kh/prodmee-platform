<script setup lang="ts">
import { reactive, ref } from 'vue'
import { Link2, X } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import {
  v1ProjectsLinksDestroy,
  v1ProjectsLinksStore,
  type ProjectDetailResource,
} from '@/api/generated/prodmee'
import { PmButton, PmField, PmIcon, PmInput, useToast } from '@/shared/design-system'
import { useFieldErrors } from '@/shared/forms/useFieldErrors'

/*
 * Links (prototype linksBlock, addLink and removeLink, 2299-2342): label (or the address) and the
 * host; open in a new tab without a referrer. Add (label optional; `https://` added by the server
 * when missing) and remove for those who may change the project.
 */
const props = defineProps<{ project: ProjectDetailResource }>()
const emit = defineEmits<{ changed: [project: ProjectDetailResource] }>()
const { t } = useI18n()
const toast = useToast()
const fields = useFieldErrors()
const form = reactive({ label: '', url: '' })
const saving = ref(false)

function host(url: string): string {
  try {
    return new URL(url).host
  } catch {
    return url
  }
}

async function add(): Promise<void> {
  saving.value = true
  fields.clear()
  const response = await v1ProjectsLinksStore(props.project.id, {
    label: form.label.trim() || null,
    url: form.url.trim(),
  })
  saving.value = false
  if (response.status === 200) {
    Object.assign(form, { label: '', url: '' })
    emit('changed', response.data.data)
    return
  }
  fields.set(response.data)
  if (!fields.has()) toast.show(t('errors.generic'), 'error')
}

async function remove(id: string): Promise<void> {
  const response = await v1ProjectsLinksDestroy(props.project.id, id)
  if (response.status === 200) emit('changed', response.data.data)
  else toast.show(t('errors.generic'), 'error')
}
</script>

<template>
  <section class="links" data-test="links">
    <h2 class="links__title">
      {{ t('slate.links.title') }}
      <span class="links__count" data-test="links-count">{{ project.links.length }}</span>
    </h2>
    <ul v-if="project.links.length" class="links__list">
      <li
        v-for="link in project.links"
        :key="link.id"
        class="links__row"
        :data-test="`link-${link.id}`"
      >
        <PmIcon :icon="Link2" size="sm" />
        <a :href="link.url" target="_blank" rel="noopener noreferrer" class="links__a">
          <span class="links__label">{{ link.label ?? link.url }}</span>
          <span class="links__host mono">{{ host(link.url) }}</span>
        </a>
        <PmButton
          v-if="project.can.update"
          size="sm"
          variant="ghost"
          :icon="X"
          icon-only
          :label="t('slate.links.remove', { label: link.label ?? host(link.url) })"
          data-test="link-remove"
          @click="remove(link.id)"
        />
      </li>
    </ul>
    <p v-else class="links__empty">{{ t('slate.links.empty') }}</p>
    <form v-if="project.can.update" class="links__add" data-test="link-form" @submit.prevent="add">
      <PmField :label="t('slate.links.label')" :error="fields.error('label')">
        <PmInput
          v-model="form.label"
          :placeholder="t('slate.links.labelHint')"
          data-test="link-label"
        />
      </PmField>
      <PmField :label="t('slate.links.url')" :error="fields.error('url')" required>
        <PmInput v-model="form.url" inputmode="url" placeholder="https://…" data-test="link-url" />
      </PmField>
      <PmButton type="submit" :loading="saving" data-test="link-add">{{
        t('slate.links.add')
      }}</PmButton>
    </form>
  </section>
</template>

<style scoped>
.links {
  display: grid;
  gap: var(--sp-4);
  padding: var(--sp-6);
  border: var(--hairline) solid var(--border);
  border-radius: var(--r-lg);
  background: var(--surface);
}
/* CH-001 Pedram's look F2: the H4 title (15/20, 600), as "Details" and "The concept". */
.links__title {
  display: flex;
  align-items: baseline;
  gap: var(--sp-3);
  margin: 0;
  color: var(--text);
  font-size: var(--fs-lg);
  font-weight: var(--fw-semibold);
}
/* The count beside the title, as a caption. */
.links__count {
  color: var(--text3);
  font-size: var(--fs-xs);
  font-weight: var(--fw-regular);
  font-variant-numeric: tabular-nums;
}
.links__list {
  display: grid;
  gap: var(--sp-3);
  margin: 0;
  padding: 0;
  list-style: none;
}
.links__row {
  display: flex;
  align-items: center;
  gap: var(--sp-3);
  padding: var(--sp-4);
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r-md);
  background: var(--card);
  color: var(--text3);
}
.links__a {
  display: grid;
  flex: 1;
  min-width: 0;
  color: var(--text);
  text-decoration: none;
}
.links__label {
  overflow: hidden;
  font-weight: var(--fw-semibold);
  text-overflow: ellipsis;
  white-space: nowrap;
}
.links__host {
  color: var(--text3);
  font-size: var(--fs-2xs);
}
.links__empty {
  margin: 0;
  color: var(--text3);
  font-size: var(--fs-sm);
}
.links__add {
  display: grid;
  /* CH-001 part 5: in Overview's 360 panel the fields share a row and the button goes under them. */
  grid-template-columns: repeat(auto-fit, minmax(var(--depth-field-min), 1fr));
  align-items: end;
  gap: var(--sp-3);
}
@media (max-width: 760px) {
  .links__add {
    grid-template-columns: 1fr;
  }
}
</style>
