<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import {
  Check,
  ChevronDown,
  Circle,
  CircleDot,
  FileQuestion,
  Gavel,
  RotateCcw,
  Send,
  X,
} from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import {
  v1GreenlightApproversDestroy,
  v1GreenlightApproversStore,
  v1GreenlightManager,
  v1GreenlightNeedsDevelopment,
  v1GreenlightReconsider,
  v1GreenlightReopen,
  v1GreenlightSend,
  v1GreenlightShow,
  v1GreenlightStart,
  v1GreenlightSubmit,
} from '@/api/generated/prodmee'
import {
  PmBadge,
  PmButton,
  PmDialog,
  PmEmptyState,
  PmField,
  PmIcon,
  PmNotice,
  PmSelect,
  PmSkeleton,
  PmTextarea,
  useConfirm,
  useToast,
  type SelectOption,
} from '@/shared/design-system'
import { onTabRefresh } from '@/doors/slate/tabRefresh'
import { provideGreenlight } from './context'
import GreenlightChecklistDialog from './GreenlightChecklistDialog.vue'
import GreenlightIntakeDialog from './GreenlightIntakeDialog.vue'
import GreenlightLog from './GreenlightLog.vue'
import GreenlightNotes from './GreenlightNotes.vue'
import GreenlightQuadrants from './GreenlightQuadrants.vue'
import GreenlightVote from './GreenlightVote.vue'
import { tallyLine } from './scores'
import {
  APPROVER_STAGES,
  QUADRANTS,
  STAGES,
  pipelineOf,
  stageIndex,
  type ApproverStage,
  type PipelineAnswer,
  type Stage,
} from './types'

/*
 * P3: one project's greenlight pipeline (the prototype's openGreenlight panel, L6514–L6734; P8 = A:
 * the project page's Greenlight tab, and the pipeline-only page for approvers and committee members
 * not on the project). A header line (stage, status, round, development loops, manager); the six
 * stages as a vertical stepper (decided ✓, the current one open, not approved ✕, later ○), each
 * opening to its body; the decision log; the notes. Every write answers the whole pipeline, which
 * re-renders the page. One primary action per view: the current stage's own (start, intake
 * complete, your vote, send to the committee); the rest are secondary.
 */
/** `soft`: inside the project page, whose one primary is "Share with client" (§6). */
const props = defineProps<{ projectId: string; soft?: boolean }>()
const emit = defineEmits<{ change: [answer: PipelineAnswer] }>()
const { t } = useI18n()
const toast = useToast()
const confirm = useConfirm()
const { answer, busy, run, action } = provideGreenlight(
  (a) => emit('change', a),
  () => props.soft,
)

const state = ref<'loading' | 'ready' | 'missing' | 'error'>('loading')
/** `quiet`: the tab opened again (CH-001 C1), the page stays as it is while it reloads. */
async function load(quiet = false): Promise<void> {
  if (!quiet || !answer.value) state.value = 'loading'
  const response = await v1GreenlightShow(props.projectId)
  const next = response.status === 200 ? pipelineOf(response.data) : null
  if (next) {
    answer.value = next
    state.value = 'ready'
    emit('change', next)
  } else if (!quiet || !answer.value) {
    // A pipeline the person may not view is a 404 (C1), as any project data they cannot see.
    const status: number = response.status
    state.value = status === 404 || status === 403 ? 'missing' : 'error'
  }
}
onMounted(() => load())
watch(
  () => props.projectId,
  () => load(),
)
onTabRefresh(() => load(true))
defineExpose({ load })

const p = computed(() => answer.value?.pipeline ?? null)
const can = computed(
  () =>
    answer.value?.can ?? {
      start: false,
      run: false,
      decide: false,
      vote: false,
      score: false,
      openProject: false,
    },
)
const at = computed(() => stageIndex(p.value?.stage))
const open = computed(() => p.value?.status === 'open')

type StepState = 'decided' | 'current' | 'passed' | 'later'
function stepState(stage: Stage): StepState {
  const pl = p.value
  if (!pl) return 'later'
  const i = stageIndex(stage)
  if (pl.status === 'greenlit') return 'decided'
  const pivot = pl.status === 'passed' ? stageIndex(pl.droppedAtStage ?? pl.stage) : at.value
  if (i < pivot) return 'decided'
  if (i > pivot) return 'later'
  return pl.status === 'passed' ? 'passed' : 'current'
}
const ICON = { decided: Check, current: CircleDot, passed: X, later: Circle }

// The stage being worked on opens by itself; what else the person opens stays open.
const expanded = reactive(new Set<Stage>())
watch(
  () => [p.value?.stage, p.value?.status, p.value?.droppedAtStage] as const,
  ([stage, status, dropped]) => {
    if (!stage) return
    expanded.add(status === 'passed' && dropped ? dropped : stage)
  },
  { immediate: true },
)
function toggle(stage: Stage): void {
  if (expanded.has(stage)) expanded.delete(stage)
  else expanded.add(stage)
}

async function start(): Promise<void> {
  if (await run(() => v1GreenlightStart(props.projectId)))
    toast.show(t('greenlight.pipeline.started'), 'ok')
}

// The manager (P5 = A): one person of the company, chosen from the candidates.
const managerOptions = computed<SelectOption[]>(() => {
  const list = p.value?.candidates ?? []
  const options = list
    .filter((c) => c.id !== null)
    .map((c) => ({ value: c.id as string, label: c.name }))
  const current = p.value?.manager
  if (current?.id && !options.some((o) => o.value === current.id))
    options.unshift({ value: current.id, label: current.name })
  return [{ value: '', label: t('greenlight.pipeline.noManager') }, ...options]
})
async function setManager(value: string): Promise<void> {
  await run(() => v1GreenlightManager(props.projectId, { userId: value === '' ? null : value }))
}

// Approvers of Initial review and Gut-check, while their stage is not decided.
function approversEditable(stage: ApproverStage): boolean {
  return can.value.run && open.value && at.value <= stageIndex(stage)
}
function approverOptions(stage: ApproverStage): SelectOption[] {
  const named = new Set((p.value?.approvers[stage] ?? []).map((a) => a.id))
  return [
    { value: '', label: t('greenlight.submission.addApprover') },
    ...(p.value?.candidates ?? [])
      .filter((c) => c.id !== null && !named.has(c.id))
      .map((c) => ({ value: c.id as string, label: c.name })),
  ]
}
async function addApprover(stage: ApproverStage, userId: string): Promise<void> {
  if (!userId) return
  await run(() => v1GreenlightApproversStore(props.projectId, stage, { userId }))
}
async function removeApprover(stage: ApproverStage, userId: string | null): Promise<void> {
  if (!userId) return
  await run(() => v1GreenlightApproversDestroy(props.projectId, stage, userId))
}
const bothNamed = computed(
  () =>
    (p.value?.approvers.initial.length ?? 0) > 0 && (p.value?.approvers.gutcheck.length ?? 0) > 0,
)
async function submit(): Promise<void> {
  await run(() => v1GreenlightSubmit(props.projectId))
}

// The Quadrant vote opens once every quadrant has a score by someone who still counts (the API's
// `quadrantsScored`, the server's own rule).
const unscored = computed(() => !p.value?.quadrantsScored)

// Walk F6: "Send" is always shown to the team at Ready; it stays disabled, with how many items are
// left beside it, until all 22 have Received and Result (the server's `checklist.complete`).
const itemsLeft = computed(() =>
  Math.max(0, (p.value?.checklist.total ?? 0) - (p.value?.checklist.answered ?? 0)),
)
async function send(): Promise<boolean> {
  return run(() => v1GreenlightSend(props.projectId))
}
const needsDevOpen = ref(false)
const needsDevNote = ref('')
async function needsDevelopment(): Promise<void> {
  const note = needsDevNote.value.trim()
  if (await run(() => v1GreenlightNeedsDevelopment(props.projectId, note ? { note } : {}))) {
    needsDevOpen.value = false
    needsDevNote.value = ''
    toast.show(t('greenlight.ready.needsDevDone'), 'ok')
  }
}

async function reopen(): Promise<void> {
  const ok = await confirm({
    title: t('greenlight.committee.reopenTitle'),
    message: t('greenlight.committee.reopenText'),
    confirmLabel: t('greenlight.committee.reopen'),
  })
  if (ok) await run(() => v1GreenlightReopen(props.projectId, { round: p.value!.round }))
}
async function reconsider(stage: Stage): Promise<void> {
  const ok = await confirm({
    title: t('greenlight.passed.reconsiderTitle'),
    message: t('greenlight.passed.reconsiderText', { stage: t(`greenlight.stages.${stage}`) }),
    confirmLabel: t('greenlight.passed.reconsider'),
  })
  if (ok)
    await run(() =>
      v1GreenlightReconsider(props.projectId, { stage: stage as never, round: p.value!.round }),
    )
}

/** The decision that closed a stage (newest first in the log). */
function decisionAt(stage: Stage) {
  return p.value?.log.find(
    (e) => e.stage === stage && ['approved', 'rejected', 'greenlit'].includes(e.event),
  )
}

// The process dossier (the prototype's glDossierHTML, L6487–L6508).
function approverVotes(stage: ApproverStage): string {
  const named = p.value?.approvers[stage] ?? []
  if (!named.length) return t('greenlight.committee.noApprover')
  const cast = (p.value?.votes ?? []).filter((v) => v.stage === stage)
  const round = cast.length ? Math.max(...cast.map((v) => v.round)) : 0
  return named
    .map((a) => {
      const v = cast.find((x) => x.round === round && x.person.id === a.id)
      return `${a.name} (${v ? t(`greenlight.votes.${v.value}`) : t('greenlight.committee.noVote')})`
    })
    .join(' · ')
}
const quadrantScores = computed(() =>
  QUADRANTS.map((q) => {
    const row = p.value?.quadrants.find((x) => x.quadrant === q)
    const counts = row ? tallyLine(t, row.tally) : ''
    return `${t(`greenlight.quadrants.${q}`)}: ${counts || t('greenlight.committee.notScored')}`
  }).join(' · '),
)
const fileCount = computed(() =>
  (p.value?.quadrants ?? []).reduce((n, q) => n + q.documents.length, 0),
)

const intakeOpen = ref(false)
const checklistOpen = ref(false)
</script>

<template>
  <div class="glp" data-test="gl-pipeline">
    <PmSkeleton v-if="state === 'loading'" :lines="6" />
    <PmEmptyState
      v-else-if="state === 'missing'"
      :icon="FileQuestion"
      :title="t('greenlight.page.notFound')"
      :text="t('greenlight.page.notFoundText')"
      data-test="gl-missing"
    />
    <template v-else-if="state === 'error'">
      <PmNotice tone="error" data-test="gl-error">{{
        t('greenlight.pipeline.loadFailed')
      }}</PmNotice>
      <div>
        <PmButton data-test="gl-retry" @click="load()">{{
          t('greenlight.pipeline.retry')
        }}</PmButton>
      </div>
    </template>

    <template v-else-if="answer">
      <PmNotice v-if="answer.project.archived" tone="warn" data-test="gl-archived">{{
        t('greenlight.pipeline.archived')
      }}</PmNotice>

      <PmEmptyState
        v-if="!p"
        :icon="Gavel"
        :title="t('greenlight.pipeline.emptyTitle')"
        :text="
          can.start ? t('greenlight.pipeline.emptyText') : t('greenlight.pipeline.emptyReadOnly')
        "
        :heading-level="2"
        data-test="gl-empty"
      >
        <PmButton
          v-if="can.start"
          :variant="action"
          :loading="busy"
          data-test="gl-start"
          @click="start"
          >{{ t('greenlight.pipeline.start') }}</PmButton
        >
      </PmEmptyState>

      <template v-else>
        <div class="glp__header" data-test="gl-header">
          <PmBadge data-test="gl-stage">{{ t(`greenlight.stages.${p.stage}`) }}</PmBadge>
          <PmBadge :status="`greenlight.${p.status}`" data-test="gl-status" />
          <span class="glp__muted">{{ t('greenlight.pipeline.round', { n: p.round }) }}</span>
          <span v-if="p.devLoops" class="glp__muted" data-test="gl-devloops">{{
            t('greenlight.pipeline.devLoops', { n: p.devLoops }, p.devLoops)
          }}</span>
          <span class="glp__spacer" />
          <PmField v-if="can.run" :label="t('greenlight.pipeline.manager')" class="glp__manager">
            <PmSelect
              :model-value="p.manager?.id ?? ''"
              :options="managerOptions"
              size="sm"
              :disabled="busy"
              data-test="gl-manager"
              @update:model-value="setManager"
            />
          </PmField>
          <span v-else-if="p.manager" class="glp__muted"
            >{{ t('greenlight.pipeline.manager') }}: {{ p.manager.name }}</span
          >
        </div>

        <ol class="glp__steps" :aria-label="t('greenlight.pipeline.stages')">
          <li
            v-for="stage in STAGES"
            :key="stage"
            class="glp__step"
            :class="`glp__step--${stepState(stage)}`"
            :data-test="`gl-step-${stage}`"
            :data-state="stepState(stage)"
          >
            <h2 class="glp__stepheading">
              <button
                type="button"
                class="glp__stephead"
                :aria-expanded="expanded.has(stage)"
                :aria-controls="`gl-body-${stage}`"
                :aria-current="stepState(stage) === 'current' ? 'step' : undefined"
                :data-test="`gl-step-toggle-${stage}`"
                @click="toggle(stage)"
              >
                <span class="glp__icon">
                  <PmIcon
                    :icon="ICON[stepState(stage)]"
                    size="sm"
                    :label="t(`greenlight.pipeline.state.${stepState(stage)}`)"
                  />
                </span>
                <span class="glp__steptext">
                  <span class="glp__stepname">{{ t(`greenlight.stages.${stage}`) }}</span>
                  <span class="glp__who">{{ t(`greenlight.stageInfo.${stage}.who`) }}</span>
                </span>
                <PmIcon
                  :icon="ChevronDown"
                  size="sm"
                  class="glp__chevron"
                  :class="{ 'glp__chevron--open': expanded.has(stage) }"
                />
              </button>
            </h2>
            <div
              v-if="expanded.has(stage)"
              :id="`gl-body-${stage}`"
              class="glp__body"
              :data-test="`gl-body-${stage}`"
            >
              <p class="glp__gate">{{ t(`greenlight.stageInfo.${stage}.gate`) }}</p>

              <!-- Not approved at this stage: the tally and, for owners and admins, Reconsider. -->
              <div
                v-if="stepState(stage) === 'passed'"
                class="glp__dead"
                data-test="gl-passed-here"
              >
                <PmIcon :icon="X" size="sm" />
                <span>{{
                  t('greenlight.passed.here', {
                    yes: decisionAt(stage)?.tally?.yes ?? 0,
                    no: decisionAt(stage)?.tally?.no ?? 0,
                  })
                }}</span>
                <PmButton
                  v-if="can.decide"
                  size="sm"
                  :icon="RotateCcw"
                  :disabled="busy"
                  data-test="gl-reconsider"
                  @click="reconsider(stage)"
                  >{{ t('greenlight.passed.reconsider') }}</PmButton
                >
              </div>

              <template v-if="stage === 'submission'">
                <div class="glp__summary">
                  <span class="glp__summarytitle">{{ t('greenlight.submission.intake') }}</span>
                  <span
                    class="glp__bar"
                    role="progressbar"
                    :aria-label="t('greenlight.submission.intake')"
                    :aria-valuenow="p.intake.done"
                    aria-valuemin="0"
                    :aria-valuemax="p.intake.required"
                    :style="{
                      '--pm-progress': `${(p.intake.done / (p.intake.required || 1)) * 100}%`,
                    }"
                  />
                  <span class="glp__muted" data-test="gl-intake-progress">{{
                    t('greenlight.submission.intakeProgress', {
                      done: p.intake.done,
                      required: p.intake.required,
                    })
                  }}</span>
                  <PmBadge v-if="p.intake.complete" status="greenlightProgress.complete" />
                  <PmButton size="sm" data-test="gl-open-intake" @click="intakeOpen = true">{{
                    t('greenlight.submission.openIntake')
                  }}</PmButton>
                </div>
                <div
                  v-for="s in APPROVER_STAGES"
                  :key="s"
                  class="glp__approvers"
                  :data-test="`gl-approvers-${s}`"
                >
                  <p class="glp__label">{{ t(`greenlight.submission.approvers.${s}`) }}</p>
                  <ul v-if="p.approvers[s].length" class="glp__chips">
                    <li
                      v-for="a in p.approvers[s]"
                      :key="a.id ?? a.name"
                      class="glp__chip"
                      data-test="gl-approver"
                    >
                      <span :class="{ glp__gone: !a.counts }">{{ a.name }}</span>
                      <PmButton
                        v-if="approversEditable(s)"
                        size="sm"
                        variant="ghost"
                        :icon="X"
                        icon-only
                        :label="t('greenlight.submission.removeApprover', { name: a.name })"
                        :disabled="busy"
                        data-test="gl-approver-remove"
                        @click="removeApprover(s, a.id)"
                      />
                    </li>
                  </ul>
                  <p v-else class="glp__muted">{{ t('greenlight.submission.noApprovers') }}</p>
                  <PmSelect
                    v-if="approversEditable(s)"
                    model-value=""
                    :options="approverOptions(s)"
                    size="sm"
                    class="glp__add"
                    :disabled="busy"
                    :aria-label="
                      t('greenlight.submission.addApproverTo', {
                        stage: t(`greenlight.stages.${s}`),
                      })
                    "
                    :data-test="`gl-approver-add-${s}`"
                    @update:model-value="(v: string) => addApprover(s, v)"
                  />
                </div>
                <template v-if="p.stage === 'submission' && open && can.run">
                  <div v-if="p.intake.complete && bothNamed">
                    <PmButton
                      variant="success"
                      :icon="Check"
                      :loading="busy"
                      data-test="gl-submit"
                      @click="submit"
                      >{{ t('greenlight.submission.submit') }}</PmButton
                    >
                  </div>
                  <p v-else class="glp__hint" data-test="gl-submit-hint">
                    {{
                      p.intake.complete
                        ? t('greenlight.submission.needApprovers')
                        : t('greenlight.submission.needIntake')
                    }}
                  </p>
                </template>
              </template>

              <GreenlightVote
                v-else-if="stage === 'initial' || stage === 'gutcheck'"
                :stage="stage"
              />

              <template v-else-if="stage === 'quadrant'">
                <GreenlightQuadrants />
                <GreenlightVote
                  stage="quadrant"
                  :lock="unscored ? t('greenlight.vote.quadrantLock') : undefined"
                />
              </template>

              <template v-else-if="stage === 'ready'">
                <div class="glp__summary">
                  <span class="glp__summarytitle">{{ t('greenlight.ready.checklist') }}</span>
                  <span
                    class="glp__bar"
                    role="progressbar"
                    :aria-label="t('greenlight.ready.checklist')"
                    :aria-valuenow="p.checklist.answered"
                    aria-valuemin="0"
                    :aria-valuemax="p.checklist.total"
                    :style="{
                      '--pm-progress': `${(p.checklist.answered / (p.checklist.total || 1)) * 100}%`,
                    }"
                  />
                  <span class="glp__muted" data-test="gl-checklist-progress">{{
                    t('greenlight.ready.progress', {
                      answered: p.checklist.answered,
                      total: p.checklist.total,
                    })
                  }}</span>
                  <PmBadge v-if="p.checklist.flags" tone="warning" dot>{{
                    t('greenlight.ready.flags', { n: p.checklist.flags })
                  }}</PmBadge>
                  <PmBadge v-if="p.checklist.complete" status="greenlightProgress.complete" />
                  <PmButton size="sm" data-test="gl-open-checklist" @click="checklistOpen = true">{{
                    t('greenlight.ready.openChecklist')
                  }}</PmButton>
                </div>
                <p v-if="p.devLoops" class="glp__muted">
                  {{ t('greenlight.pipeline.devLoops', { n: p.devLoops }, p.devLoops) }}
                </p>
                <template v-if="p.stage === 'ready' && open">
                  <template v-if="can.run">
                    <p v-if="!p.checklist.complete" class="glp__hint" data-test="gl-send-hint">
                      {{ t('greenlight.ready.needChecklist') }}
                    </p>
                    <div class="glp__buttons">
                      <PmButton
                        variant="success"
                        :icon="Send"
                        :loading="busy"
                        :disabled="!p.checklist.complete"
                        :aria-describedby="p.checklist.complete ? undefined : 'gl-send-left'"
                        data-test="gl-send"
                        @click="send"
                        >{{ t('greenlight.ready.send') }}</PmButton
                      >
                      <span
                        v-if="!p.checklist.complete"
                        id="gl-send-left"
                        class="glp__muted"
                        data-test="gl-send-left"
                        >{{ t('greenlight.ready.left', { n: itemsLeft }, itemsLeft) }}</span
                      >
                      <PmButton
                        :icon="RotateCcw"
                        :disabled="busy"
                        data-test="gl-needs-dev"
                        @click="needsDevOpen = true"
                        >{{ t('greenlight.ready.needsDev') }}</PmButton
                      >
                    </div>
                  </template>
                  <p v-else class="glp__hint">{{ t('greenlight.ready.teamReadies') }}</p>
                </template>
                <p v-else-if="open" class="glp__hint">{{ t('greenlight.ready.anyTime') }}</p>
              </template>

              <template v-else-if="stage === 'committee'">
                <template v-if="p.status === 'greenlit'">
                  <PmNotice tone="ok" data-test="gl-greenlit">{{
                    t('greenlight.committee.greenlit', {
                      yes: decisionAt('committee')?.tally?.yes ?? 0,
                      no: decisionAt('committee')?.tally?.no ?? 0,
                    })
                  }}</PmNotice>
                  <GreenlightVote stage="committee" />
                  <div v-if="can.decide">
                    <PmButton
                      :icon="RotateCcw"
                      :disabled="busy"
                      data-test="gl-reopen"
                      @click="reopen"
                      >{{ t('greenlight.committee.reopen') }}</PmButton
                    >
                  </div>
                </template>
                <template v-else>
                  <section
                    class="glp__dossier"
                    aria-labelledby="gl-dossier-title"
                    data-test="gl-dossier"
                  >
                    <h3 id="gl-dossier-title" class="glp__label">
                      {{ t('greenlight.committee.dossier') }} ·
                      {{ t('greenlight.committee.dossierText') }}
                    </h3>
                    <dl class="glp__rows">
                      <div class="glp__row">
                        <dt>{{ t('greenlight.committee.rows.intake') }}</dt>
                        <dd>
                          <PmBadge v-if="p.intake.complete" status="greenlightProgress.complete" />
                          <template v-else>{{ p.intake.done }}/{{ p.intake.required }}</template>
                        </dd>
                      </div>
                      <div class="glp__row">
                        <dt>{{ t('greenlight.committee.rows.initial') }}</dt>
                        <dd>{{ approverVotes('initial') }}</dd>
                      </div>
                      <div class="glp__row">
                        <dt>{{ t('greenlight.committee.rows.gutcheck') }}</dt>
                        <dd>{{ approverVotes('gutcheck') }}</dd>
                      </div>
                      <div class="glp__row">
                        <dt>{{ t('greenlight.committee.rows.quadrants') }}</dt>
                        <dd>
                          {{ quadrantScores
                          }}<template v-if="fileCount">
                            ·
                            {{
                              t('greenlight.committee.files', { n: fileCount }, fileCount)
                            }}</template
                          >
                        </dd>
                      </div>
                      <div class="glp__row">
                        <dt>{{ t('greenlight.committee.rows.checklist') }}</dt>
                        <dd>
                          {{ p.checklist.answered }}/{{ p.checklist.total
                          }}<template v-if="p.checklist.flags">
                            · {{ t('greenlight.ready.flags', { n: p.checklist.flags }) }}</template
                          >
                        </dd>
                      </div>
                      <div v-if="p.devLoops" class="glp__row">
                        <dt>{{ t('greenlight.committee.rows.devLoops') }}</dt>
                        <dd>{{ p.devLoops }}</dd>
                      </div>
                    </dl>
                  </section>
                  <GreenlightVote stage="committee" />
                </template>
              </template>
            </div>
          </li>
        </ol>

        <div class="glp__foot">
          <GreenlightLog />
          <GreenlightNotes />
        </div>

        <GreenlightIntakeDialog v-model:open="intakeOpen" />
        <GreenlightChecklistDialog v-model:open="checklistOpen" :send="send" />
        <PmDialog
          v-model:open="needsDevOpen"
          size="sm"
          :title="t('greenlight.ready.needsDev')"
          :description="t('greenlight.ready.needsDevText')"
        >
          <PmField :label="t('greenlight.ready.needsDevNote')">
            <PmTextarea
              v-model="needsDevNote"
              :rows="3"
              maxlength="2000"
              data-test="gl-needs-dev-note"
            />
          </PmField>
          <template #footer>
            <PmButton @click="needsDevOpen = false">{{ t('ui.cancel') }}</PmButton>
            <PmButton
              variant="primary"
              :loading="busy"
              data-test="gl-needs-dev-confirm"
              @click="needsDevelopment"
              >{{ t('greenlight.ready.needsDevConfirm') }}</PmButton
            >
          </template>
        </PmDialog>
      </template>
    </template>
  </div>
</template>

<style scoped>
.glp {
  display: grid;
  gap: var(--sp-6);
  min-width: 0;
}
.glp__header {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--sp-3);
}
.glp__spacer {
  flex: 1;
}
.glp__manager {
  min-width: var(--depth-field-min);
}
.glp__muted {
  margin: 0;
  color: var(--text3);
  font-size: var(--fs-sm);
}
.glp__steps {
  display: grid;
  margin: 0;
  padding: 0;
  list-style: none;
  border: var(--hairline) solid var(--border);
  border-radius: var(--r-lg);
  background: var(--card);
}
.glp__step + .glp__step {
  border-top: var(--hairline) solid var(--border);
}
.glp__stepheading {
  margin: 0;
  font-size: var(--fs-md);
  font-weight: var(--fw-regular);
}
.glp__stephead {
  display: flex;
  align-items: center;
  gap: var(--sp-3);
  width: 100%;
  padding: var(--sp-4) var(--sp-5);
  border: 0;
  background: transparent;
  color: var(--text);
  font: inherit;
  text-align: left;
  cursor: pointer;
}
.glp__stephead:hover {
  background: var(--card2);
}
.glp__stephead:focus-visible {
  outline: var(--bw-top-accent) solid var(--red-text);
  outline-offset: calc(var(--bw-top-accent) * -1);
}
.glp__icon {
  display: grid;
  flex: none;
  place-items: center;
  width: var(--icon-lg);
  height: var(--icon-lg);
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r-pill);
  color: var(--text3);
}
.glp__step--decided .glp__icon {
  border-color: var(--ok);
  color: var(--ok);
}
.glp__step--current .glp__icon {
  border-color: var(--red-text);
  color: var(--red-text);
}
.glp__step--passed .glp__icon {
  border-color: var(--danger-text);
  color: var(--danger-text);
}
.glp__steptext {
  display: grid;
  flex: 1;
  min-width: 0;
}
.glp__stepname {
  font-weight: var(--fw-semibold);
}
.glp__step--later .glp__stepname {
  color: var(--text2);
}
.glp__who {
  color: var(--text3);
  font-size: var(--fs-xs);
}
.glp__chevron {
  flex: none;
  color: var(--text3);
  transition: transform var(--t);
}
.glp__chevron--open {
  transform: rotate(180deg);
}
.glp__body {
  display: grid;
  gap: var(--sp-4);
  min-width: 0;
  padding: 0 var(--sp-5) var(--sp-5);
}
.glp__gate {
  margin: 0;
  color: var(--text2);
  font-size: var(--fs-sm);
  font-style: italic;
}
.glp__dead {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--sp-3);
  color: var(--danger-text);
  font-weight: var(--fw-semibold);
}
.glp__summary {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--sp-3);
  padding: var(--sp-3) var(--sp-4);
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r-md);
  background: var(--surface);
}
.glp__summarytitle {
  font-weight: var(--fw-semibold);
}
/* A progress bar: its fill is the one per-element value, given as --pm-progress. */
.glp__bar {
  position: relative;
  flex: 1;
  min-width: var(--sp-10);
  height: var(--progress-h);
  overflow: hidden;
  border-radius: var(--r-pill);
  background: var(--card2);
}
.glp__bar::after {
  position: absolute;
  inset: 0 auto 0 0;
  width: var(--pm-progress, 0);
  background: var(--red);
  content: '';
}
.glp__approvers {
  display: grid;
  gap: var(--sp-2);
}
.glp__label {
  margin: 0;
  color: var(--text2);
  font-size: var(--fs-label);
  font-weight: var(--fw-semibold);
  letter-spacing: var(--ls-label);
  text-transform: uppercase;
}
.glp__chips {
  display: flex;
  flex-wrap: wrap;
  gap: var(--sp-2);
  margin: 0;
  padding: 0;
  list-style: none;
}
.glp__chip {
  display: inline-flex;
  align-items: center;
  gap: var(--sp-1);
  padding: 0 var(--sp-1) 0 var(--sp-3);
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r-pill);
  background: var(--card2);
  min-height: var(--control-h-sm);
  font-size: var(--fs-sm);
}
.glp__gone {
  text-decoration: line-through;
}
.glp__add {
  max-width: var(--search-min-w);
}
.glp__hint {
  margin: 0;
  color: var(--text3);
  font-size: var(--fs-sm);
}
.glp__buttons {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--sp-3);
}
.glp__dossier {
  display: grid;
  gap: var(--sp-3);
  padding: var(--sp-4);
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r-md);
  background: var(--surface);
}
.glp__rows {
  display: grid;
  gap: var(--sp-2);
  margin: 0;
}
.glp__row {
  display: grid;
  grid-template-columns: var(--detail-label-w) minmax(0, 1fr);
  gap: var(--sp-3);
  font-size: var(--fs-sm);
}
.glp__row dt {
  color: var(--text3);
}
.glp__row dd {
  margin: 0;
  color: var(--text);
  overflow-wrap: anywhere;
}
.glp__foot {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(var(--overview-main-min), 100%), 1fr));
  gap: var(--sp-6);
}
@media (max-width: 760px) {
  .glp__row {
    grid-template-columns: minmax(0, 1fr);
    gap: 0;
  }
  .glp__stephead,
  .glp__body {
    padding-right: var(--sp-4);
    padding-left: var(--sp-4);
  }
}
</style>
