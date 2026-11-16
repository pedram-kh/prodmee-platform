<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { Archive, ChevronLeft, FileQuestion, Pencil, RotateCcw } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import {
  v1ProjectsArchive,
  v1ProjectsRestore,
  v1ProjectsShow,
  type ProjectDetailResource,
} from '@/api/generated/prodmee'
import { useCompanyStore } from '@/shared/company/companyStore'
import {
  PmBadge,
  PmButton,
  PmEmptyState,
  PmNotice,
  PmPageHeader,
  PmSkeleton,
  useConfirm,
  useToast,
} from '@/shared/design-system'
import ProjectChecklist from './ProjectChecklist.vue'
import ProjectComments from './ProjectComments.vue'
import ProjectDocuments from './ProjectDocuments.vue'
import ProjectLinks from './ProjectLinks.vue'
import ProjectPartners from './ProjectPartners.vue'
import ProjectPeople from './ProjectPeople.vue'
import SharedProjectPanel from './SharedProjectPanel.vue'
import { useSlateLabels } from './labels'
import { useSlateStore } from './slateStore'
import { useIsPhone } from '@/shared/layout/useIsPhone'

/*
 * A project's page, the one-pager (prototype onePagerHTML and openProject, 1734-1741, 2476-2529;
 * P6 = A: a page with its own address, not a modal). The hero (format, stage, title), the hook,
 * concept, why now, references, cast and talent, format details, packaging, the internal strip
 * (stage, budget, notes), then the checklist, links and comments. Edit for those who may; Archive
 * and Restore for owners and admins (the server's `can`). P2-02: the people on it (owners and
 * admins manage them); an external reads it without budget, notes or comments (the server sends
 * none) and changes nothing.
 *
 * States (C3): loading; not here (a project of another company, one an external cannot see, or a
 * wrong address: the API's 404 does not say which); archived (a notice, Restore, nothing
 * editable); a network error (Retry). Switching company goes to the new company's board.
 */
const route = useRoute()
const router = useRouter()
const { t } = useI18n()
const toast = useToast()
const confirm = useConfirm()
const company = useCompanyStore()
const slate = useSlateStore()
const labels = useSlateLabels()
// On a phone the header has room for icons only; the label stays the button's accessible name.
const isPhone = useIsPhone()

const project = ref<ProjectDetailResource | null>(null)
const state = ref<'loading' | 'ready' | 'missing' | 'error'>('loading')
const busy = ref(false)
const id = computed(() => String(route.params.projectId ?? ''))
const external = computed(() => project.value?.audience === 'external')
// P2-02 half 2 (D11): a partner company sees the budget, never notes or origin.
const internal = computed(() => project.value?.audience === 'internal')
// "Owner × Partner" under the title (prototype _coLine, 2472).
const coLine = computed(() =>
  project.value?.sharedBy ? `${project.value.sharedBy.name} × ${company.active?.name ?? ''}` : '',
)
// Walk F5: back to the board or the list the person came from (with its filters); the board on a
// direct load.
const back = computed(() =>
  slate.returnTo?.kind === 'projects'
    ? { label: t('slate.project.backToProjects'), to: slate.returnTo.path }
    : { label: t('slate.project.backToBoard'), to: slate.returnTo?.path ?? '/slate' },
)

async function load(): Promise<void> {
  state.value = 'loading'
  await slate.load()
  const response = await v1ProjectsShow(id.value)
  if (response.status === 200) {
    project.value = response.data.data
    state.value = 'ready'
  } else {
    project.value = null
    state.value = response.status === 404 || response.status === 403 ? 'missing' : 'error'
  }
}
onMounted(load)
watch(id, load)
watch(
  () => company.activeId,
  (next, previous) => {
    if (previous && next !== previous) void router.replace({ name: 'slate-board' })
  },
)

const references = computed(() =>
  (project.value?.references ?? '')
    .split(/[,\n]/)
    .map((r) => r.trim())
    .filter(Boolean),
)
// Walk F6: each detail under its own name (the prototype's "Format" list showed the genre first).
const details = computed(() => {
  const p = project.value
  if (!p) return []
  return [
    { key: 'format', label: t('slate.project.fields.format'), value: labels.format(p.format) },
    { key: 'genre', label: t('slate.project.fields.genre'), value: labels.genre(p.genre) },
    { key: 'language', label: t('slate.project.fields.language'), value: p.language ?? '' },
    { key: 'episodes', label: t('slate.project.fields.episodes'), value: p.episodes ?? '' },
    { key: 'territory', label: t('slate.project.fields.territory'), value: p.territory ?? '' },
  ].filter((d) => d.value !== '')
})
const eyebrow = computed(() =>
  project.value
    ? [labels.format(project.value.format), labels.genre(project.value.genre)]
        .filter(Boolean)
        .join(' · ')
    : '',
)

async function archive(): Promise<void> {
  if (!project.value) return
  const ok = await confirm({
    title: t('slate.project.archiveTitle'),
    message: t('slate.project.archiveConfirm', { title: project.value.title }),
    confirmLabel: t('slate.project.archive'),
    danger: true,
  })
  if (!ok) return
  busy.value = true
  const response = await v1ProjectsArchive(project.value.id)
  busy.value = false
  if (response.status === 200) {
    project.value = response.data.data
    toast.show(t('slate.project.archived', { title: response.data.data.title }), 'ok')
  } else toast.show(t('errors.generic'), 'error')
}

async function restore(): Promise<void> {
  if (!project.value) return
  busy.value = true
  const response = await v1ProjectsRestore(project.value.id)
  busy.value = false
  if (response.status === 200) {
    project.value = response.data.data
    toast.show(t('slate.project.restored', { title: response.data.data.title }), 'ok')
  } else toast.show(t('errors.generic'), 'error')
}
</script>

<template>
  <div class="project">
    <PmPageHeader :title="project?.title ?? t('slate.project.page')">
      <template #actions>
        <PmButton
          :icon="ChevronLeft"
          :to="back.to"
          :icon-only="isPhone"
          :label="isPhone ? back.label : undefined"
          data-test="project-back"
          >{{ isPhone ? '' : back.label }}</PmButton
        >
        <PmButton
          v-if="project?.can.update"
          :icon="Pencil"
          :to="{ name: 'project-edit', params: { projectId: project.id } }"
          data-test="project-edit"
          >{{ t('slate.project.edit') }}</PmButton
        >
        <PmButton
          v-if="project?.can.archive"
          :icon="Archive"
          variant="danger"
          :loading="busy"
          data-test="project-archive"
          @click="archive"
          >{{ t('slate.project.archive') }}</PmButton
        >
        <PmButton
          v-if="project?.can.restore"
          :icon="RotateCcw"
          variant="primary"
          :loading="busy"
          data-test="project-restore"
          @click="restore"
          >{{ t('slate.project.restore') }}</PmButton
        >
      </template>
    </PmPageHeader>

    <PmSkeleton v-if="state === 'loading'" :lines="6" />
    <PmEmptyState
      v-else-if="state === 'missing'"
      :icon="FileQuestion"
      :title="t('slate.project.notFound')"
      :text="t('slate.project.notFoundText')"
      data-test="project-missing"
    />
    <div v-if="state === 'missing'" class="project__links">
      <PmButton :to="{ name: 'slate-board' }" data-test="missing-board">{{
        t('shell.nav.board')
      }}</PmButton>
      <PmButton :to="{ name: 'projects' }" data-test="missing-list">{{
        t('shell.nav.projects')
      }}</PmButton>
    </div>
    <template v-else-if="state === 'error'">
      <PmNotice tone="error" data-test="project-error">{{
        t('slate.project.loadFailed')
      }}</PmNotice>
      <PmButton data-test="project-retry" @click="load">{{ t('slate.project.retry') }}</PmButton>
    </template>

    <template v-else-if="project">
      <PmNotice v-if="external" tone="info" data-test="project-external">{{
        t('slate.project.externalNotice')
      }}</PmNotice>
      <PmNotice v-if="project.archivedAt" tone="warn" data-test="project-archived">{{
        project.can.restore
          ? t('slate.project.archivedNotice')
          : t('slate.project.archivedNoticeMember')
      }}</PmNotice>

      <article class="sheet" data-test="one-pager">
        <header
          class="sheet__hero"
          :class="{ 'sheet__hero--cover': project.cover }"
          :style="
            project.cover
              ? { '--pm-cover': `url(${JSON.stringify(project.cover.hero)})` }
              : undefined
          "
          data-test="project-hero"
        >
          <p class="sheet__eyebrow mono">
            <span>{{ eyebrow }}</span>
            <PmBadge tone="info" dot data-test="project-stage">{{
              labels.stage(project.stage)
            }}</PmBadge>
            <PmBadge v-if="project.archivedAt">{{ t('slate.project.archivedBadge') }}</PmBadge>
          </p>
          <h2 class="sheet__title">{{ project.title }}</h2>
          <p v-if="coLine" class="sheet__co mono" data-test="project-coline">{{ coLine }}</p>
          <PmBadge v-else-if="project.coprod" tone="info" data-test="project-coprod">{{
            t('partners.coprod')
          }}</PmBadge>
        </header>
        <div class="sheet__body">
          <blockquote v-if="project.tagline || project.logline" class="sheet__hook">
            {{ project.tagline ?? project.logline }}
          </blockquote>
          <p v-if="project.tagline && project.logline" class="sheet__logline">
            {{ project.logline }}
          </p>
          <section v-if="project.concept">
            <h3 class="sheet__label mono">{{ t('slate.project.sections.concept') }}</h3>
            <p class="sheet__text">{{ project.concept }}</p>
          </section>
          <div class="sheet__grid">
            <section v-if="project.whyNow">
              <h3 class="sheet__label mono">{{ t('slate.project.sections.whyNow') }}</h3>
              <p class="sheet__text">{{ project.whyNow }}</p>
            </section>
            <section v-if="references.length">
              <h3 class="sheet__label mono">{{ t('slate.project.sections.references') }}</h3>
              <ul class="sheet__bullets">
                <li v-for="r in references" :key="r">{{ r }}</li>
              </ul>
            </section>
            <section v-if="project.participants">
              <h3 class="sheet__label mono">{{ t('slate.project.sections.cast') }}</h3>
              <p class="sheet__text">{{ project.participants }}</p>
            </section>
            <section v-if="details.length">
              <h3 class="sheet__label mono">{{ t('slate.project.sections.details') }}</h3>
              <dl class="sheet__details" data-test="project-details">
                <div v-for="d in details" :key="d.key" :data-test="`detail-${d.key}`">
                  <dt>{{ d.label }}</dt>
                  <dd>{{ d.value }}</dd>
                </div>
              </dl>
            </section>
          </div>
          <section v-if="project.packaging" class="sheet__box">
            <h3 class="sheet__label mono">{{ t('slate.project.sections.packaging') }}</h3>
            <p class="sheet__text">{{ project.packaging }}</p>
          </section>
          <dl class="sheet__internal" data-test="project-internal">
            <div>
              <dt class="mono">{{ t('slate.project.sections.stage') }}</dt>
              <dd>{{ labels.stage(project.stage) }}</dd>
            </div>
            <div v-if="!external">
              <dt class="mono">{{ t('slate.project.sections.budget') }}</dt>
              <dd class="sheet__budget">{{ labels.budget(project.budgetTier) || '—' }}</dd>
            </div>
            <div v-if="internal" class="sheet__notes">
              <dt class="mono">{{ t('slate.project.sections.notes') }}</dt>
              <dd>{{ project.notes ?? '—' }}</dd>
            </div>
          </dl>
        </div>
      </article>

      <SharedProjectPanel v-if="project.sharedBy" :project="project" />
      <ProjectPeople :project="project" />
      <ProjectPartners v-if="project.can.managePartners" :project="project" @changed="load" />
      <ProjectChecklist :project="project" @changed="project = $event" />
      <ProjectDocuments :project="project" />
      <ProjectLinks :project="project" @changed="project = $event" />
      <ProjectComments v-if="project.can.comment" :project="project" />
    </template>
  </div>
</template>

<style scoped>
.project {
  display: grid;
  gap: var(--sp-6);
  min-width: 0;
}
.project__links {
  display: flex;
  justify-content: center;
  gap: var(--sp-3);
}
.sheet {
  overflow: hidden;
  border: var(--hairline) solid var(--border);
  border-top: var(--bw-accent) solid var(--red);
  border-radius: var(--r-lg);
  background: var(--card);
}
.sheet__hero {
  display: grid;
  align-content: end;
  gap: var(--sp-3);
  min-height: var(--project-hero-min-h);
  padding: var(--sp-8);
  background: linear-gradient(160deg, var(--card2), var(--surface));
}
.sheet__eyebrow {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--sp-3);
  margin: 0;
  color: var(--text3);
  font-size: var(--fs-2xs);
  letter-spacing: var(--ls-wide);
  text-transform: uppercase;
}
.sheet__title {
  margin: 0;
  color: var(--white);
  font-size: var(--fs-2xl);
  font-weight: var(--fw-heavy);
  line-height: var(--lh-tight);
}
.sheet__co {
  margin: 0;
  color: var(--text2);
  font-size: var(--fs-xs);
  letter-spacing: var(--ls-wide);
  text-transform: uppercase;
}
.sheet__body {
  display: grid;
  gap: var(--sp-7);
  padding: var(--sp-8);
}
.sheet__hook {
  margin: 0;
  padding-left: var(--sp-5);
  border-left: var(--bw-accent) solid var(--red);
  color: var(--text);
  font-size: var(--fs-lg);
  font-style: italic;
  line-height: var(--lh-body);
}
.sheet__logline,
.sheet__text {
  margin: 0;
  color: var(--text);
  font-size: var(--fs-md);
  line-height: var(--lh-body);
  white-space: pre-wrap;
}
.sheet__label {
  margin: 0 0 var(--sp-3);
  color: var(--red-text);
  font-size: var(--fs-label);
  font-weight: var(--fw-bold);
  letter-spacing: var(--ls-wide);
  text-transform: uppercase;
}
.sheet__grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--sp-7);
}
.sheet__grid:empty {
  display: none;
}
.sheet__bullets {
  display: grid;
  gap: var(--sp-1);
  margin: 0;
  padding-left: var(--sp-5);
  color: var(--text);
  font-size: var(--fs-md);
}
.sheet__details {
  display: grid;
  gap: var(--sp-2);
  margin: 0;
}
.sheet__details div {
  display: flex;
  gap: var(--sp-3);
  font-size: var(--fs-md);
}
.sheet__details dt {
  min-width: var(--detail-label-w);
  color: var(--text3);
}
.sheet__details dd {
  margin: 0;
  color: var(--text);
}
.sheet__box,
.sheet__internal {
  margin: 0;
  padding: var(--sp-6);
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r-md);
  background: var(--surface);
}
.sheet__internal {
  display: flex;
  flex-wrap: wrap;
  gap: var(--sp-8);
}
.sheet__internal dt {
  margin-bottom: var(--sp-1);
  color: var(--text3);
  font-size: var(--fs-label);
  letter-spacing: var(--ls-wide);
  text-transform: uppercase;
}
.sheet__internal dd {
  margin: 0;
  color: var(--text);
  font-size: var(--fs-md);
}
.sheet__budget {
  color: var(--red-text);
  font-weight: var(--fw-bold);
}
.sheet__notes {
  flex: 1;
  min-width: 0;
}
@media (max-width: 760px) {
  .sheet__hero,
  .sheet__body {
    padding: var(--sp-6);
  }
  .sheet__grid {
    grid-template-columns: 1fr;
  }
}
/* P2-03 (D8): the cover behind the hero, darkened so the title reads in both themes. */
.sheet__hero--cover {
  min-height: calc(var(--project-hero-min-h) * 1.4);
  background:
    linear-gradient(to top, var(--scrim), transparent),
    var(--pm-cover) center / cover no-repeat;
}
.sheet__hero--cover .sheet__title,
.sheet__hero--cover .sheet__eyebrow,
.sheet__hero--cover .sheet__co {
  color: var(--white);
}
</style>
