<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import { Trash2 } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import {
  v1ProjectsCommentsDestroy,
  v1ProjectsCommentsIndex,
  v1ProjectsCommentsStore,
  type CommentResource,
  type ProjectDetailResource,
} from '@/api/generated/prodmee'
import {
  PmAvatar,
  PmButton,
  PmField,
  PmTextarea,
  useConfirm,
  useToast,
} from '@/shared/design-system'
import { useFieldErrors } from '@/shared/forms/useFieldErrors'
import { fullDate } from '@/shared/time'
import { onTabRefresh } from './tabRefresh'

/*
 * Internal comments (prototype commentsBlock, 2679-2727): "Only visible to your team — never
 * shown on the shared client link", newest first, 20 at a time. Post for those who may change the
 * project; delete for the author, owners and admins (the server decides, `canDelete`), confirmed.
 * A comment whose author is gone shows "Deleted user" (P8 = A). No edit (P9 = A).
 */
const props = defineProps<{ project: ProjectDetailResource }>()
const { t, locale } = useI18n()
const toast = useToast()
const confirm = useConfirm()
const fields = useFieldErrors()
const comments = ref<CommentResource[]>([])
const cursor = ref<string | null>(null)
const body = ref('')
const posting = ref(false)

async function load(more = false): Promise<void> {
  const response = await v1ProjectsCommentsIndex(
    props.project.id,
    more && cursor.value ? { cursor: cursor.value } : {},
  )
  if (response.status !== 200) return
  comments.value = more ? [...comments.value, ...response.data.data] : response.data.data
  cursor.value = response.data.meta.nextCursor
}
onMounted(() => load())
watch(
  () => props.project.id,
  () => load(),
)
// CH-001 part 5 (C1): loaded again each time its tab is opened again.
onTabRefresh(() => load())

async function post(): Promise<void> {
  posting.value = true
  fields.clear()
  const response = await v1ProjectsCommentsStore(props.project.id, { body: body.value })
  posting.value = false
  if (response.status === 201) {
    comments.value = [response.data.data, ...comments.value]
    body.value = ''
    return
  }
  fields.set(response.data)
  if (!fields.has()) toast.show(t('errors.generic'), 'error')
}

async function remove(comment: CommentResource): Promise<void> {
  const ok = await confirm({
    title: t('slate.comments.deleteTitle'),
    message: t('slate.comments.deleteConfirm'),
    confirmLabel: t('slate.comments.delete'),
    danger: true,
  })
  if (!ok) return
  const response = await v1ProjectsCommentsDestroy(props.project.id, comment.id)
  if (response.status === 204) comments.value = comments.value.filter((c) => c.id !== comment.id)
  else toast.show(t('errors.generic'), 'error')
}

const authorName = (c: CommentResource) =>
  c.author?.name ?? c.authorName ?? t('slate.comments.deletedUser')
</script>

<template>
  <section class="comments" data-test="comments">
    <h2 class="comments__title">{{ t('slate.comments.title') }}</h2>
    <p class="comments__hint">{{ t('slate.comments.hint') }}</p>
    <ul v-if="comments.length" class="comments__list">
      <li v-for="c in comments" :key="c.id" class="comments__item" :data-test="`comment-${c.id}`">
        <PmAvatar :name="authorName(c)" :src="c.author?.photo?.sm" size="md" />
        <div class="comments__body">
          <p class="comments__meta">
            <strong>{{ authorName(c) }}</strong>
            <time class="mono" :datetime="c.createdAt">{{ fullDate(c.createdAt, locale) }}</time>
          </p>
          <p class="comments__text">{{ c.body }}</p>
        </div>
        <PmButton
          v-if="c.canDelete"
          size="sm"
          variant="ghost"
          :icon="Trash2"
          icon-only
          :label="t('slate.comments.delete')"
          data-test="comment-delete"
          @click="remove(c)"
        />
      </li>
    </ul>
    <p v-else class="comments__empty">{{ t('slate.comments.empty') }}</p>
    <PmButton v-if="cursor" size="sm" data-test="comments-more" @click="load(true)">{{
      t('slate.comments.loadMore')
    }}</PmButton>
    <form
      v-if="project.can.comment"
      class="comments__form"
      data-test="comment-form"
      @submit.prevent="post"
    >
      <PmField :label="t('slate.comments.label')" :error="fields.error('body')">
        <PmTextarea
          v-model="body"
          :rows="3"
          :placeholder="t('slate.comments.placeholder')"
          data-test="comment-body"
        />
      </PmField>
      <PmButton
        type="submit"
        variant="primary"
        :loading="posting"
        :disabled="body.trim() === ''"
        data-test="comment-post"
        >{{ t('slate.comments.post') }}</PmButton
      >
    </form>
  </section>
</template>

<style scoped>
.comments {
  display: grid;
  gap: var(--sp-4);
  padding: var(--sp-6);
  border: var(--hairline) solid var(--border);
  border-radius: var(--r-lg);
  background: var(--surface);
}
/* CH-001 Pedram's look F2: the H4 title (15/20, 600), as "Details" and "The concept". */
.comments__title {
  margin: 0;
  color: var(--text);
  font-size: var(--fs-lg);
  font-weight: var(--fw-semibold);
}
.comments__hint,
.comments__empty {
  margin: 0;
  color: var(--text3);
  font-size: var(--fs-sm);
}
.comments__list {
  display: grid;
  gap: var(--sp-5);
  margin: 0;
  padding: 0;
  list-style: none;
}
.comments__item {
  display: flex;
  align-items: flex-start;
  gap: var(--sp-4);
}
.comments__body {
  flex: 1;
  min-width: 0;
}
.comments__meta {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: var(--sp-3);
  margin: 0;
  font-size: var(--fs-md);
}
.comments__meta time {
  color: var(--text3);
  font-size: var(--fs-2xs);
}
.comments__text {
  margin: var(--sp-1) 0 0;
  color: var(--text);
  font-size: var(--fs-md);
  line-height: var(--lh-body);
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
.comments__form {
  display: grid;
  gap: var(--sp-3);
  justify-items: end;
}
.comments__form > :first-child {
  justify-self: stretch;
}
</style>
